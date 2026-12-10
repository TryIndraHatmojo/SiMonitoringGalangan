import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import { BlockMapEditor } from '@/components/block-map-editor';
import { draftInput, EstimateEditor } from '@/components/estimate-editor';
import { Button } from '@/components/ui/button';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import {
    groupWeights,
    requestWeight,
    totalWeight,
    WbsEditor,
} from '@/components/wbs-editor';
import { update } from '@/routes/projects/formBuilder';
import { constructionBlocks, percent } from '@/types/monitoring';
import type {
    BlockAreas,
    EstimateInput,
    Group,
    Monitoring,
} from '@/types/monitoring';

const TABS = [
    ['wbs', 'Struktur Pekerjaan (WBS)', 'groups'],
    ['estimasi', 'Engineering Estimate', 'estimate'],
    ['peta', 'Pemetaan blok kapal', 'areas'],
] as const;

type TabId = (typeof TABS)[number][0];

type FormBuilderData = {
    groups: Group[];
    estimate: EstimateInput;
    areas: BlockAreas;
};

type SavedProps = Pick<Monitoring, 'draft' | 'estimate' | 'blockAreas'>;

function savedData({
    draft,
    estimate,
    blockAreas,
}: SavedProps): FormBuilderData {
    return {
        groups: draft,
        estimate: draftInput(estimate),
        areas: blockAreas,
    };
}

function isTab(value: string | null): value is TabId {
    return TABS.some(([id]) => id === value);
}

/** The tab that owns a validation error; `estimate` without a field is a publishing error. */
function hasErrorsFor(errors: string[], prefix: string) {
    return errors.some((key) => key === prefix || key.startsWith(prefix + '.'));
}

export function FormBuilderWorkspace({
    project,
    draft,
    estimate,
    estimateWeights,
    canImportFormBuilder,
    sideView,
    blockAreas,
    revision,
    measuredItems,
}: Pick<
    Monitoring,
    | 'draft'
    | 'estimate'
    | 'estimateWeights'
    | 'canImportFormBuilder'
    | 'sideView'
    | 'blockAreas'
    | 'revision'
    | 'measuredItems'
> & { project: number }) {
    // `setDefaults` is unavailable when `useForm` receives a function.
    const [initial] = useState(() =>
        savedData({ draft, estimate, blockAreas }),
    );
    const form = useForm<FormBuilderData>(initial);
    const [query] = useState(
        () =>
            new URLSearchParams(
                typeof window === 'undefined' ? '' : window.location.search,
            ),
    );
    const [tab, setTab] = useState<TabId>(() => {
        const requested = query.get('tab');

        if (isTab(requested)) {
            return requested;
        }

        return query.has('block') ? 'peta' : 'wbs';
    });
    const [mapRequest, setMapRequest] = useState(() => ({
        id: 0,
        block: query.get('block'),
    }));
    const [pendingArea, setPendingArea] = useState(false);
    const { groups, areas } = form.data;
    const errors = form.errors as Record<string, string>;
    const errorKeys = Object.keys(errors);
    const hasEstimate = form.data.estimate.lines.length > 0;
    const blocks = constructionBlocks(groups);
    const projectWeight = totalWeight(
        groupWeights(groups, hasEstimate, estimateWeights),
    );
    const estimateChanged =
        JSON.stringify(form.data.estimate) !==
        JSON.stringify(draftInput(estimate));

    /** Replace local edits with what the server holds. */
    function adopt(props: SavedProps) {
        const saved = savedData(props);
        form.setData(saved);
        form.setDefaults(saved);
    }

    function save(publish: boolean) {
        form.transform((data) => ({
            publish,
            groups: data.groups.map((group) => {
                const construction = group.type === 'construction';

                return {
                    id: group.id,
                    name: group.name,
                    type: group.type,
                    ...(construction && {
                        manual_project_weight: requestWeight(
                            group.manual_project_weight,
                        ),
                    }),
                    items: group.items.map(
                        ({ id, name, weight, weight_tons, cancelled }) => ({
                            id,
                            name,
                            ...(cancelled && { cancelled }),
                            ...(construction
                                ? { weight_tons }
                                : { weight: requestWeight(weight) }),
                        }),
                    ),
                    stages: group.stages.map(({ children, ...stage }) => ({
                        ...stage,
                        weight: requestWeight(stage.weight),
                        ...(children &&
                            children.length > 0 && {
                                children: children.map((child) => ({
                                    ...child,
                                    weight: requestWeight(child.weight),
                                })),
                            }),
                    })),
                };
            }),
            // A project without costs keeps having no EE draft until one is filled in.
            ...((estimate !== null || estimateChanged) && {
                estimate: {
                    ...data.estimate,
                    lines: data.estimate.lines.map((line) => ({
                        ...line,
                        id: line.id > 0 ? line.id : null,
                    })),
                },
            }),
            // Areas of blocks that were removed from the WBS are dropped.
            ...(sideView && {
                areas: Object.fromEntries(
                    constructionBlocks(data.groups)
                        .filter((block) => data.areas[block.id])
                        .map((block) => [block.id, data.areas[block.id]]),
                ),
            }),
        }));
        form.put(update.url(project), {
            preserveScroll: true,
            onSuccess: (page) => adopt(page.props as unknown as SavedProps),
            onError: (validationErrors) => {
                const keys = Object.keys(validationErrors);
                const failed = TABS.filter(([, , prefix]) =>
                    hasErrorsFor(keys, prefix),
                );

                if (failed.length && !failed.some(([id]) => id === tab)) {
                    setTab(failed[0][0]);
                }
            },
        });
    }

    return (
        <>
            {errorKeys.length > 0 && (
                <div
                    role="alert"
                    className="rounded border border-destructive/30 bg-destructive/10 p-3 text-destructive-foreground"
                >
                    {[...new Set(Object.values(errors))].map((message) => (
                        <div key={message}>{message}</div>
                    ))}
                </div>
            )}
            <Tabs
                value={tab}
                onValueChange={(value) => {
                    if (isTab(value)) {
                        setTab(value);
                    }
                }}
                className="min-w-0 gap-4"
            >
                <TabsList>
                    {TABS.map(([id, label, prefix]) => (
                        <TabsTrigger key={id} value={id}>
                            {label}
                            {hasErrorsFor(errorKeys, prefix) && (
                                <span className="text-destructive">
                                    <span aria-hidden="true">●</span>
                                    <span className="sr-only">
                                        perlu diperiksa
                                    </span>
                                </span>
                            )}
                        </TabsTrigger>
                    ))}
                </TabsList>
                {/* Every panel stays mounted so switching tabs keeps its state. */}
                <TabsContent
                    value="wbs"
                    forceMount
                    className="data-[state=inactive]:hidden"
                >
                    <fieldset
                        disabled={form.processing}
                        className="grid min-w-0 gap-4"
                    >
                        <WbsEditor
                            project={project}
                            groups={groups}
                            savedGroups={draft}
                            measuredItems={measuredItems}
                            onChange={(next) =>
                                form.setData((data) => ({
                                    ...data,
                                    groups: next,
                                }))
                            }
                            hasEstimate={hasEstimate}
                            estimateWeights={estimateWeights}
                            canImport={canImportFormBuilder && !form.isDirty}
                            onImported={(props) => {
                                adopt(props);
                                form.clearErrors();
                            }}
                            areas={areas}
                            onOpenEstimate={() => setTab('estimasi')}
                            onMapBlock={(block) => {
                                setMapRequest(({ id }) => ({
                                    id: id + 1,
                                    block,
                                }));
                                setTab('peta');
                            }}
                        />
                    </fieldset>
                </TabsContent>
                <TabsContent
                    value="estimasi"
                    forceMount
                    className="data-[state=inactive]:hidden"
                >
                    <fieldset
                        disabled={form.processing}
                        className="grid min-w-0 gap-4"
                    >
                        <EstimateEditor
                            value={form.data.estimate}
                            onChange={(next) =>
                                form.setData((data) => ({
                                    ...data,
                                    estimate: next,
                                }))
                            }
                            saved={estimate}
                            changed={estimateChanged}
                            errors={errors}
                            onClearErrors={() => form.clearErrors()}
                            groups={groups}
                            onOpenWbs={() => setTab('wbs')}
                        />
                    </fieldset>
                </TabsContent>
                <TabsContent
                    value="peta"
                    forceMount
                    className="data-[state=inactive]:hidden"
                >
                    <fieldset
                        disabled={form.processing}
                        className="grid min-w-0 gap-4"
                    >
                        <BlockMapEditor
                            project={project}
                            sideView={sideView}
                            blocks={blocks}
                            areas={areas}
                            onChange={(next) =>
                                form.setData((data) => ({
                                    ...data,
                                    areas: next,
                                }))
                            }
                            onImageDeleted={() => {
                                form.setData((data) => ({
                                    ...data,
                                    areas: {},
                                }));
                                form.setDefaults('areas', {});
                            }}
                            onPendingChange={setPendingArea}
                            requested={mapRequest}
                        />
                    </fieldset>
                </TabsContent>
            </Tabs>
            <section className="flex flex-wrap items-center gap-3">
                <div className="mr-auto min-w-0">
                    <strong>
                        Bobot proyek{' '}
                        {estimateChanged &&
                        hasEstimate &&
                        projectWeight === null
                            ? 'dihitung setelah draft disimpan'
                            : percent(projectWeight)}
                    </strong>
                    <p aria-live="polite">
                        {pendingArea
                            ? 'Terapkan atau batalkan area yang sedang diedit sebelum menyimpan.'
                            : form.isDirty
                              ? 'Ada perubahan yang belum disimpan.'
                              : 'WBS, Engineering Estimate, dan pemetaan blok disimpan bersamaan.'}
                    </p>
                </div>
                <Button
                    variant="outline"
                    disabled={form.processing || pendingArea}
                    onClick={() => save(false)}
                >
                    Simpan draft
                </Button>
                <Button
                    disabled={form.processing || pendingArea}
                    onClick={() => save(true)}
                >
                    Terbitkan Form Builder
                </Button>
            </section>
            <p>Revisi baseline aktif: {revision || 'Belum ditetapkan'}</p>
        </>
    );
}
