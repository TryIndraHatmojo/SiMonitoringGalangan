import { Form, Head, Link, router, usePage } from '@inertiajs/react';
import { Fragment, useState } from 'react';
import { FormBuilderWorkspace } from '@/components/form-builder-workspace';
import { ShipSideView } from '@/components/ship-side-view';
import { Button } from '@/components/ui/button';
import { Combobox } from '@/components/ui/combobox';
import { Input } from '@/components/ui/input';
import { StageRealizationDialog } from '@/components/stage-realization-dialog';
import {
    ApprovalQueue,
    StatusBadge,
    SubmissionList,
    formatDateTime,
} from '@/components/submission-list';
import { History } from '@/components/progress-history';
import {
    DateField,
    ReportPeriodList,
    reopenPeriod,
} from '@/components/report-period-list';
import { useCan } from '@/hooks/use-can';
import { workspace } from '@/routes';
import { store, edit, update } from '@/routes/projects';
import {
    leafStages,
    money,
    percent,
    sections,
    stageGroupProgress,
    stageLabel,
    type Monitoring,
    type Group,
    type Period,
    type Submission,
} from '@/types/monitoring';

function ProjectForm({ projects }: Pick<Monitoring, 'projects'>) {
    const [source, setSource] = useState('');

    return (
        <section>
            <h2>Identitas proyek kapal</h2>
            <Form
                {...store.form()}
                className="grid items-start gap-4 sm:grid-cols-2"
            >
                {[
                    ['code', 'Kode pembangunan', 'Mis. ASD-TUG-002'],
                    ['name', 'Nama kapal', 'Mis. ASD Harbour Tug 2 x 1800 HP'],
                    ['owner', 'Nama owner', 'Masukkan nama owner'],
                    ['yard', 'Galangan', 'Masukkan nama galangan'],
                ].map(([name, label, placeholder]) => (
                    <label key={name}>
                        {label}
                        <Input
                            name={name}
                            required
                            type="text"
                            placeholder={placeholder}
                        />
                    </label>
                ))}
                <DateField
                    name="start"
                    label="Mulai pembangunan"
                    example="1 Juli 2020"
                />
                <DateField
                    name="end"
                    label="Selesai pembangunan"
                    example="20 Oktober 2020"
                />
                <div className="grid min-w-0 gap-1.5">
                    <label htmlFor="project-source">Struktur awal</label>
                    <Combobox
                        id="project-source"
                        label="Struktur awal"
                        name="source"
                        value={source}
                        onValueChange={setSource}
                        options={[
                            { value: '', label: 'Mulai dari struktur kosong' },
                            ...projects.map((project) => ({
                                value: String(project.id),
                                label: `Salin struktur dari ${project.name}`,
                            })),
                        ]}
                    />
                </div>
                <Button className="justify-self-start">Buat proyek</Button>
            </Form>
        </section>
    );
}
/** The newest submission of one stage, including its note and how many files came with it. */
function LatestSubmission({ submission }: { submission?: Submission }) {
    if (!submission) {
        return <span>Belum ada</span>;
    }

    const photos = submission.attachments.filter(
        (file) => file.kind === 'photo',
    ).length;
    const documents = submission.attachments.length - photos;

    return (
        <div className="grid min-w-0 justify-items-end gap-1">
            <StatusBadge status={submission.status} />
            <span>
                {submission.value === null
                    ? 'Dikosongkan'
                    : percent(submission.value)}
            </span>
            <span className="text-xs text-muted-foreground">
                {submission.submitted_by_name ?? 'Pengguna dihapus'} ·{' '}
                {formatDateTime(submission.submitted_at)}
            </span>
            {submission.notes && (
                <span className="line-clamp-2 max-w-56 text-xs break-words">
                    {submission.notes}
                </span>
            )}
            <span className="text-xs text-muted-foreground">
                {photos} foto, {documents} dokumen
            </span>
        </div>
    );
}
function WorkDetail({
    groups,
    project,
    period,
    editing,
    submissions,
}: {
    groups: Group[];
    project: number;
    period: Period | null;
    editing: boolean;
    submissions: Submission[];
}) {
    const { auth } = usePage().props;
    const [gid, setGroup] = useState(
        new URLSearchParams(
            typeof window === 'undefined' ? '' : window.location.search,
        ).get('group') ?? '',
    );
    const [iid, setItem] = useState('');
    const group = groups.find((g) => g.id === gid) ?? groups[0];
    const item = group?.items.find((i) => i.id === iid) ?? group?.items[0];
    const construction = group?.type === 'construction';
    const itemLabel = construction ? 'Nama blok' : 'Item pekerjaan';
    const canEdit =
        editing && period !== null && !period.closed_at && !item?.cancelled;
    if (!group || !item)
        return (
            <section>Terbitkan Form Builder untuk membuka pekerjaan.</section>
        );
    const itemSubmissions = submissions.filter(
        (submission) => submission.item === item.id,
    );
    const leaves = leafStages(group);
    const stageNames = Object.fromEntries(
        leaves.map((stage) => [stage.id, stageLabel(stage)]),
    );
    const trailingColumns = (editing && period ? 1 : 0) + (canEdit ? 1 : 0);
    return (
        <>
            <section>
                <h2>{editing ? '2. ' : ''}Pilih pekerjaan</h2>
                <div className="grid items-start gap-4 sm:grid-cols-2">
                    <div className="grid min-w-0 gap-1.5">
                        <label htmlFor="work-group">Kelompok pekerjaan</label>
                        <Combobox
                            id="work-group"
                            label="Kelompok pekerjaan"
                            value={group.id}
                            onValueChange={(value) => {
                                setGroup(value);
                                setItem('');
                            }}
                            options={groups.map((group) => ({
                                value: group.id,
                                label: group.name,
                            }))}
                        />
                    </div>
                    <div className="grid min-w-0 gap-1.5">
                        <label htmlFor="work-item">{itemLabel}</label>
                        <Combobox
                            id="work-item"
                            label={itemLabel}
                            value={item.id}
                            onValueChange={setItem}
                            options={group.items.map((item) => ({
                                value: item.id,
                                label: item.cancelled
                                    ? `${item.name} (dibatalkan)`
                                    : item.name,
                            }))}
                        />
                    </div>
                </div>
            </section>
            <section>
                <small>
                    {editing ? '3. Isi realisasi · ' : ''}
                    {group.name}
                </small>
                <h2>{item.name}</h2>
                <p>Bobot dalam kelompok {percent(item.group_weight)}</p>
                <p>Bobot dalam proyek {percent(item.weight)}</p>
                {item.cancelled && (
                    <p>
                        {construction ? 'Blok' : 'Item'} ini dibatalkan pada
                        revisi periode ini. Bobotnya 0% dan realisasinya tidak
                        bisa diubah.
                    </p>
                )}
                <table className="max-sm:block max-sm:[&_tbody]:block max-sm:[&_td]:flex max-sm:[&_td]:justify-between max-sm:[&_td]:gap-3 max-sm:[&_td]:border-0 max-sm:[&_td]:px-0 max-sm:[&_td]:py-1 max-sm:[&_td]:text-right max-sm:[&_td]:before:text-left max-sm:[&_td]:before:text-muted-foreground max-sm:[&_td]:before:content-[attr(data-label)] max-sm:[&_thead]:sr-only max-sm:[&_tr]:block max-sm:[&_tr]:border-b max-sm:[&_tr]:py-3">
                    <thead>
                        <tr>
                            <th>Tahap pengukuran</th>
                            <th>Bobot tahap</th>
                            {period && <th>Sebelumnya</th>}
                            <th>Realisasi disetujui</th>
                            {editing && period && <th>Pengajuan terakhir</th>}
                            {canEdit && <th>Aksi</th>}
                        </tr>
                    </thead>
                    <tbody>
                        {leaves.map((stage, index) => {
                            const stageSubmissions = itemSubmissions.filter(
                                (submission) => submission.stage === stage.id,
                            );
                            const previous = item.previous?.[stage.id];
                            const startsGroup =
                                stage.parent_id !== null &&
                                stage.parent_id !==
                                    leaves[index - 1]?.parent_id;
                            const groupWeight = leaves
                                .filter(
                                    (leaf) =>
                                        leaf.parent_id === stage.parent_id,
                                )
                                .reduce((sum, leaf) => sum + leaf.weight, 0);

                            return (
                                <Fragment key={stage.id}>
                                    {startsGroup && (
                                        <tr className="bg-muted/40 font-medium">
                                            <td>{stage.parent_name}</td>
                                            <td data-label="Bobot tahap">
                                                {percent(groupWeight)}
                                            </td>
                                            {period && (
                                                <td className="max-sm:hidden" />
                                            )}
                                            <td data-label="Realisasi disetujui">
                                                {percent(
                                                    stageGroupProgress(
                                                        leaves,
                                                        stage.parent_id!,
                                                        item.values,
                                                    ),
                                                )}
                                            </td>
                                            {trailingColumns > 0 && (
                                                <td
                                                    className="max-sm:hidden"
                                                    colSpan={trailingColumns}
                                                />
                                            )}
                                        </tr>
                                    )}
                                    <tr>
                                        <td
                                            className={
                                                stage.parent_id
                                                    ? 'max-sm:font-semibold sm:pl-6'
                                                    : 'max-sm:font-semibold'
                                            }
                                        >
                                            {stage.parent_id && (
                                                <span className="text-muted-foreground sm:hidden">
                                                    {stage.parent_name} ›{' '}
                                                </span>
                                            )}
                                            {stage.name}
                                        </td>
                                        <td data-label="Bobot tahap">
                                            {percent(stage.weight)}
                                            {stage.local_weight !== null && (
                                                <small className="block text-muted-foreground">
                                                    {percent(
                                                        stage.local_weight,
                                                    )}{' '}
                                                    dari {stage.parent_name}
                                                </small>
                                            )}
                                        </td>
                                        {period && (
                                            <td data-label="Sebelumnya">
                                                {previous ? (
                                                    <span>
                                                        {percent(
                                                            previous.value,
                                                        )}
                                                        <small className="block text-muted-foreground">
                                                            {
                                                                previous.period_label
                                                            }
                                                        </small>
                                                    </span>
                                                ) : (
                                                    'Belum ada'
                                                )}
                                            </td>
                                        )}
                                        <td data-label="Realisasi disetujui">
                                            {percent(item.values?.[stage.id])}
                                        </td>
                                        {editing && period && (
                                            <td data-label="Pengajuan terakhir">
                                                <LatestSubmission
                                                    submission={
                                                        stageSubmissions[0]
                                                    }
                                                />
                                            </td>
                                        )}
                                        {canEdit && (
                                            <td className="max-sm:justify-end!">
                                                <StageRealizationDialog
                                                    project={project}
                                                    period={period.id}
                                                    group={group}
                                                    item={item}
                                                    stage={stage}
                                                    ownPending={stageSubmissions.find(
                                                        (submission) =>
                                                            submission.status ===
                                                                'pending' &&
                                                            submission.submitted_by ===
                                                                auth.user.id,
                                                    )}
                                                />
                                            </td>
                                        )}
                                    </tr>
                                </Fragment>
                            );
                        })}
                    </tbody>
                </table>
                <div className="mt-4 flex flex-wrap items-center gap-4">
                    <strong>
                        {construction ? 'Progres blok' : 'Progres item'}{' '}
                        {percent(item.progress)}
                    </strong>
                    {period && (
                        <span>
                            Sebelumnya {percent(item.previous_progress)}
                        </span>
                    )}
                    <span>
                        Kontribusi {percent(item.contribution, ' poin %')}
                    </span>
                </div>
            </section>
            {editing && period && (
                <section>
                    <h2>4. Riwayat pengajuan</h2>
                    <SubmissionList
                        submissions={itemSubmissions}
                        project={project}
                        stageNames={stageNames}
                    />
                </section>
            )}
        </>
    );
}

export default function Dashboard(props: Monitoring) {
    const { project, projects, section, period, revision, history, report } =
        props;
    const PeriodFrame = section === 'input' ? 'section' : 'div';
    const { errors } = usePage().props;
    const can = useCan();
    const pageErrors = Object.entries(errors).filter(
        ([, message]) => typeof message === 'string',
    );
    const create = section === 'baru' || !project;
    const title = create
        ? 'Buat proyek kapal'
        : sections[section as keyof typeof sections];
    return (
        <main className="monitoring min-h-full bg-background px-4 py-8 text-foreground md:px-8">
            <Head title={title} />
            <div className="mx-auto grid max-w-6xl gap-4">
                <header>
                    <h1 className="mt-1 text-3xl font-bold tracking-tight">
                        {title}
                    </h1>
                    {!create && section !== 'approval' && (
                        <div className="flex flex-wrap items-start justify-between gap-3">
                            <p>
                                Nama proyek: {project.name}
                                <br />
                                Owner: {project.owner ?? '-'}
                                <br />
                                Kode: {project.code}
                                <br />
                                Galangan: {project.yard}
                            </p>
                            {can('proyek.manage') && (
                                <Button asChild variant="outline">
                                    <Link href={edit(project.id)}>
                                        Edit proyek
                                    </Link>
                                </Button>
                            )}
                        </div>
                    )}
                    {project?.is_demo && !create && section !== 'approval' && (
                        <span className="inline-block rounded-full bg-accent px-3 py-1 text-xs font-medium text-accent-foreground">
                            Data demo ASD Harbour Tug
                        </span>
                    )}
                </header>
                {section !== 'builder' && pageErrors.length > 0 && (
                    <div
                        role="alert"
                        className="rounded border border-destructive/30 bg-destructive/10 p-3 text-destructive-foreground"
                    >
                        {pageErrors.map(([k, v]) => (
                            <div key={k}>{String(v)}</div>
                        ))}
                    </div>
                )}
                {create ? (
                    can('proyek.manage') ? (
                        <ProjectForm projects={projects} />
                    ) : (
                        <section>Belum ada proyek untuk ditampilkan.</section>
                    )
                ) : section === 'approval' ? (
                    <ApprovalQueue approvals={props.approvals} />
                ) : section === 'builder' ? (
                    <FormBuilderWorkspace
                        key={project.id}
                        project={project.id}
                        draft={props.draft}
                        estimate={props.estimate}
                        estimateWeights={props.estimateWeights}
                        canImportFormBuilder={props.canImportFormBuilder}
                        sideView={props.sideView}
                        blockAreas={props.blockAreas}
                        revision={revision}
                        measuredItems={props.measuredItems}
                    />
                ) : (
                    <>
                        {section === 'rencana' ? (
                            <ReportPeriodList
                                key={project.id}
                                project={project.id}
                                periods={history}
                                selected={period?.id}
                                canCreate={!!revision}
                                defaultStart={project.start}
                            />
                        ) : (
                            <>
                                {section === 'input' && !history.length && (
                                    <section>
                                        <h2>Belum ada periode laporan</h2>
                                        <p>
                                            Buat periode terlebih dahulu untuk
                                            mengisi realisasi.
                                        </p>
                                        {can('rencana.manage') && (
                                            <Button asChild>
                                                <Link
                                                    href={workspace('rencana', {
                                                        query: {
                                                            project: project.id,
                                                        },
                                                    })}
                                                >
                                                    Buka Perencanaan Progres
                                                </Link>
                                            </Button>
                                        )}
                                    </section>
                                )}
                                {history.length > 0 && (
                                    <PeriodFrame className="flex flex-wrap items-end gap-4">
                                        {section === 'input' && (
                                            <h2 className="w-full">
                                                1. Periode laporan
                                            </h2>
                                        )}
                                        <div className="grid w-full min-w-0 gap-1.5 sm:w-56">
                                            <label htmlFor="report-period">
                                                Periode laporan
                                            </label>
                                            <Combobox
                                                id="report-period"
                                                label="Periode laporan"
                                                value={String(
                                                    period?.id ??
                                                        history[0]?.id ??
                                                        '',
                                                )}
                                                onValueChange={(value) =>
                                                    router.visit(
                                                        workspace(section, {
                                                            query: {
                                                                project:
                                                                    project.id,
                                                                period: value,
                                                            },
                                                        }),
                                                    )
                                                }
                                                options={history.map(
                                                    ({
                                                        id,
                                                        start,
                                                        end,
                                                        label,
                                                    }) => {
                                                        const range = `${start} s.d. ${end}`;

                                                        return {
                                                            value: String(id),
                                                            label: label
                                                                ? `${label} (${range})`
                                                                : range,
                                                        };
                                                    },
                                                )}
                                            />
                                        </div>
                                        <p>
                                            Revisi {period?.revision} :{' '}
                                            {period?.closed_at
                                                ? 'Ditutup'
                                                : 'Terbuka'}
                                            , {report.measured}/
                                            {report.expected} tahap diukur
                                            {period?.partial ? ', Parsial' : ''}
                                        </p>
                                        {period?.is_simulated && (
                                            <p>
                                                Realisasi tahap pada periode ini
                                                adalah data simulasi.
                                            </p>
                                        )}
                                        {period?.reported_actual != null && (
                                            <p>
                                                Angka realisasi diambil dari
                                                ringkasan proyek.
                                            </p>
                                        )}
                                        {section === 'input' && period && (
                                            <>
                                                <Button
                                                    className="ml-auto"
                                                    variant="outline"
                                                    onClick={() => {
                                                        if (period.closed_at) {
                                                            reopenPeriod(
                                                                project.id,
                                                                period,
                                                            );
                                                        } else if (
                                                            window.confirm(
                                                                'Tutup periode ini? Realisasi, tanggal, target, dan label periode akan dikunci.',
                                                            )
                                                        ) {
                                                            router.patch(
                                                                update.url([
                                                                    project.id,
                                                                    period.id,
                                                                ]),
                                                                { close: true },
                                                            );
                                                        }
                                                    }}
                                                >
                                                    {period.closed_at
                                                        ? 'Buka kembali periode'
                                                        : 'Tutup periode'}
                                                </Button>
                                                {period.closed_at && (
                                                    <p className="w-full">
                                                        Periode ditutup. Buka
                                                        kembali untuk mengubah
                                                        realisasi.
                                                    </p>
                                                )}
                                            </>
                                        )}
                                    </PeriodFrame>
                                )}
                                {section === 'ringkasan' ? (
                                    <>
                                        <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                                            {[
                                                [
                                                    'Realisasi fisik',
                                                    percent(report.actual),
                                                ],
                                                [
                                                    'Target rencana',
                                                    percent(period?.target),
                                                ],
                                                [
                                                    'Deviasi jadwal',
                                                    percent(
                                                        period?.deviation,
                                                        ' poin %',
                                                    ),
                                                ],
                                                [
                                                    'Engineering Estimate (BAC)',
                                                    props.bac == null
                                                        ? 'Belum ada data'
                                                        : money(props.bac),
                                                ],
                                            ].map(([label, value]) => (
                                                <section key={label}>
                                                    <p>{label}</p>
                                                    <strong className="text-xl">
                                                        {value}
                                                    </strong>
                                                </section>
                                            ))}
                                        </div>
                                        <ShipSideView
                                            key={project.id}
                                            project={project.id}
                                            sideView={props.sideView}
                                            blocks={props.blocks}
                                            areas={props.blockAreas}
                                            status={props.blockStatus}
                                        />
                                        <History history={history} />
                                        <section>
                                            <h2>Kelompok pekerjaan</h2>
                                            {report.groups.length ? (
                                                <table>
                                                    <thead>
                                                        <tr>
                                                            <th>Kelompok</th>
                                                            <th>
                                                                Bobot proyek
                                                            </th>
                                                            <th>
                                                                Realisasi
                                                                kelompok
                                                            </th>
                                                            <th>
                                                                Kontribusi
                                                                proyek
                                                            </th>
                                                        </tr>
                                                    </thead>
                                                    <tbody>
                                                        {report.groups.map(
                                                            (g) => (
                                                                <tr key={g.id}>
                                                                    <td>
                                                                        {can(
                                                                            'wbs.manage',
                                                                        ) ? (
                                                                            <Link
                                                                                className="font-medium text-link"
                                                                                href={workspace(
                                                                                    'wbs',
                                                                                    {
                                                                                        query: {
                                                                                            project:
                                                                                                project.id,
                                                                                            period: period?.id,
                                                                                            group: g.id,
                                                                                        },
                                                                                    },
                                                                                )}
                                                                            >
                                                                                {
                                                                                    g.name
                                                                                }
                                                                            </Link>
                                                                        ) : (
                                                                            g.name
                                                                        )}
                                                                    </td>
                                                                    <td>
                                                                        {percent(
                                                                            g.weight,
                                                                        )}
                                                                    </td>
                                                                    <td>
                                                                        {percent(
                                                                            g.progress,
                                                                        )}
                                                                    </td>
                                                                    <td>
                                                                        {percent(
                                                                            g.contribution,
                                                                            ' poin %',
                                                                        )}
                                                                    </td>
                                                                </tr>
                                                            ),
                                                        )}
                                                    </tbody>
                                                </table>
                                            ) : (
                                                can('form-builder.manage') && (
                                                    <Link
                                                        href={workspace(
                                                            'builder',
                                                            {
                                                                query: {
                                                                    project:
                                                                        project.id,
                                                                },
                                                            },
                                                        )}
                                                    >
                                                        Susun struktur pekerjaan
                                                    </Link>
                                                )
                                            )}
                                        </section>
                                    </>
                                ) : section === 'input' && !period ? null : (
                                    <WorkDetail
                                        key={[
                                            project.id,
                                            period?.id,
                                            section,
                                            new URLSearchParams(
                                                typeof window === 'undefined'
                                                    ? ''
                                                    : window.location.search,
                                            ).get('group'),
                                        ].join('-')}
                                        groups={report.groups}
                                        project={project.id}
                                        period={period}
                                        editing={section === 'input'}
                                        submissions={props.submissions}
                                    />
                                )}
                            </>
                        )}
                    </>
                )}
            </div>
        </main>
    );
}
