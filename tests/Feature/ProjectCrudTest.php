<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ProjectCrudTest extends TestCase
{
    use RefreshDatabase;

    public function test_list_shows_only_the_projects_of_the_signed_in_user(): void
    {
        $user = User::factory()->create();
        $this->createProject($user, 'MINE');
        $this->createProject(User::factory()->create(), 'THEIRS');

        $this->actingAs($user)->get(route('projects.index'))->assertInertia(fn (Assert $page) => $page
            ->component('projects/index')
            ->has('rows', 1)
            ->where('rows.0.code', 'MINE'));
    }

    public function test_deleting_a_project_removes_its_records_and_side_view_files(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $project = $this->createProject($user, 'MINE');
        $baseline = DB::table('baselines')->insertGetId(['project_id' => $project, 'revision' => 1, 'structure' => '[]']);
        DB::table('report_periods')->insert(['baseline_id' => $baseline, 'start' => '2026-01-01', 'end' => '2026-01-31']);
        Storage::disk('local')->put("side-views/$project/ship.png", 'image');

        $this->actingAs($user)->delete(route('projects.destroy', $project))->assertRedirect(route('projects.index'));

        $this->assertDatabaseEmpty('projects');
        $this->assertDatabaseEmpty('baselines');
        $this->assertDatabaseEmpty('report_periods');
        Storage::disk('local')->assertMissing("side-views/$project/ship.png");
    }

    public function test_another_users_project_cannot_be_deleted(): void
    {
        $project = $this->createProject(User::factory()->create(), 'THEIRS');

        $this->actingAs(User::factory()->create())->delete(route('projects.destroy', $project))->assertNotFound();

        $this->assertDatabaseHas('projects', ['id' => $project]);
    }

    private function createProject(User $owner, string $code): int
    {
        return DB::table('projects')->insertGetId([
            'user_id' => $owner->id, 'code' => $code, 'name' => "Kapal $code", 'yard' => 'Galangan',
            'start' => '2026-01-01', 'end' => '2026-12-31', 'draft' => '[]',
        ]);
    }
}
