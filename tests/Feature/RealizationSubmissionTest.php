<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\ProgressEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class RealizationSubmissionTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $member;

    private User $reviewer;

    /** @var array{project: int, period: int, item: string, prep: string, paint: string} */
    private array $ids;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->owner = User::factory()->create();
        $this->member = User::factory()->create();
        $this->reviewer = User::factory()->admin()->create();
        $this->ids = $this->vessel();
        foreach ([$this->member, $this->reviewer] as $user) {
            DB::table('project_members')->insert(['project_id' => $this->ids['project'], 'user_id' => $user->id]);
        }
    }

    /**
     * One item worth 10% of the project, measured in stages of 60% and 40%.
     *
     * @return array{project: int, period: int, item: string, prep: string, paint: string}
     */
    private function vessel(): array
    {
        $ids = ['item' => (string) Str::uuid(), 'prep' => (string) Str::uuid(), 'paint' => (string) Str::uuid()];
        $structure = json_encode([[
            'id' => (string) Str::uuid(),
            'name' => 'Lambung',
            'stages' => [
                ['id' => $ids['prep'], 'name' => 'Persiapan', 'weight' => 60],
                ['id' => $ids['paint'], 'name' => 'Pengecatan', 'weight' => 40],
            ],
            'items' => [['id' => $ids['item'], 'name' => 'Blok A', 'weight' => 10]],
        ]]);
        $project = DB::table('projects')->insertGetId(['user_id' => $this->owner->id, 'code' => 'TB-1', 'name' => 'Tug', 'yard' => 'Galangan', 'start' => '2026-01-01', 'end' => '2026-12-31', 'draft' => '[]']);
        $baseline = DB::table('baselines')->insertGetId(['project_id' => $project, 'revision' => 1, 'structure' => $structure]);
        $period = DB::table('report_periods')->insertGetId(['baseline_id' => $baseline, 'start' => '2026-01-01', 'end' => '2026-01-07', 'target' => 5]);

        return $ids + ['project' => $project, 'period' => $period];
    }

    /** @param  array<string, mixed>  $extra */
    private function submitAs(User $user, array $extra = [], int $value = 50): TestResponse
    {
        return $this->actingAs($user)->patch(route('projects.update', [$this->ids['project'], $this->ids['period']]), array_merge([
            'item' => $this->ids['item'],
            'stage' => $this->ids['prep'],
            'value' => $value,
        ], $extra));
    }

    private function pendingId(): int
    {
        return (int) DB::table('measurement_submissions')->where('status', 'pending')->value('id');
    }

    /** @param  array<string, mixed>  $data */
    private function review(User $user, string $action, array $data = []): TestResponse
    {
        return $this->actingAs($user)->post(route("projects.submissions.$action", [$this->ids['project'], $this->pendingId()]), $data);
    }

    public function test_a_member_submission_keeps_who_when_notes_and_files_but_leaves_progress_unchanged(): void
    {
        $this->submitAs($this->member, [
            'notes' => 'Pengelasan blok A selesai',
            'photos' => [UploadedFile::fake()->image('lambung.jpg')],
            'documents' => [UploadedFile::fake()->create('berita-acara.pdf', 120, 'application/pdf')],
        ])->assertSessionHasNoErrors();

        $submission = DB::table('measurement_submissions')->first();
        $this->assertSame('pending', $submission->status);
        $this->assertSame($this->member->id, $submission->submitted_by);
        $this->assertSame('Pengelasan blok A selesai', $submission->notes);
        $this->assertNotNull($submission->submitted_at);
        $this->assertDatabaseCount('measurements', 0);
        $this->assertDatabaseHas('submission_attachments', ['submission_id' => $submission->id, 'kind' => 'photo', 'original_name' => 'lambung.jpg']);
        $this->assertDatabaseHas('submission_attachments', ['submission_id' => $submission->id, 'kind' => 'document', 'original_name' => 'berita-acara.pdf']);
        foreach (DB::table('submission_attachments')->pluck('path') as $path) {
            Storage::disk('local')->assertExists($path);
        }

        $this->get(route('workspace', ['section' => 'input', 'project' => $this->ids['project']]))->assertInertia(fn (Assert $page) => $page
            ->where('report.actual', null)
            ->where('submissions.0.status', 'pending')
            ->where('submissions.0.submitted_by_name', $this->member->name)
            ->has('submissions.0.attachments', 2));
    }

    public function test_a_second_submission_by_the_same_user_replaces_the_pending_one(): void
    {
        $this->submitAs($this->member, ['photos' => [UploadedFile::fake()->image('a.jpg')]]);
        $this->submitAs($this->member, ['notes' => 'Koreksi'], 70);

        $this->assertDatabaseCount('measurement_submissions', 1);
        $this->assertSame('Koreksi', DB::table('measurement_submissions')->value('notes'));
        $this->assertEquals(70, DB::table('measurement_submissions')->value('value'));
        $this->assertDatabaseCount('submission_attachments', 1);
    }

    public function test_each_stage_waits_and_is_replaced_on_its_own(): void
    {
        $this->submitAs($this->member);
        $this->submitAs($this->member, ['stage' => $this->ids['paint'], 'value' => 20]);
        $this->submitAs($this->member, ['stage' => $this->ids['paint'], 'value' => 30]);

        $this->assertDatabaseCount('measurement_submissions', 2);
        $this->assertDatabaseHas('measurement_submissions', ['stage' => $this->ids['prep'], 'value' => 50]);
        $this->assertDatabaseHas('measurement_submissions', ['stage' => $this->ids['paint'], 'value' => 30]);
    }

    public function test_approving_one_stage_leaves_the_other_waiting_and_unmeasured(): void
    {
        $this->submitAs($this->member);
        $first = $this->pendingId();
        $this->submitAs($this->member, ['stage' => $this->ids['paint'], 'value' => 20]);

        $this->actingAs($this->reviewer)->post(route('projects.submissions.approve', [$this->ids['project'], $first]))->assertSessionHasNoErrors();

        $this->assertDatabaseCount('measurements', 1);
        $this->assertDatabaseHas('measurements', ['stage' => $this->ids['prep'], 'value' => 50]);
        $this->assertDatabaseHas('measurement_submissions', ['stage' => $this->ids['paint'], 'status' => 'pending']);
    }

    public function test_a_submission_needs_a_stage_of_the_item(): void
    {
        $this->submitAs($this->member, ['stage' => null])->assertSessionHasErrors('stage');
        $this->submitAs($this->member, ['stage' => (string) Str::uuid()])->assertNotFound();

        $this->assertDatabaseCount('measurement_submissions', 0);
    }

    public function test_the_api_period_detail_shows_each_stages_latest_submission(): void
    {
        $this->submitAs($this->member, ['notes' => 'Dari galangan', 'photos' => [UploadedFile::fake()->image('a.jpg')]]);
        Sanctum::actingAs($this->member);

        $this->getJson(route('api.v1.periods.show', [$this->ids['project'], $this->ids['period']]))
            ->assertOk()
            ->assertJsonPath('data.groups.0.items.0.stages.0.submission.status', 'pending')
            ->assertJsonPath('data.groups.0.items.0.stages.0.submission.value', 50)
            ->assertJsonPath('data.groups.0.items.0.stages.0.submission.attachments.0.name', 'a.jpg')
            ->assertJsonPath('data.groups.0.items.0.stages.1.submission', null);
    }

    public function test_approving_writes_the_values_and_counts_in_the_progress(): void
    {
        $this->submitAs($this->member);

        $this->review($this->reviewer, 'approve')->assertSessionHasNoErrors();

        $this->assertDatabaseHas('measurements', ['period_id' => $this->ids['period'], 'item' => $this->ids['item'], 'stage' => $this->ids['prep'], 'value' => 50]);
        $this->assertDatabaseHas('measurement_submissions', ['status' => 'approved', 'reviewed_by' => $this->reviewer->id]);
        $this->assertNotNull(DB::table('measurement_submissions')->value('reviewed_at'));
        $this->get(route('workspace', ['section' => 'input', 'project' => $this->ids['project']]))
            ->assertInertia(fn (Assert $page) => $page->where('report.actual', 3));
    }

    public function test_a_reviewer_cannot_approve_or_reject_their_own_submission(): void
    {
        $this->submitAs($this->reviewer);

        $this->review($this->reviewer, 'approve')->assertForbidden();
        $this->review($this->reviewer, 'reject', ['review_note' => 'Salah'])->assertForbidden();
        $this->assertDatabaseCount('measurements', 0);
    }

    public function test_only_a_user_with_the_approve_permission_can_review(): void
    {
        $this->submitAs($this->owner);

        $this->review($this->member, 'approve')->assertForbidden();
        $this->review($this->member, 'reject', ['review_note' => 'Tidak'])->assertForbidden();
        $this->assertDatabaseHas('measurement_submissions', ['status' => 'pending']);
    }

    public function test_rejecting_needs_a_reason_and_keeps_the_values_out_of_the_progress(): void
    {
        $this->submitAs($this->member);

        $this->review($this->reviewer, 'reject')->assertSessionHasErrors('review_note');
        $this->review($this->reviewer, 'reject', ['review_note' => 'Foto kurang jelas'])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('measurement_submissions', ['status' => 'rejected', 'review_note' => 'Foto kurang jelas', 'reviewed_by' => $this->reviewer->id]);
        $this->assertDatabaseCount('measurements', 0);

        $this->submitAs($this->member, [], 60)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('measurement_submissions', 2);
    }

    public function test_a_processed_submission_cannot_be_reviewed_again(): void
    {
        $this->submitAs($this->member);
        $id = $this->pendingId();
        $this->review($this->reviewer, 'approve');

        $this->actingAs($this->reviewer)->post(route('projects.submissions.reject', [$this->ids['project'], $id]), ['review_note' => 'Terlambat'])
            ->assertSessionHasErrors('submission');
        $this->assertDatabaseHas('measurement_submissions', ['id' => $id, 'status' => 'approved']);
    }

    public function test_a_submission_cannot_be_approved_after_its_period_is_closed(): void
    {
        $this->submitAs($this->member);
        DB::table('report_periods')->where('id', $this->ids['period'])->update(['closed_at' => now()]);

        $this->review($this->reviewer, 'approve')->assertSessionHasErrors('period');
        $this->assertDatabaseCount('measurements', 0);
    }

    public function test_a_user_outside_the_project_cannot_submit_or_review(): void
    {
        $stranger = User::factory()->admin()->create();
        $this->submitAs($this->member);

        $this->submitAs($stranger)->assertNotFound();
        $this->review($stranger, 'approve')->assertNotFound();
        $this->assertDatabaseCount('measurement_submissions', 1);
    }

    public function test_a_member_cannot_change_the_plan_but_the_owner_can(): void
    {
        $url = route('projects.update', [$this->ids['project'], $this->ids['period']]);

        $this->actingAs($this->member)->patch($url, ['target' => 9])->assertNotFound();
        $this->actingAs($this->owner)->patch($url, ['target' => 9])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('report_periods', ['id' => $this->ids['period'], 'target' => 9]);
    }

    public function test_invalid_attachments_are_rejected(): void
    {
        $this->submitAs($this->member, [
            'photos' => [UploadedFile::fake()->create('virus.exe', 10, 'application/octet-stream')],
            'documents' => [UploadedFile::fake()->create('besar.pdf', 21000, 'application/pdf')],
        ])->assertSessionHasErrors(['photos.0', 'documents.0']);

        $this->assertDatabaseCount('measurement_submissions', 0);
    }

    public function test_attachments_download_only_for_people_who_can_open_the_project(): void
    {
        $this->submitAs($this->member, ['photos' => [UploadedFile::fake()->image('lambung.jpg')]]);
        $attachment = DB::table('submission_attachments')->value('id');

        $this->actingAs($this->reviewer)->get(route('submissions.attachments.show', $attachment))->assertOk();
        $this->actingAs(User::factory()->create())->get(route('submissions.attachments.show', $attachment))->assertNotFound();
    }

    public function test_the_approval_menu_lists_waiting_submissions_of_accessible_projects(): void
    {
        $this->submitAs($this->member, ['notes' => 'Siap dicek']);

        $this->actingAs($this->reviewer)->get(route('workspace', ['section' => 'approval']))->assertInertia(fn (Assert $page) => $page
            ->has('approvals', 1)
            ->where('approvals.0.item_name', 'Blok A')
            ->where('approvals.0.stage_name', 'Persiapan')
            ->where('approvals.0.project_id', $this->ids['project'])
            ->where('approvals.0.notes', 'Siap dicek'));
        $this->actingAs($this->member)->get(route('workspace', ['section' => 'approval']))->assertForbidden();
    }

    public function test_a_waiting_submission_counts_as_measured_work(): void
    {
        $this->submitAs($this->member);

        $this->assertSame([$this->ids['prep']], ProgressEntry::measuredStages($this->ids['project'])->pluck('stage')->all());
    }

    public function test_the_owner_manages_project_members(): void
    {
        $newcomer = User::factory()->create();
        $store = route('projects.members.store', $this->ids['project']);

        $this->actingAs($this->member)->post($store, ['user_id' => $newcomer->id])->assertNotFound();
        $this->actingAs($this->owner)->post($store, ['user_id' => $newcomer->id])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('project_members', ['project_id' => $this->ids['project'], 'user_id' => $newcomer->id]);
        $this->actingAs($this->owner)->post($store, ['user_id' => $this->owner->id])->assertSessionHasErrors('user_id');

        $this->actingAs($this->owner)->delete(route('projects.members.destroy', [$this->ids['project'], $newcomer->id]))->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('project_members', ['user_id' => $newcomer->id]);
    }

    public function test_the_mobile_api_submits_with_files_and_reviews_through_tokens(): void
    {
        Sanctum::actingAs($this->member);
        $target = ['project' => $this->ids['project'], 'period' => $this->ids['period']];

        $this->post(route('api.v1.periods.submissions.store', $target), [
            'item' => $this->ids['item'],
            'stage' => $this->ids['prep'],
            'value' => 40,
            'notes' => 'Dari lapangan',
            'photos' => [UploadedFile::fake()->image('foto.jpg')],
        ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.submission.status', 'pending')
            ->assertJsonPath('data.submission.attachments.0.kind', 'photo');
        $id = $this->pendingId();
        $attachment = DB::table('submission_attachments')->value('id');

        $this->getJson(route('api.v1.periods.submissions.index', $target + ['item' => $this->ids['item']]))
            ->assertOk()->assertJsonCount(1, 'data');
        $this->getJson(route('api.v1.submissions.pending'))->assertForbidden();
        $this->postJson(route('api.v1.submissions.approve', [$this->ids['project'], $id]))->assertForbidden();

        Sanctum::actingAs($this->reviewer);
        $this->getJson(route('api.v1.submissions.pending'))
            ->assertOk()
            ->assertJsonPath('data.0.id', $id)
            ->assertJsonPath('data.0.project_name', 'Tug')
            ->assertJsonPath('data.0.submitted_by.id', $this->member->id);
        $this->get(route('api.v1.submissions.attachments.show', $attachment))->assertOk();
        $this->postJson(route('api.v1.submissions.reject', [$this->ids['project'], $id]))->assertJsonValidationErrors('review_note');
        $this->postJson(route('api.v1.submissions.approve', [$this->ids['project'], $id]))
            ->assertOk()
            ->assertJsonPath('data.status', 'approved')
            ->assertJsonPath('data.reviewed_by', $this->reviewer->name);
        $this->assertDatabaseHas('measurements', ['item' => $this->ids['item'], 'stage' => $this->ids['prep'], 'value' => 40]);
    }
}
