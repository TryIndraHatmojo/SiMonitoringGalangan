<?php

namespace App\Http\Controllers;

use App\Support\RealizationSubmission;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class ProjectController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('projects/index', [
            'rows' => $this->owned($request)->orderBy('name')->get(['id', 'code', 'name', 'owner', 'yard', 'start', 'end']),
        ]);
    }

    /** Delete the project; its monitoring records follow through cascading foreign keys. */
    public function destroy(Request $request, int $project): RedirectResponse
    {
        $ownedProject = $this->owned($request)->where('id', $project);
        $ownedProject->firstOrFail(['id']);
        $ownedProject->delete();
        Storage::disk('local')->deleteDirectory("side-views/$project");
        RealizationSubmission::deleteFiles($project);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Proyek dihapus.']);

        return to_route('projects.index');
    }

    private function owned(Request $request): Builder
    {
        return DB::table('projects')->where('user_id', $request->user()->id);
    }
}
