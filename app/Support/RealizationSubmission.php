<?php

namespace App\Support;

use App\Models\User;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use stdClass;

/**
 * A realization entry waits here with its notes and attachments until a reviewer approves it.
 * Approving writes the values into `measurements`, which is the only table the reports read.
 */
class RealizationSubmission
{
    public const string PENDING = 'pending';

    public const string APPROVED = 'approved';

    public const string REJECTED = 'rejected';

    public const string PHOTO = 'photo';

    public const string DOCUMENT = 'document';

    public const array RULES = ProgressEntry::STAGE_RULES + [
        'notes' => 'nullable|string|max:2000',
        'photos' => 'nullable|array|max:10',
        'photos.*' => 'file|image|mimes:jpg,jpeg,png,webp|max:10240',
        'documents' => 'nullable|array|max:10',
        'documents.*' => 'file|mimes:pdf,doc,docx,xls,xlsx|max:20480',
    ];

    public const array MESSAGES = [
        'stage.required' => 'Pilih tahap pekerjaan.',
        'value.present' => 'Isi progres tahap.',
        'value.numeric' => 'Progres tahap harus berupa angka.',
        'value.between' => 'Progres tahap harus 0 sampai 100.',
        'value.decimal' => 'Progres tahap maksimal 4 angka desimal.',
        'notes.max' => 'Catatan maksimal 2000 karakter.',
        'photos.max' => 'Maksimal 10 foto per pengajuan.',
        'photos.*.image' => 'Foto harus berupa gambar JPG, PNG, atau WEBP.',
        'photos.*.mimes' => 'Foto harus berupa gambar JPG, PNG, atau WEBP.',
        'photos.*.max' => 'Ukuran satu foto maksimal 10 MB.',
        'photos.*.uploaded' => 'Foto gagal diunggah. Coba lagi atau perkecil ukurannya.',
        'documents.max' => 'Maksimal 10 dokumen per pengajuan.',
        'documents.*.mimes' => 'Dokumen harus berupa PDF, Word, atau Excel.',
        'documents.*.max' => 'Ukuran satu dokumen maksimal 20 MB.',
        'documents.*.uploaded' => 'Dokumen gagal diunggah. Coba lagi atau perkecil ukurannya.',
    ];

    /**
     * Record one stage value for review. A pending entry by the same user for the same stage, item,
     * and period is replaced, so a correction does not leave a trail of stale entries.
     *
     * @param  array<string, mixed>  $data  validated against RULES
     */
    public static function submit(stdClass $period, int $project, User $user, array $data): int
    {
        ProgressEntry::ensureEntryAllowed($period, ['item' => $data['item'], 'values' => [$data['stage'] => $data['value']]]);
        $now = now();
        $fields = [
            'value' => $data['value'],
            'notes' => $data['notes'] ?? null,
            'submitted_at' => $now,
            'updated_at' => $now,
        ];
        $existing = DB::table('measurement_submissions')->where([
            'period_id' => $period->id,
            'item' => $data['item'],
            'stage' => $data['stage'],
            'status' => self::PENDING,
            'submitted_by' => $user->id,
        ])->lockForUpdate()->first();

        if ($existing) {
            DB::table('measurement_submissions')->where('id', $existing->id)->update($fields);
            $id = $existing->id;
        } else {
            $id = DB::table('measurement_submissions')->insertGetId($fields + [
                'period_id' => $period->id,
                'item' => $data['item'],
                'stage' => $data['stage'],
                'status' => self::PENDING,
                'submitted_by' => $user->id,
                'created_at' => $now,
            ]);
        }

        self::attach($project, $id, self::PHOTO, $data['photos'] ?? []);
        self::attach($project, $id, self::DOCUMENT, $data['documents'] ?? []);

        return $id;
    }

    /** Copy the submitted stage value into `measurements` and mark the entry approved. */
    public static function approve(User $reviewer, int $project, int $submission): void
    {
        self::review($reviewer, $project, $submission, function (stdClass $period, stdClass $row) use ($reviewer): void {
            ProgressEntry::saveMeasurements($period, [
                'item' => $row->item,
                'values' => [$row->stage => $row->value],
            ]);
            self::close($row, self::APPROVED, $reviewer, null);
        });
    }

    public static function reject(User $reviewer, int $project, int $submission, string $note): void
    {
        self::review($reviewer, $project, $submission, function (stdClass $period, stdClass $row) use ($reviewer, $note): void {
            ProgressEntry::ensureOpen($period);
            self::close($row, self::REJECTED, $reviewer, $note);
        });
    }

    /** Find a submission of the project, or answer 404. */
    public static function find(int $project, int $submission): stdClass
    {
        return DB::table('measurement_submissions as s')
            ->join('report_periods as p', 'p.id', '=', 's.period_id')
            ->join('baselines as b', 'b.id', '=', 'p.baseline_id')
            ->where('b.project_id', $project)->where('s.id', $submission)
            ->select('s.*')->firstOrFail();
    }

    /** Find an attachment of a project the user can open, or answer 404. */
    public static function attachmentFor(User $user, int $attachment): stdClass
    {
        return DB::table('submission_attachments as a')
            ->join('measurement_submissions as s', 's.id', '=', 'a.submission_id')
            ->join('report_periods as p', 'p.id', '=', 's.period_id')
            ->join('baselines as b', 'b.id', '=', 'p.baseline_id')
            ->whereIn('b.project_id', ProgressEntry::accessibleProjects($user)->select('id'))
            ->where('a.id', $attachment)
            ->select('a.*')->firstOrFail();
    }

    /**
     * @param  Collection<int, int>|list<int>  $periods
     * @return Collection<int, stdClass>
     */
    public static function pendingForPeriods(Collection|array $periods): Collection
    {
        return DB::table('measurement_submissions')->whereIn('period_id', $periods)->where('status', self::PENDING)->get();
    }

    /**
     * Every submission of a period, newest first, ready to send to a client.
     *
     * @param  Closure(stdClass): string  $url  builds the download link of an attachment
     * @return list<array<string, mixed>>
     */
    public static function forPeriod(int $period, Closure $url): array
    {
        return self::present(self::query()->where('s.period_id', $period)->get(), $url);
    }

    /**
     * The newest submission of each stage in a period, keyed by item, then stage.
     *
     * @param  Closure(stdClass): string  $url
     * @return array<string, array<string, array<string, mixed>>>
     */
    public static function latestByStage(int $period, Closure $url): array
    {
        $latest = [];
        foreach (self::forPeriod($period, $url) as $submission) {
            $latest[$submission['item']][$submission['stage']] ??= $submission;
        }

        return $latest;
    }

    /**
     * The waiting submissions of every project the user can open, oldest first.
     *
     * @param  Closure(stdClass): string  $url
     * @return list<array<string, mixed>>
     */
    public static function pendingFor(User $user, Closure $url): array
    {
        $rows = self::query()
            ->join('report_periods as p', 'p.id', '=', 's.period_id')
            ->join('baselines as b', 'b.id', '=', 'p.baseline_id')
            ->join('projects as pr', 'pr.id', '=', 'b.project_id')
            ->whereIn('b.project_id', ProgressEntry::accessibleProjects($user)->select('id'))
            ->where('s.status', self::PENDING)
            ->reorder('s.submitted_at')
            ->addSelect('b.project_id', 'pr.name as project_name', 'p.label as period_label', 'p.end as period_end', 'b.structure')
            ->get();

        $byId = $rows->keyBy('id');

        return array_map(function (array $entry) use ($byId): array {
            $row = $byId->get($entry['id']);
            $entry['project_id'] = (int) $row->project_id;
            $entry['project_name'] = $row->project_name;
            $entry['period_label'] = filled($row->period_label) ? $row->period_label : $row->period_end;
            $entry += self::describeStage($row->structure, $row->item, $row->stage);

            return $entry;
        }, self::present($rows, $url));
    }

    private static function query(): Builder
    {
        return DB::table('measurement_submissions as s')
            ->leftJoin('users as u', 'u.id', '=', 's.submitted_by')
            ->leftJoin('users as r', 'r.id', '=', 's.reviewed_by')
            ->select('s.*', 'u.name as submitter_name', 'r.name as reviewer_name')
            ->orderByDesc('s.submitted_at')->orderByDesc('s.id');
    }

    /**
     * @param  Collection<int, stdClass>  $rows
     * @param  Closure(stdClass): string  $url
     * @return list<array<string, mixed>>
     */
    private static function present(Collection $rows, Closure $url): array
    {
        $attachments = DB::table('submission_attachments')->whereIn('submission_id', $rows->pluck('id'))->orderBy('id')->get()->groupBy('submission_id');

        return $rows->map(fn (stdClass $row): array => [
            'id' => (int) $row->id,
            'period_id' => (int) $row->period_id,
            'item' => $row->item,
            'stage' => $row->stage,
            'status' => $row->status,
            'value' => $row->value === null ? null : (float) $row->value,
            'notes' => $row->notes,
            'submitted_by' => $row->submitted_by === null ? null : (int) $row->submitted_by,
            'submitted_by_name' => $row->submitter_name,
            'submitted_at' => Carbon::parse($row->submitted_at)->toIso8601String(),
            'reviewed_by_name' => $row->reviewer_name,
            'reviewed_at' => $row->reviewed_at === null ? null : Carbon::parse($row->reviewed_at)->toIso8601String(),
            'review_note' => $row->review_note,
            'attachments' => $attachments->get($row->id, collect())->map(fn (stdClass $file): array => [
                'id' => (int) $file->id,
                'kind' => $file->kind,
                'name' => $file->original_name,
                'mime' => $file->mime,
                'size' => (int) $file->size,
                'url' => $url($file),
            ])->values()->all(),
        ])->values()->all();
    }

    /**
     * @return array{item_name: string, stage_name: string}
     */
    private static function describeStage(string $structure, string $item, string $stage): array
    {
        foreach (json_decode($structure, true, flags: JSON_THROW_ON_ERROR) as $group) {
            foreach ($group['items'] as $row) {
                if ($row['id'] === $item) {
                    return ['item_name' => $row['name'] ?? '', 'stage_name' => array_column($group['stages'], 'name', 'id')[$stage] ?? ''];
                }
            }
        }

        return ['item_name' => '', 'stage_name' => ''];
    }

    /** @param  Closure(stdClass, stdClass): void  $callback */
    private static function review(User $reviewer, int $project, int $submission, Closure $callback): void
    {
        $periodId = self::find($project, $submission)->period_id;
        ProgressEntry::withPeriod($reviewer, $project, $periodId, function (stdClass $period) use ($reviewer, $submission, $callback): void {
            $row = DB::table('measurement_submissions')->where('id', $submission)->lockForUpdate()->firstOrFail();
            if ($row->status !== self::PENDING) {
                throw ValidationException::withMessages(['submission' => 'Pengajuan ini sudah diproses.']);
            }
            abort_if($row->submitted_by === $reviewer->id, 403, 'Pengajuan sendiri tidak bisa disetujui atau ditolak.');
            $callback($period, $row);
        });
    }

    private static function close(stdClass $row, string $status, User $reviewer, ?string $note): void
    {
        DB::table('measurement_submissions')->where('id', $row->id)->update([
            'status' => $status,
            'reviewed_by' => $reviewer->id,
            'reviewed_at' => now(),
            'review_note' => $note,
            'updated_at' => now(),
        ]);
    }

    /** @param  list<UploadedFile>  $files */
    private static function attach(int $project, int $submission, string $kind, array $files): void
    {
        foreach ($files as $file) {
            DB::table('submission_attachments')->insert([
                'submission_id' => $submission,
                'kind' => $kind,
                'path' => $file->store("realization/$project/$submission", 'local'),
                'original_name' => $file->getClientOriginalName(),
                'mime' => $file->getClientMimeType(),
                'size' => $file->getSize(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public static function deleteFiles(int $project): void
    {
        Storage::disk('local')->deleteDirectory("realization/$project");
    }
}
