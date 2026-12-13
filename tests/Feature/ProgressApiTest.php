<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\TestWith;
use PragmaRX\Google2FA\Google2FA;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ProgressApiTest extends TestCase
{
    use RefreshDatabase;

    /**
     * One published item worth 10% of the project, measured in stages of 60% and 40%.
     *
     * @return array{project: int, period: int, item: string, prep: string, paint: string}
     */
    private function vessel(User $owner): array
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
        $project = DB::table('projects')->insertGetId(['user_id' => $owner->id, 'code' => 'TB-'.$owner->id, 'name' => 'Tug', 'yard' => 'Galangan', 'start' => '2026-01-01', 'end' => '2026-12-31', 'draft' => '[]']);
        $baseline = DB::table('baselines')->insertGetId(['project_id' => $project, 'revision' => 1, 'structure' => $structure]);
        $period = DB::table('report_periods')->insertGetId(['baseline_id' => $baseline, 'start' => '2026-01-01', 'end' => '2026-01-07', 'target' => 5]);

        return $ids + ['project' => $project, 'period' => $period];
    }

    public function test_login_issues_a_token_that_works_until_logout(): void
    {
        $user = User::factory()->create();

        $token = $this->postJson(route('api.v1.login'), ['email' => $user->email, 'password' => 'password', 'device_name' => 'Pixel'])
            ->assertOk()
            ->assertJsonPath('data.user.email', $user->email)
            ->json('data.token');

        $this->withToken($token)->getJson(route('api.v1.me'))->assertOk()->assertJsonPath('data.id', $user->id);
        $this->withToken($token)->getJson(route('api.v1.projects.index'))->assertOk();
        $this->withToken($token)->postJson(route('api.v1.logout'))->assertNoContent();

        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson(route('api.v1.me'))->assertUnauthorized();
    }

    public function test_login_returns_422_for_a_wrong_password(): void
    {
        $user = User::factory()->create();

        $this->postJson(route('api.v1.login'), ['email' => $user->email, 'password' => 'wrong', 'device_name' => 'Pixel'])
            ->assertJsonValidationErrors(['email' => __('auth.failed')]);

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_login_returns_403_for_an_unverified_account(): void
    {
        $user = User::factory()->unverified()->create();

        $this->postJson(route('api.v1.login'), ['email' => $user->email, 'password' => 'password', 'device_name' => 'Pixel'])
            ->assertForbidden();

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_login_requires_a_valid_authenticator_code_when_two_factor_is_enabled(): void
    {
        $google2fa = app(Google2FA::class);
        $secret = $google2fa->generateSecretKey();
        $user = User::factory()->withTwoFactor()->create(['two_factor_secret' => encrypt($secret)]);
        $credentials = ['email' => $user->email, 'password' => 'password', 'device_name' => 'Pixel'];

        $this->postJson(route('api.v1.login'), $credentials)->assertJsonValidationErrors('code');
        $this->assertDatabaseCount('personal_access_tokens', 0);

        $this->postJson(route('api.v1.login'), $credentials + ['code' => $google2fa->getCurrentOtp($secret)])->assertOk();
    }

    public function test_login_accepts_a_recovery_code_only_once(): void
    {
        $user = User::factory()->withTwoFactor()->create();
        $credentials = ['email' => $user->email, 'password' => 'password', 'device_name' => 'Pixel', 'recovery_code' => 'recovery-code-1'];

        $this->postJson(route('api.v1.login'), $credentials)->assertOk();

        $this->postJson(route('api.v1.login'), $credentials)->assertJsonValidationErrors('recovery_code');
        $this->assertDatabaseCount('personal_access_tokens', 1);
    }

    public function test_returns_401_without_a_token(): void
    {
        $this->getJson(route('api.v1.projects.index'))->assertUnauthorized();
    }

    #[TestWith(['GET', 'api.v1.projects.index'])]
    #[TestWith(['GET', 'api.v1.periods.index'])]
    #[TestWith(['GET', 'api.v1.summary'])]
    #[TestWith(['GET', 'api.v1.periods.show'])]
    #[TestWith(['POST', 'api.v1.periods.submissions.store'])]
    #[TestWith(['POST', 'api.v1.periods.close'])]
    public function test_returns_403_to_a_user_without_progress_permissions(string $method, string $route): void
    {
        $user = User::factory()->create();
        $user->syncRoles(Role::create(['name' => 'Tamu']));
        $ids = $this->vessel($user);
        Sanctum::actingAs($user);

        $this->json($method, route($route, ['project' => $ids['project'], 'period' => $ids['period']]))->assertForbidden();
    }

    #[TestWith(['GET', 'api.v1.periods.index'])]
    #[TestWith(['GET', 'api.v1.summary'])]
    #[TestWith(['GET', 'api.v1.periods.show'])]
    #[TestWith(['POST', 'api.v1.periods.submissions.store'])]
    #[TestWith(['POST', 'api.v1.periods.close'])]
    public function test_returns_404_for_another_users_project(string $method, string $route): void
    {
        $ids = $this->vessel(User::factory()->create());
        Sanctum::actingAs(User::factory()->create());

        $this->json($method, route($route, ['project' => $ids['project'], 'period' => $ids['period']]), ['item' => $ids['item'], 'stage' => $ids['prep'], 'value' => 50])
            ->assertNotFound();

        $this->assertDatabaseCount('measurements', 0);
        $this->assertDatabaseHas('report_periods', ['id' => $ids['period'], 'closed_at' => null]);
    }

    public function test_lists_only_the_users_projects_and_their_periods(): void
    {
        $user = User::factory()->create();
        $ids = $this->vessel($user);
        $this->vessel(User::factory()->create());
        Sanctum::actingAs($user);

        $this->getJson(route('api.v1.projects.index'))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $ids['project']);

        $this->getJson(route('api.v1.periods.index', $ids['project']))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $ids['period'])
            ->assertJsonPath('data.0.label', '2026-01-07')
            ->assertJsonPath('data.0.closed', false);
    }

    public function test_submitted_values_wait_for_approval_and_null_removes_a_measurement_once_approved(): void
    {
        $user = User::factory()->create();
        $ids = $this->vessel($user);
        Sanctum::actingAs($user);
        $target = ['project' => $ids['project'], 'period' => $ids['period']];

        $this->postJson(route('api.v1.periods.submissions.store', $target), ['item' => $ids['item'], 'stage' => $ids['prep'], 'value' => 50, 'notes' => 'Cat dasar selesai'])
            ->assertCreated()
            ->assertJsonPath('data.submission.status', 'pending')
            ->assertJsonPath('data.submission.notes', 'Cat dasar selesai')
            ->assertJsonPath('data.submission.submitted_by.id', $user->id)
            ->assertJsonPath('data.period.actual', null);
        $this->assertDatabaseCount('measurements', 0);
        $this->postJson(route('api.v1.periods.submissions.store', $target), ['item' => $ids['item'], 'stage' => $ids['paint'], 'value' => 25])->assertCreated();
        $this->approvePendingSubmissions();

        $this->getJson(route('api.v1.periods.show', $target))
            ->assertOk()
            ->assertJsonPath('data.actual', 4)
            ->assertJsonPath('data.groups.0.items.0.progress', 40);
        $this->assertDatabaseHas('measurements', ['period_id' => $ids['period'], 'item' => $ids['item'], 'stage' => $ids['prep'], 'value' => 50]);

        $this->postJson(route('api.v1.periods.submissions.store', $target), ['item' => $ids['item'], 'stage' => $ids['paint'], 'value' => null])->assertCreated();
        $this->approvePendingSubmissions();

        $this->assertDatabaseMissing('measurements', ['stage' => $ids['paint']]);
        $this->getJson(route('api.v1.periods.show', $target))
            ->assertOk()
            ->assertJsonPath('data.measured_stages', 1)
            ->assertJsonPath('data.expected_stages', 2)
            ->assertJsonPath('data.groups.0.items.0.stages.0.value', 50)
            ->assertJsonPath('data.groups.0.items.0.stages.1.value', null);
    }

    public function test_period_detail_shows_the_latest_value_filled_before_it(): void
    {
        $user = User::factory()->create();
        $ids = $this->vessel($user);
        $baseline = DB::table('baselines')->find(DB::table('report_periods')->where('id', $ids['period'])->value('baseline_id'));
        $structure = json_decode($baseline->structure, true);
        $structure[0]['stages'][0]['weight'] = 20;
        $structure[0]['stages'][1]['weight'] = 80;
        $revised = DB::table('baselines')->insertGetId(['project_id' => $ids['project'], 'revision' => 2, 'structure' => json_encode($structure)]);
        $week = fn (string $start, string $end, ?string $label = null): int => DB::table('report_periods')
            ->insertGetId(['baseline_id' => $revised, 'start' => $start, 'end' => $end, 'label' => $label]);
        $empty = $week('2026-01-08', '2026-01-14');
        $current = $week('2026-01-15', '2026-01-21');
        $later = $week('2026-01-22', '2026-01-28');
        DB::table('report_periods')->where('id', $ids['period'])->update(['label' => 'Minggu 1']);
        DB::table('measurements')->insert([
            ['period_id' => $ids['period'], 'item' => $ids['item'], 'stage' => $ids['prep'], 'value' => 50],
            ['period_id' => $later, 'item' => $ids['item'], 'stage' => $ids['prep'], 'value' => 90],
        ]);
        Sanctum::actingAs($user);
        $expected = ['value' => 50, 'period_id' => $ids['period'], 'period_label' => 'Minggu 1'];

        $this->getJson(route('api.v1.periods.show', [$ids['project'], $ids['period']]))
            ->assertOk()
            ->assertJsonPath('data.groups.0.items.0.previous_progress', null)
            ->assertJsonPath('data.groups.0.items.0.stages.0.previous', null);
        $this->getJson(route('api.v1.periods.show', [$ids['project'], $current]))
            ->assertOk()
            ->assertJsonPath('data.groups.0.items.0.previous_progress', 10)
            ->assertJsonPath('data.groups.0.items.0.stages.0.previous', $expected)
            ->assertJsonPath('data.groups.0.items.0.stages.0.value', null)
            ->assertJsonPath('data.groups.0.items.0.stages.1.previous', null);
        $this->postJson(route('api.v1.periods.submissions.store', [$ids['project'], $empty]), ['item' => $ids['item'], 'stage' => $ids['prep'], 'value' => 60])
            ->assertCreated()
            ->assertJsonPath('data.item.previous_progress', 10)
            ->assertJsonPath('data.item.stages.0.previous', $expected);
    }

    public function test_period_detail_lists_sub_stages_as_leaves_with_their_parent_and_effective_weight(): void
    {
        $user = User::factory()->create();
        $ids = $this->vessel($user);
        $structure = json_decode(DB::table('baselines')->where('project_id', $ids['project'])->value('structure'), true);
        $structure[0]['stages'][0]['children'] = [
            ['id' => (string) Str::uuid(), 'name' => 'Marking', 'weight' => 25],
            ['id' => (string) Str::uuid(), 'name' => 'Cutting', 'weight' => 75],
        ];
        DB::table('baselines')->where('project_id', $ids['project'])->update(['structure' => json_encode($structure)]);
        Sanctum::actingAs($user);

        $this->getJson(route('api.v1.periods.show', [$ids['project'], $ids['period']]))
            ->assertOk()
            ->assertJsonPath('data.expected_stages', 3)
            ->assertJsonCount(3, 'data.groups.0.items.0.stages')
            ->assertJsonPath('data.groups.0.items.0.stages.0.name', 'Marking')
            ->assertJsonPath('data.groups.0.items.0.stages.0.weight', 15)
            ->assertJsonPath('data.groups.0.items.0.stages.0.parent_name', 'Persiapan')
            ->assertJsonPath('data.groups.0.items.0.stages.0.local_weight', 25)
            ->assertJsonPath('data.groups.0.items.0.stages.1.weight', 45)
            ->assertJsonPath('data.groups.0.items.0.stages.2.name', 'Pengecatan')
            ->assertJsonPath('data.groups.0.items.0.stages.2.parent_id', null)
            ->assertJsonPath('data.groups.0.items.0.stages.2.local_weight', null);
        $this->postJson(route('api.v1.periods.submissions.store', [$ids['project'], $ids['period']]), ['item' => $ids['item'], 'stage' => $ids['prep'], 'value' => 60])
            ->assertNotFound();
    }

    public function test_returns_404_for_a_stage_outside_the_period_baseline(): void
    {
        $user = User::factory()->create();
        $ids = $this->vessel($user);
        Sanctum::actingAs($user);

        $this->postJson(route('api.v1.periods.submissions.store', [$ids['project'], $ids['period']]), ['item' => $ids['item'], 'stage' => (string) Str::uuid(), 'value' => 10])
            ->assertNotFound();

        $this->assertDatabaseCount('measurements', 0);
    }

    public function test_returns_422_for_a_value_above_100(): void
    {
        $user = User::factory()->create();
        $ids = $this->vessel($user);
        Sanctum::actingAs($user);

        $this->postJson(route('api.v1.periods.submissions.store', [$ids['project'], $ids['period']]), ['item' => $ids['item'], 'stage' => $ids['prep'], 'value' => 101])
            ->assertJsonValidationErrors('value');

        $this->assertDatabaseCount('measurements', 0);
    }

    public function test_a_closed_period_returns_422_for_further_changes(): void
    {
        $user = User::factory()->create();
        $ids = $this->vessel($user);
        Sanctum::actingAs($user);
        $target = ['project' => $ids['project'], 'period' => $ids['period']];

        $this->postJson(route('api.v1.periods.close', $target))->assertOk()->assertJsonPath('data.closed', true);

        $this->postJson(route('api.v1.periods.submissions.store', $target), ['item' => $ids['item'], 'stage' => $ids['prep'], 'value' => 50])
            ->assertJsonValidationErrors(['period' => 'Periode telah ditutup.']);
        $this->postJson(route('api.v1.periods.close', $target))->assertJsonValidationErrors('period');
        $this->assertDatabaseCount('measurements', 0);
    }

    public function test_summary_reports_the_latest_measured_period(): void
    {
        $user = User::factory()->create();
        $ids = $this->vessel($user);
        $baseline = DB::table('report_periods')->where('id', $ids['period'])->value('baseline_id');
        DB::table('report_periods')->insert(['baseline_id' => $baseline, 'start' => '2026-01-08', 'end' => '2026-01-14', 'target' => 12]);
        DB::table('measurements')->insert(['period_id' => $ids['period'], 'item' => $ids['item'], 'stage' => $ids['prep'], 'value' => 50]);
        Sanctum::actingAs($user);

        $this->getJson(route('api.v1.summary', $ids['project']))
            ->assertOk()
            ->assertJsonPath('data.current.id', $ids['period'])
            ->assertJsonPath('data.current.actual', 3)
            ->assertJsonPath('data.current.target', 5)
            ->assertJsonPath('data.current.deviation', -2)
            ->assertJsonPath('data.current.partial', true)
            ->assertJsonCount(2, 'data.history')
            ->assertJsonPath('data.history.1.actual', null);
    }
}
