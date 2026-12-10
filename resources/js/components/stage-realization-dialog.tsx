import { Form } from '@inertiajs/react';
import { useId, useState } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { update } from '@/routes/projects';
import {
    leafStages,
    percent,
    stageLabel,
    type Group,
    type Item,
    type LeafStage,
    type Submission,
} from '@/types/monitoring';

type Props = {
    project: number;
    period: number;
    group: Group;
    item: Item;
    stage: LeafStage;
    ownPending?: Submission;
};

/** Item progress from the approved stage values, with one stage replaced by the value being typed. */
function previewProgress(
    group: Group,
    item: Item,
    stage: string,
    typed: string,
): number | null {
    let progress: number | null = null;

    for (const { id, weight } of leafStages(group)) {
        const value = id === stage ? typed : item.values?.[id];

        if (value != null && value !== '') {
            progress = (progress ?? 0) + (Number(weight) * Number(value)) / 100;
        }
    }

    return progress;
}

/** A file input with nothing chosen still submits one empty file, which the server would reject. */
function withoutEmptyFiles<T extends Record<string, unknown>>(data: T): T {
    const chosen = (value: unknown) =>
        [value]
            .flat()
            .filter((file) => file instanceof File && file.size > 0) as File[];

    return {
        ...data,
        photos: chosen(data.photos),
        documents: chosen(data.documents),
    };
}

function fieldError(
    errors: Record<string, string>,
    field: string,
): string | undefined {
    return Object.entries(errors).find(
        ([key]) => key === field || key.startsWith(`${field}.`),
    )?.[1];
}

function StageRealizationForm({
    project,
    period,
    group,
    item,
    stage,
    ownPending,
    onDone,
}: Props & { onDone: () => void }) {
    const id = useId();
    const initial = String(
        (ownPending ? ownPending.value : item.values?.[stage.id]) ?? '',
    );
    const [value, setValue] = useState(initial);
    const previous = item.previous?.[stage.id];

    return (
        <Form
            {...update.form([project, period])}
            errorBag="stageRealization"
            transform={withoutEmptyFiles}
            options={{ preserveScroll: true }}
            onSuccess={onDone}
            className="monitoring grid min-w-0 gap-4"
        >
            {({ errors, processing }) => {
                const described = (field: string, hint: string) => ({
                    'aria-invalid': !!fieldError(errors, field),
                    'aria-describedby': fieldError(errors, field)
                        ? `${hint} ${id}-${field}-error`
                        : hint,
                });
                const error = (field: string) => (
                    <InputError
                        id={`${id}-${field}-error`}
                        role="alert"
                        message={fieldError(errors, field)}
                    />
                );

                return (
                    <>
                        <input type="hidden" name="item" value={item.id} />
                        <input type="hidden" name="stage" value={stage.id} />
                        {error('period')}
                        {error('item')}
                        {error('stage')}
                        <div className="grid gap-1.5">
                            <label htmlFor={`${id}-value`}>
                                Progres tahap (%)
                            </label>
                            <Input
                                id={`${id}-value`}
                                className="max-w-40"
                                type="number"
                                name="value"
                                min="0"
                                max="100"
                                step="0.0001"
                                value={value}
                                onChange={(event) =>
                                    setValue(event.target.value)
                                }
                                {...described('value', `${id}-value-hint`)}
                            />
                            <span
                                id={`${id}-value-hint`}
                                className="text-xs text-muted-foreground"
                            >
                                Isi 0 jika hasil pengukuran nol. Biarkan kosong
                                jika tahap belum diukur.
                                {previous &&
                                    ` Sebelumnya ${percent(previous.value)} (${previous.period_label}).`}
                            </span>
                            {error('value')}
                        </div>
                        <strong aria-live="polite" className="text-sm">
                            Pratinjau progres item{' '}
                            {percent(
                                previewProgress(group, item, stage.id, value),
                            )}
                        </strong>
                        <div className="grid gap-1.5">
                            <label htmlFor={`${id}-notes`}>Catatan</label>
                            <Textarea
                                id={`${id}-notes`}
                                name="notes"
                                maxLength={2000}
                                defaultValue={ownPending?.notes ?? ''}
                                placeholder="Kondisi pekerjaan, kendala, atau keterangan pengukuran"
                                aria-invalid={!!fieldError(errors, 'notes')}
                                aria-describedby={
                                    fieldError(errors, 'notes')
                                        ? `${id}-notes-error`
                                        : undefined
                                }
                            />
                            {error('notes')}
                        </div>
                        <div className="grid min-w-0 gap-1.5">
                            <label htmlFor={`${id}-photos`}>
                                Foto dokumentasi
                            </label>
                            <Input
                                id={`${id}-photos`}
                                name="photos[]"
                                type="file"
                                accept="image/jpeg,image/png,image/webp"
                                multiple
                                {...described('photos', `${id}-photos-hint`)}
                            />
                            <span
                                id={`${id}-photos-hint`}
                                className="text-xs text-muted-foreground"
                            >
                                JPG, PNG, atau WEBP. Maksimal 10 foto, 10 MB per
                                foto.
                            </span>
                            {error('photos')}
                        </div>
                        <div className="grid min-w-0 gap-1.5">
                            <label htmlFor={`${id}-documents`}>
                                Dokumen pendukung
                            </label>
                            <Input
                                id={`${id}-documents`}
                                name="documents[]"
                                type="file"
                                accept=".pdf,.doc,.docx,.xls,.xlsx"
                                multiple
                                {...described(
                                    'documents',
                                    `${id}-documents-hint`,
                                )}
                            />
                            <span
                                id={`${id}-documents-hint`}
                                className="text-xs text-muted-foreground"
                            >
                                PDF, Word, atau Excel. Maksimal 10 dokumen, 20
                                MB per dokumen.
                            </span>
                            {error('documents')}
                        </div>
                        {ownPending && (
                            <p>
                                Pengajuan Anda untuk tahap ini masih menunggu
                                persetujuan. Mengirim lagi akan menggantikan
                                nilai dan catatannya, dan menambah lampiran
                                baru.
                            </p>
                        )}
                        <DialogFooter>
                            <DialogClose asChild>
                                <Button type="button" variant="outline">
                                    Batal
                                </Button>
                            </DialogClose>
                            <Button disabled={processing}>
                                {processing
                                    ? 'Mengirim...'
                                    : 'Ajukan realisasi'}
                            </Button>
                        </DialogFooter>
                    </>
                );
            }}
        </Form>
    );
}

/** The pop-up that submits one stage's progress, note, photos, and documents for approval. */
export function StageRealizationDialog(props: Props) {
    const [open, setOpen] = useState(false);

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button
                    type="button"
                    variant="outline"
                    aria-label={`Isi realisasi tahap ${stageLabel(props.stage)}`}
                >
                    Isi realisasi
                </Button>
            </DialogTrigger>
            <DialogContent className="max-h-[85dvh] overflow-y-auto sm:max-w-xl">
                <DialogHeader>
                    <DialogTitle>
                        Realisasi tahap {stageLabel(props.stage)}
                    </DialogTitle>
                    <DialogDescription>
                        {props.item.name} · {props.group.name}. Nilai masuk ke
                        progres setelah disetujui.
                    </DialogDescription>
                </DialogHeader>
                <StageRealizationForm
                    {...props}
                    onDone={() => setOpen(false)}
                />
            </DialogContent>
        </Dialog>
    );
}
