import { Form, Link, router, useHttp } from '@inertiajs/react';
import { useId, useState } from 'react';
import type { FormEvent } from 'react';
import InputError from '@/components/input-error';
import { PlanCurve } from '@/components/plan-curve';
import { Button } from '@/components/ui/button';
import { Combobox } from '@/components/ui/combobox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { useCan } from '@/hooks/use-can';
import { workspace } from '@/routes';
import { period as createPeriod, update } from '@/routes/projects';
import { destroy } from '@/routes/projects/periods';
import {
    preview as previewPlan,
    store as storePlan,
} from '@/routes/projects/periodPlan';
import { percent, type Period } from '@/types/monitoring';

const targetPlaceholder = '98.5';

export function DateField({
    name,
    label,
    example,
    defaultValue,
    error,
    onChange,
}: {
    name: 'start' | 'end';
    label: string;
    example?: string;
    defaultValue?: string;
    error?: string;
    onChange?: (value: string) => void;
}) {
    const id = useId();
    const hintId = id + '-hint';
    const errorId = id + '-error';

    return (
        <div className="grid gap-1">
            <label>
                {label}
                <Input
                    name={name}
                    required
                    type="date"
                    defaultValue={defaultValue}
                    onChange={(event) => onChange?.(event.target.value)}
                    aria-invalid={!!error}
                    aria-describedby={error ? hintId + ' ' + errorId : hintId}
                />
            </label>
            <span id={hintId} className="text-xs text-muted-foreground">
                {example && `Mis. ${example}`}
            </span>
            <InputError id={errorId} message={error} />
        </div>
    );
}

function PeriodLabelField({
    value,
    error,
}: {
    value?: string | null;
    error?: string;
}) {
    const id = useId();
    const hintId = id + '-hint';
    const errorId = id + '-error';

    return (
        <div className="grid w-full max-w-sm gap-1">
            <label htmlFor={id}>Label periode (opsional)</label>
            <Input
                id={id}
                name="label"
                type="text"
                defaultValue={value ?? ''}
                maxLength={40}
                placeholder="Mis. Minggu 14"
                aria-invalid={!!error}
                aria-describedby={error ? hintId + ' ' + errorId : hintId}
            />
            <span id={hintId} className="text-xs text-muted-foreground">
                Label ini tampil pada sumbu X Kurva S. Jika dikosongkan, grafik
                menampilkan tanggal akhir periode.
            </span>
            <InputError id={errorId} message={error} />
        </div>
    );
}

export function reopenPeriod(project: number, period: Period): void {
    if (
        window.confirm(
            `Buka kembali periode ${period.start} s.d. ${period.end}? Realisasi, tanggal, target, dan label dapat diubah lagi.`,
        )
    ) {
        router.patch(
            update.url([project, period.id]),
            { reopen: true },
            { preserveScroll: true },
        );
    }
}

function deletePeriod(project: number, period: Period): void {
    const impact = period.measurement_count
        ? ` ${period.measurement_count} data realisasi tahap akan ikut terhapus.`
        : '';

    if (
        window.confirm(
            `Hapus periode ${period.start} s.d. ${period.end}?${impact}`,
        )
    ) {
        router.delete(destroy.url([project, period.id]));
    }
}

function CreatePeriodDialog({
    project,
    disabled,
}: {
    project: number;
    disabled: boolean;
}) {
    const [open, setOpen] = useState(false);

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button type="button" disabled={disabled}>
                    Buat periode
                </Button>
            </DialogTrigger>
            <DialogContent className="max-h-[85dvh] overflow-y-auto sm:max-w-xl">
                <DialogHeader>
                    <DialogTitle>Buat periode laporan</DialogTitle>
                    <DialogDescription>
                        Tentukan rentang tanggal yang belum dipakai periode
                        lain.
                    </DialogDescription>
                </DialogHeader>
                <Form
                    {...createPeriod.form(project)}
                    errorBag="createPeriod"
                    onSuccess={() => setOpen(false)}
                    className="monitoring grid items-start gap-3 sm:grid-cols-2"
                >
                    {({ errors, processing }) => (
                        <>
                            <DateField
                                name="start"
                                label="Mulai"
                                example="30 September 2020"
                                error={errors.start}
                            />
                            <DateField
                                name="end"
                                label="Sampai"
                                example="6 Oktober 2020"
                                error={errors.end}
                            />
                            <div className="grid gap-1">
                                <label>
                                    Target kumulatif (%)
                                    <Input
                                        type="number"
                                        step="0.0001"
                                        min="0"
                                        max="100"
                                        name="target"
                                        placeholder={targetPlaceholder}
                                    />
                                </label>
                                <InputError message={errors.target} />
                            </div>
                            <PeriodLabelField error={errors.label} />
                            <Button
                                className="justify-self-start"
                                disabled={processing}
                            >
                                Simpan periode baru
                            </Button>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

type PlanInput = {
    start: string;
    interval: string;
    periods: string;
    alpha: string;
    beta: string;
};

type PlanRow = {
    start: string;
    end: string;
    label: string;
    period: number;
    target: number;
};

const intervalOptions = [
    { value: 'W', label: 'Mingguan' },
    { value: 'M', label: 'Bulanan' },
];

const planShapeFields = [
    { name: 'alpha', label: 'Alpha' },
    { name: 'beta', label: 'Beta' },
] as const;

function GeneratePlanDialog({
    project,
    defaultStart,
}: {
    project: number;
    defaultStart: string;
}) {
    const [open, setOpen] = useState(false);
    const [rows, setRows] = useState<PlanRow[] | null>(null);
    const [failure, setFailure] = useState<string | null>(null);
    const [saving, setSaving] = useState(false);
    const plan = useHttp<PlanInput, { rows: PlanRow[] }>({
        start: defaultStart,
        interval: 'W',
        periods: '',
        alpha: '2',
        beta: '2',
    });
    const processing = saving || plan.processing;

    function changeOpen(nextOpen: boolean) {
        if (processing) {
            return;
        }

        setOpen(nextOpen);
        if (!nextOpen) {
            plan.reset();
            plan.clearErrors();
            setRows(null);
            setFailure(null);
        }
    }

    // A preview only stays valid for the exact input it was calculated from.
    function change(field: keyof PlanInput, value: string) {
        plan.setData(field, value);
        setRows(null);
        setFailure(null);
    }

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (processing) {
            return;
        }

        setFailure(null);
        if (rows) {
            router.post(storePlan.url(project), plan.data, {
                errorBag: 'periodPlan',
                preserveScroll: true,
                onStart: () => setSaving(true),
                onSuccess: () => setOpen(false),
                onError: (errors) => {
                    setFailure(Object.values(errors).flat().join(' '));
                    setRows(null);
                },
                onFinish: () => setSaving(false),
            });

            return;
        }

        void plan
            .post(previewPlan.url(project), {
                onSuccess: (response) => setRows(response.rows),
                onHttpException: () => {
                    setFailure('Pratinjau gagal dimuat. Coba lagi.');

                    return false;
                },
                onNetworkError: () => {
                    setFailure('Koneksi terputus. Coba lagi.');

                    return false;
                },
            })
            .catch(() => undefined);
    }

    return (
        <Dialog open={open} onOpenChange={changeOpen}>
            <DialogTrigger asChild>
                <Button type="button" variant="outline">
                    Buat rencana otomatis
                </Button>
            </DialogTrigger>
            <DialogContent className="max-h-[85dvh] overflow-y-auto sm:max-w-3xl">
                <DialogHeader>
                    <DialogTitle>Buat rencana progres otomatis</DialogTitle>
                    <DialogDescription>
                        Buat semua periode beserta target kumulatif Kurva S.
                        Tinjau hasilnya sebelum menyimpan.
                    </DialogDescription>
                </DialogHeader>
                <form
                    className="monitoring grid min-w-0 items-start gap-3 sm:grid-cols-2"
                    onSubmit={submit}
                >
                    <DateField
                        name="start"
                        label="Tanggal mulai"
                        defaultValue={defaultStart}
                        error={plan.errors.start}
                        onChange={(value) => change('start', value)}
                    />
                    <div className="grid min-w-0 gap-1">
                        <span>Interval</span>
                        <Combobox
                            label="Interval"
                            options={intervalOptions}
                            value={plan.data.interval}
                            onValueChange={(value) => change('interval', value)}
                        />
                        <InputError message={plan.errors.interval} />
                    </div>
                    <div className="grid gap-1 sm:col-span-2">
                        <label>
                            Jumlah periode
                            <Input
                                type="number"
                                name="periods"
                                required
                                min="1"
                                max="200"
                                step="1"
                                value={plan.data.periods}
                                onChange={(event) =>
                                    change('periods', event.target.value)
                                }
                                aria-invalid={!!plan.errors.periods}
                            />
                        </label>
                        <InputError message={plan.errors.periods} />
                    </div>
                    {planShapeFields.map(({ name, label }) => (
                        <div key={name} className="grid gap-1">
                            <label>
                                <span className="flex justify-between gap-2">
                                    {label}
                                    <output className="tabular-nums">
                                        {Number(plan.data[name]).toFixed(1)}
                                    </output>
                                </span>
                                <input
                                    type="range"
                                    name={name}
                                    min="0.5"
                                    max="10"
                                    step="0.1"
                                    className="w-full accent-primary"
                                    value={plan.data[name]}
                                    onChange={(event) =>
                                        change(name, event.target.value)
                                    }
                                />
                            </label>
                            <InputError message={plan.errors[name]} />
                        </div>
                    ))}
                    <p className="text-xs text-muted-foreground sm:col-span-2">
                        Jika Alpha sama dengan Beta, Kurva S simetris. Jika Beta
                        lebih besar, progres lebih banyak di awal proyek.
                    </p>
                    {failure && (
                        <div className="sm:col-span-2">
                            <InputError message={failure} />
                        </div>
                    )}
                    {rows && (
                        <div className="min-w-0 sm:col-span-2">
                            <PlanCurve rows={rows} />
                        </div>
                    )}
                    {rows && (
                        <div className="max-h-72 overflow-auto sm:col-span-2">
                            <table>
                                <thead>
                                    <tr>
                                        <th>Label</th>
                                        <th>Periode</th>
                                        <th>Bobot periode</th>
                                        <th>Target kumulatif</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {rows.map((row) => (
                                        <tr key={row.start}>
                                            <td>{row.label}</td>
                                            <td>
                                                {row.start} s.d. {row.end}
                                            </td>
                                            <td>{percent(row.period)}</td>
                                            <td>{percent(row.target)}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                    <Button
                        className="justify-self-start"
                        disabled={processing}
                    >
                        {rows ? 'Simpan rencana' : 'Pratinjau'}
                    </Button>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function EditPeriodForm({
    project,
    period,
    onClose,
}: {
    project: number;
    period: Period;
    onClose: () => void;
}) {
    return (
        <Form
            {...update.form([project, period.id])}
            errorBag="updatePeriod"
            options={{ preserveScroll: true }}
            onSuccess={onClose}
            className="grid items-start gap-3 text-left sm:grid-cols-2 lg:grid-cols-4"
        >
            {({ errors, processing }) => (
                <>
                    <DateField
                        name="start"
                        label="Mulai"
                        defaultValue={period.start}
                        error={errors.start}
                    />
                    <DateField
                        name="end"
                        label="Sampai"
                        defaultValue={period.end}
                        error={errors.end}
                    />
                    <div className="grid gap-1">
                        <label>
                            Target kumulatif (%)
                            <Input
                                name="target"
                                type="number"
                                min="0"
                                max="100"
                                step="0.0001"
                                defaultValue={period.target ?? ''}
                                placeholder={targetPlaceholder}
                            />
                        </label>
                        <InputError message={errors.target} />
                    </div>
                    <PeriodLabelField
                        value={period.label}
                        error={errors.label}
                    />
                    <div className="flex gap-2">
                        <Button disabled={processing}>Simpan periode</Button>
                        <Button type="button" variant="ghost" onClick={onClose}>
                            Batal
                        </Button>
                    </div>
                </>
            )}
        </Form>
    );
}

export function ReportPeriodList({
    project,
    periods,
    selected,
    canCreate,
    defaultStart,
}: {
    project: number;
    periods: Period[];
    selected?: number;
    canCreate: boolean;
    defaultStart: string;
}) {
    const can = useCan();
    const [editing, setEditing] = useState<number | null>(null);

    return (
        <section>
            <div className="flex flex-wrap items-center justify-between gap-3">
                <h2>Daftar periode laporan</h2>
                <div className="flex flex-wrap gap-2">
                    {canCreate && periods.length === 0 && (
                        <GeneratePlanDialog
                            project={project}
                            defaultStart={defaultStart}
                        />
                    )}
                    <CreatePeriodDialog
                        project={project}
                        disabled={!canCreate}
                    />
                </div>
            </div>
            {!canCreate && <p>Terbitkan Form Builder terlebih dahulu.</p>}
            {periods.length === 0 ? (
                <p>Belum ada periode laporan.</p>
            ) : (
                <div className="overflow-x-auto">
                    <table>
                        <thead>
                            <tr>
                                <th>Periode</th>
                                <th>Label</th>
                                <th>Target</th>
                                <th>Status</th>
                                <th>Realisasi terisi</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            {periods.map((period) =>
                                editing === period.id && !period.closed_at ? (
                                    <tr key={period.id}>
                                        <td colSpan={6}>
                                            <EditPeriodForm
                                                project={project}
                                                period={period}
                                                onClose={() => setEditing(null)}
                                            />
                                        </td>
                                    </tr>
                                ) : (
                                    <tr
                                        key={period.id}
                                        className={
                                            period.id === selected
                                                ? 'bg-accent/50'
                                                : undefined
                                        }
                                        aria-current={
                                            period.id === selected
                                                ? 'true'
                                                : undefined
                                        }
                                    >
                                        <td>
                                            {period.start} s.d. {period.end}
                                        </td>
                                        <td>{period.label ?? '-'}</td>
                                        <td>{percent(period.target)}</td>
                                        <td>
                                            {period.closed_at
                                                ? 'Ditutup'
                                                : 'Terbuka'}
                                        </td>
                                        <td>{period.measurement_count}</td>
                                        <td>
                                            <div className="flex flex-wrap justify-end gap-2">
                                                {can('realisasi.manage') && (
                                                    <Button asChild size="sm">
                                                        <Link
                                                            href={workspace(
                                                                'input',
                                                                {
                                                                    query: {
                                                                        project,
                                                                        period: period.id,
                                                                    },
                                                                },
                                                            )}
                                                        >
                                                            Isi realisasi
                                                        </Link>
                                                    </Button>
                                                )}
                                                {period.closed_at ? (
                                                    <Button
                                                        size="sm"
                                                        variant="outline"
                                                        onClick={() =>
                                                            reopenPeriod(
                                                                project,
                                                                period,
                                                            )
                                                        }
                                                    >
                                                        Buka kembali
                                                    </Button>
                                                ) : (
                                                    <>
                                                        <Button
                                                            size="sm"
                                                            variant="outline"
                                                            onClick={() =>
                                                                setEditing(
                                                                    period.id,
                                                                )
                                                            }
                                                        >
                                                            Edit
                                                        </Button>
                                                        <Button
                                                            size="sm"
                                                            variant="destructive"
                                                            onClick={() =>
                                                                deletePeriod(
                                                                    project,
                                                                    period,
                                                                )
                                                            }
                                                        >
                                                            Hapus
                                                        </Button>
                                                    </>
                                                )}
                                            </div>
                                        </td>
                                    </tr>
                                ),
                            )}
                        </tbody>
                    </table>
                </div>
            )}
        </section>
    );
}
