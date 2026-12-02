import { Form, Head, Link, router, usePage } from '@inertiajs/react';
import { useId, useState } from 'react';
import { FormBuilderWorkspace } from '@/components/form-builder-workspace';
import { ShipSideView } from '@/components/ship-side-view';
import { Button } from '@/components/ui/button';
import { Combobox } from '@/components/ui/combobox';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { ApprovalQueue, SubmissionList } from '@/components/submission-list';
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
    money,
    percent,
    sections,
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
    const realizationHintId = useId();
    const { auth } = usePage().props;
    const [gid, setGroup] = useState(
        new URLSearchParams(
            typeof window === 'undefined' ? '' : window.location.search,
        ).get('group') ?? '',
    );
    const [iid, setItem] = useState('');
    const [preview, setPreview] = useState<{
        item: string;
        progress: number | null;
    } | null>(null);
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
    const ownPending = itemSubmissions.find(
        (submission) =>
            submission.status === 'pending' &&
            submission.submitted_by === auth.user.id,
    );
    const stageNames = Object.fromEntries(
        group.stages.map((stage) => [stage.id, stage.name]),
    );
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
                                setPreview(null);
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
                            onValueChange={(value) => {
                                setItem(value);
                                setPreview(null);
                            }}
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
                <p>Bobot dalam kelompok {percent(item.group_weight, '%', 6)}</p>
                <p>Bobot dalam proyek {percent(item.weight, '%', 6)}</p>
                {item.cancelled && (
                    <p>
                        {construction ? 'Blok' : 'Item'} ini dibatalkan pada
                        revisi periode ini. Bobotnya 0% dan realisasinya tidak
                        bisa diubah.
                    </p>
                )}
                {canEdit && (
                    <p id={realizationHintId}>
                        Isi 0 jika hasil pengukuran nol. Biarkan kosong jika
                        tahap belum diukur.
                    </p>
                )}
                <form
                    key={`${item.id}-${ownPending?.id ?? 0}-${ownPending?.submitted_at ?? ''}`}
                    onInput={(event) => {
                        const values = new FormData(event.currentTarget);
                        let progress: number | null = null;
                        for (const stage of group.stages) {
                            const raw = values.get(stage.id);
                            if (typeof raw === 'string' && raw !== '') {
                                progress =
                                    (progress ?? 0) +
                                    (Number(stage.weight) * Number(raw)) / 100;
                            }
                        }
                        setPreview({ item: item.id, progress });
                    }}
                    onSubmit={(e) => {
                        e.preventDefault();
                        if (period) {
                            const entries = new FormData(e.currentTarget);
                            router.patch(
                                update.url([project, period.id]),
                                {
                                    item: item.id,
                                    values: Object.fromEntries(
                                        group.stages.map((stage) => {
                                            const value = entries.get(stage.id);
                                            return [
                                                stage.id,
                                                typeof value === 'string'
                                                    ? value
                                                    : '',
                                            ];
                                        }),
                                    ),
                                    notes: entries.get('notes') ?? '',
                                    photos: files(entries, 'photos'),
                                    documents: files(entries, 'documents'),
                                },
                                {
                                    preserveScroll: true,
                                    onSuccess: () => setPreview(null),
                                },
                            );
                        }
                    }}
                >
                    <table className="max-sm:[&_td]:px-1 max-sm:[&_th]:px-1">
                        <thead>
                            <tr>
                                <th>Tahap pengukuran</th>
                                <th>Bobot tahap</th>
                                {period && <th>Sebelumnya</th>}
                                <th>Realisasi (%)</th>
                            </tr>
                        </thead>
                        <tbody>
                            {group.stages.map((s) => (
                                <tr key={s.id}>
                                    <td>{s.name}</td>
                                    <td>{percent(s.weight)}</td>
                                    {period && (
                                        <td>
                                            {item.previous?.[s.id] ? (
                                                <>
                                                    {percent(
                                                        item.previous[s.id]
                                                            .value,
                                                    )}
                                                    <small className="block text-muted-foreground">
                                                        {
                                                            item.previous[s.id]
                                                                .period_label
                                                        }
                                                    </small>
                                                </>
                                            ) : (
                                                'Belum ada'
                                            )}
                                        </td>
                                    )}
                                    <td>
                                        {canEdit ? (
                                            <Input
                                                className="ml-auto max-w-28 max-sm:max-w-20"
                                                type="number"
                                                min="0"
                                                max="100"
                                                step="0.0001"
                                                aria-label={s.name}
                                                aria-describedby={
                                                    realizationHintId
                                                }
                                                name={s.id}
                                                defaultValue={
                                                    (ownPending
                                                        ? ownPending.values[
                                                              s.id
                                                          ]
                                                        : item.values?.[
                                                              s.id
                                                          ]) ?? ''
                                                }
                                                placeholder="95"
                                            />
                                        ) : (
                                            percent(item.values?.[s.id])
                                        )}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                    {canEdit && (
                        <div className="mt-4 grid gap-4 sm:grid-cols-2">
                            <div className="grid gap-1.5 sm:col-span-2">
                                <label htmlFor="submission-notes">
                                    Catatan
                                </label>
                                <Textarea
                                    id="submission-notes"
                                    name="notes"
                                    maxLength={2000}
                                    defaultValue={ownPending?.notes ?? ''}
                                    placeholder="Kondisi pekerjaan, kendala, atau keterangan pengukuran"
                                />
                            </div>
                            <div className="grid min-w-0 gap-1.5">
                                <label htmlFor="submission-photos">
                                    Foto dokumentasi
                                </label>
                                <Input
                                    id="submission-photos"
                                    name="photos"
                                    type="file"
                                    accept="image/jpeg,image/png,image/webp"
                                    multiple
                                />
                                <small className="text-muted-foreground">
                                    JPG, PNG, atau WEBP. Maksimal 10 foto, 10 MB
                                    per foto.
                                </small>
                            </div>
                            <div className="grid min-w-0 gap-1.5">
                                <label htmlFor="submission-documents">
                                    Dokumen pendukung
                                </label>
                                <Input
                                    id="submission-documents"
                                    name="documents"
                                    type="file"
                                    accept=".pdf,.doc,.docx,.xls,.xlsx"
                                    multiple
                                />
                                <small className="text-muted-foreground">
                                    PDF, Word, atau Excel. Maksimal 10 dokumen,
                                    20 MB per dokumen.
                                </small>
                            </div>
                            {ownPending && (
                                <p className="sm:col-span-2">
                                    Anda masih punya pengajuan yang menunggu
                                    persetujuan. Mengirim lagi akan menggantikan
                                    nilai dan catatannya, dan menambah lampiran
                                    baru.
                                </p>
                            )}
                        </div>
                    )}
                    <div className="mt-4 flex flex-wrap items-center gap-4">
                        {canEdit && <Button>Ajukan realisasi</Button>}
                        {preview?.item === item.id ? (
                            <strong aria-live="polite">
                                Pratinjau progres {percent(preview.progress)}
                            </strong>
                        ) : (
                            <strong>
                                {construction ? 'Progres blok' : 'Progres item'}{' '}
                                {percent(item.progress)}
                            </strong>
                        )}
                        {period && (
                            <span>
                                Sebelumnya {percent(item.previous_progress)}
                            </span>
                        )}
                        <span>
                            Kontribusi {percent(item.contribution, ' poin %')}
                        </span>
                    </div>
                </form>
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

/** The files chosen in a file input, without the empty placeholder a browser sends when none is chosen. */
function files(entries: FormData, name: string): File[] {
    return entries
        .getAll(name)
        .filter(
            (entry): entry is File => entry instanceof File && entry.size > 0,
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
                                                    ({ id, start, end }) => ({
                                                        value: String(id),
                                                        label: `${start} s.d. ${end}`,
                                                    }),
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
                                                                                className="font-medium text-primary"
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
                                                                            '%',
                                                                            6,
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
