<?php

namespace Tests;

use App\Models\User;
use App\Support\RealizationSubmission;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use Laravel\Fortify\Features;

abstract class TestCase extends BaseTestCase
{
    /** Approve every waiting realization the way a second project member would. */
    protected function approvePendingSubmissions(): void
    {
        $reviewer = User::factory()->create();
        $pending = DB::table('measurement_submissions as s')
            ->join('report_periods as p', 'p.id', '=', 's.period_id')
            ->join('baselines as b', 'b.id', '=', 'p.baseline_id')
            ->where('s.status', RealizationSubmission::PENDING)
            ->orderBy('s.id')->get(['s.id', 'b.project_id']);
        foreach ($pending as $row) {
            DB::table('project_members')->insertOrIgnore(['project_id' => $row->project_id, 'user_id' => $reviewer->id]);
            RealizationSubmission::approve($reviewer, $row->project_id, $row->id);
        }
    }

    protected function skipUnlessFortifyHas(string $feature, ?string $message = null): void
    {
        if (! Features::enabled($feature)) {
            $this->markTestSkipped($message ?? "Fortify feature [{$feature}] is not enabled.");
        }
    }
}
