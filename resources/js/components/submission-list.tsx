import { Form, router, usePage } from '@inertiajs/react';
import { FileText } from 'lucide-react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Textarea } from '@/components/ui/textarea';
import { useCan } from '@/hooks/use-can';
import { approve, reject } from '@/routes/projects/submissions';
import {
    percent,
    type PendingSubmission,
    type Submission,
    type SubmissionStatus,
} from '@/types/monitoring';

const statusStyle: Record<
    SubmissionStatus,
    { label: string; className: string }
> = {
    pending: {
        label: 'Menunggu persetujuan',
        className:
            'bg-amber-100 text-amber-950 dark:bg-amber-950 dark:text-amber-100',
    },
    approved: {
        label: 'Disetujui',
        className:
            'bg-green-100 text-green-950 dark:bg-green-950 dark:text-green-100',
    },
    rejected: {
        label: 'Ditolak',
        className: 'bg-red-100 text-red-950 dark:bg-red-950 dark:text-red-100',
    },
};

export function formatDateTime(iso: string): string {
    return new Date(iso).toLocaleString('id-ID', {
        dateStyle: 'medium',
        timeStyle: 'short',
    });
}

function formatSize(bytes: number): string {
    return bytes >= 1048576
        ? `${(bytes / 1048576).toFixed(1)} MB`
        : `${Math.max(1, Math.round(bytes / 1024))} KB`;
}

function RejectForm({
    project,
    submission,
    onDone,
}: {
    project: number;
    submission: number;
    onDone: () => void;
}) {
    const inputId = `reject-note-${submission}`;

    return (
        <Form
            {...reject.form([project, submission])}
            options={{ preserveScroll: true }}
            onSuccess={onDone}
            className="grid gap-2"
        >
            {({ errors, processing }) => (
                <>
                    <label htmlFor={inputId}>Alasan penolakan</label>
                    <Textarea
                        id={inputId}
                        name="review_note"
                        maxLength={1000}
                        required
                        aria-invalid={!!errors.review_note}
                        aria-describedby={
                            errors.review_note ? `${inputId}-error` : undefined
                        }
                    />
                    <InputError
                        id={`${inputId}-error`}
                        message={errors.review_note}
                    />
                    <div className="flex flex-wrap gap-2">
                        <Button variant="destructive" disabled={processing}>
                            Tolak realisasi
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={onDone}
                        >
                            Batal
                        </Button>
                    </div>
                </>
            )}
        </Form>
    );
}

function SubmissionCard({
    submission,
    project,
    stageNames,
    heading,
}: {
    submission: Submission | PendingSubmission;
    project: number;
    stageNames: Record<string, string>;
    heading?: React.ReactNode;
}) {
    const can = useCan();
    const { auth } = usePage().props;
    const [rejecting, setRejecting] = useState(false);
    const [busy, setBusy] = useState(false);
    const status = statusStyle[submission.status];
    const canReview =
        submission.status === 'pending' &&
        can('realisasi.approve') &&
        submission.submitted_by !== auth.user.id;
    const photos = submission.attachments.filter(
        (file) => file.kind === 'photo',
    );
    const documents = submission.attachments.filter(
        (file) => file.kind === 'document',
    );

    return (
        <li className="grid gap-2 rounded-md border p-3">
            {heading}
            <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
                <span
                    className={`rounded px-2 py-0.5 text-xs font-medium ${status.className}`}
                >
                    {status.label}
                </span>
                <span>
                    {submission.submitted_by_name ?? 'Pengguna dihapus'} ·{' '}
                    <time dateTime={submission.submitted_at}>
                        {formatDateTime(submission.submitted_at)}
                    </time>
                </span>
            </div>
            <dl className="grid gap-x-4 gap-y-1 sm:grid-cols-2">
                {Object.entries(submission.values).map(([stage, value]) => (
                    <div key={stage} className="flex justify-between gap-2">
                        <dt>{stageNames[stage] ?? 'Tahap'}</dt>
                        <dd>
                            {value === null ? 'Dikosongkan' : percent(value)}
                        </dd>
                    </div>
                ))}
            </dl>
            {submission.notes && (
                <p className="whitespace-pre-wrap">{submission.notes}</p>
            )}
            {photos.length > 0 && (
                <ul
                    className="flex flex-wrap gap-2"
                    aria-label="Foto dokumentasi"
                >
                    {photos.map((file) => (
                        <li key={file.id}>
                            <a
                                href={file.url}
                                target="_blank"
                                rel="noreferrer"
                                title={file.name}
                            >
                                <img
                                    src={file.url}
                                    alt={`Foto dokumentasi ${file.name}`}
                                    loading="lazy"
                                    className="size-20 rounded border object-cover"
                                />
                            </a>
                        </li>
                    ))}
                </ul>
            )}
            {documents.length > 0 && (
                <ul className="grid gap-1" aria-label="Dokumen pendukung">
                    {documents.map((file) => (
                        <li key={file.id}>
                            <a
                                href={file.url}
                                target="_blank"
                                rel="noreferrer"
                                className="inline-flex min-w-0 items-center gap-2 underline"
                            >
                                <FileText
                                    aria-hidden="true"
                                    className="size-4 shrink-0"
                                />
                                <span className="break-all">{file.name}</span>
                                <small className="shrink-0 text-muted-foreground">
                                    {formatSize(file.size)}
                                </small>
                            </a>
                        </li>
                    ))}
                </ul>
            )}
            {submission.reviewed_at && (
                <p>
                    {submission.status === 'approved' ? 'Disetujui' : 'Ditolak'}{' '}
                    oleh {submission.reviewed_by_name ?? 'pengguna dihapus'} ·{' '}
                    <time dateTime={submission.reviewed_at}>
                        {formatDateTime(submission.reviewed_at)}
                    </time>
                    {submission.review_note && (
                        <>
                            <br />
                            Alasan: {submission.review_note}
                        </>
                    )}
                </p>
            )}
            {canReview &&
                (rejecting ? (
                    <RejectForm
                        project={project}
                        submission={submission.id}
                        onDone={() => setRejecting(false)}
                    />
                ) : (
                    <div className="flex flex-wrap gap-2">
                        <Button
                            disabled={busy}
                            onClick={() =>
                                router.post(
                                    approve.url([project, submission.id]),
                                    {},
                                    {
                                        preserveScroll: true,
                                        onStart: () => setBusy(true),
                                        onFinish: () => setBusy(false),
                                    },
                                )
                            }
                        >
                            Setujui
                        </Button>
                        <Button
                            variant="outline"
                            disabled={busy}
                            onClick={() => setRejecting(true)}
                        >
                            Tolak
                        </Button>
                    </div>
                ))}
        </li>
    );
}

/** Submissions of the item being filled in, newest first. */
export function SubmissionList({
    submissions,
    project,
    stageNames,
}: {
    submissions: Submission[];
    project: number;
    stageNames: Record<string, string>;
}) {
    if (submissions.length === 0) {
        return <p>Belum ada pengajuan realisasi untuk item ini.</p>;
    }

    return (
        <ul className="grid gap-3">
            {submissions.map((submission) => (
                <SubmissionCard
                    key={submission.id}
                    submission={submission}
                    project={project}
                    stageNames={stageNames}
                />
            ))}
        </ul>
    );
}

/** Every submission waiting for a decision, across the projects the user can open. */
export function ApprovalQueue({
    approvals,
}: {
    approvals: PendingSubmission[];
}) {
    if (approvals.length === 0) {
        return (
            <section>
                <h2>Tidak ada pengajuan menunggu</h2>
                <p>Realisasi baru yang perlu diperiksa akan muncul di sini.</p>
            </section>
        );
    }

    return (
        <section>
            <h2>{approvals.length} pengajuan menunggu persetujuan</h2>
            <ul className="grid gap-3">
                {approvals.map((submission) => (
                    <SubmissionCard
                        key={submission.id}
                        submission={submission}
                        project={submission.project_id}
                        stageNames={submission.stages}
                        heading={
                            <strong>
                                {submission.project_name} ·{' '}
                                {submission.period_label} ·{' '}
                                {submission.item_name}
                            </strong>
                        }
                    />
                ))}
            </ul>
        </section>
    );
}
