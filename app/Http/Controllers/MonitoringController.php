<?php

namespace App\Http\Controllers;

use App\Support\AccessControl;
use App\Support\EngineeringEstimate;
use App\Support\FormBuilderImport;
use App\Support\ProgressReport;
use App\Support\WorkBreakdown;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use stdClass;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MonitoringController extends Controller
{
    private const string PERIOD_LABEL_RULE = 'nullable|string|max:40';

    private function owned(Request $request): Builder
    {
        return DB::table('projects')->where('user_id', $request->user()->id);
    }

    private function periods(int $project): Builder
    {
        return DB::table('report_periods as p')->join('baselines as b', 'b.id', '=', 'p.baseline_id')
            ->where('b.project_id', $project)->select('p.*', 'b.revision', 'b.structure');
    }

    public function index(Request $request): Response|RedirectResponse
    {
        $section = $request->route('section') ?? 'ringkasan';
        if (! $request->user()->can(AccessControl::SECTIONS[$section])) {
            abort_if($request->route('section') !== null, 403);

            return $this->redirectToFirstAllowedPage($request);
        }
        $projects = $this->owned($request)->orderBy('name')->get(['id', 'name']);
        $project = $request->filled('project') ? $this->owned($request)->where('id', $request->integer('project'))->firstOrFail() : $this->owned($request)->first();
        $sideView = null;
        if ($project) {
            $project->is_demo = (bool) $project->is_demo;
            if ($project->side_view_path !== null) {
                $sideView = [
                    'url' => route('projects.sideView.show', ['project' => $project->id, 'v' => basename($project->side_view_path)]),
                    'width' => $project->side_view_width,
                    'height' => $project->side_view_height,
                ];
            }
            unset($project->side_view_path, $project->side_view_width, $project->side_view_height);
        }
        $draft = $project ? json_decode($project->draft, true) : [];
        $periods = $this->periods($project->id ?? 0)->orderBy('p.end')->get();
        $defaultPeriod = $project?->is_demo && $section === 'ringkasan'
            ? ($periods->whereNotNull('closed_at')->last() ?? $periods->last())
            : $periods->last();
        $period = $request->filled('period') ? $periods->firstWhere('id', $request->integer('period')) : $defaultPeriod;
        abort_if($request->filled('period') && ! $period, 404);
        $baseline = DB::table('baselines')->where('project_id', $project->id ?? 0)->orderByDesc('revision')->first();
        $records = DB::table('measurements')->whereIn('period_id', $periods->pluck('id'))->get()->groupBy('period_id');
        $report = ProgressReport::calculate(json_decode($baseline->structure ?? '[]', true), collect());
        $history = [];
        $blockStatus = [];
        $reachedPeriod = false;
        foreach ($periods as $row) {
            $entry = ProgressReport::calculate(json_decode($row->structure, true), $records->get($row->id, collect()));
            if ($entry['actual'] === null && $row->reported_actual !== null) {
                $entry['actual'] = (float) $row->reported_actual;
            }
            $row->actual = $entry['actual'];
            $row->measurement_count = $records->get($row->id, collect())->count();
            $row->axis_label = filled($row->label) ? $row->label : $row->end;
            $row->is_simulated = (bool) $row->is_simulated;
            $row->partial = $row->reported_actual === null && $entry['measured'] < $entry['expected'];
            $row->deviation = $row->target !== null && $row->actual !== null ? $row->actual - $row->target : null;
            unset($row->structure);
            $history[] = $row;
            if (! $reachedPeriod) {
                $blockStatus = array_replace($blockStatus, $this->measuredBlocks($entry['groups'], $row->axis_label));
            }
            if ($row->id === $period?->id) {
                $report = $entry;
                $reachedPeriod = true;
            }
        }

        $estimate = null;
        $estimateWeights = null;
        $bac = null;
        $hasEstimate = false;
        $canImportFormBuilder = false;
        if ($project && $section === 'builder') {
            $estimateDraft = EngineeringEstimate::find($project->id, 0);
            $lines = $estimateDraft ? EngineeringEstimate::lines($estimateDraft->id) : [];
            $hasEstimate = $lines !== [];
            $canImportFormBuilder = FormBuilderImport::draftIsEmpty($draft, $estimateDraft, $hasEstimate);
            if ($estimateDraft) {
                $settings = EngineeringEstimate::settings($estimateDraft);
                $estimate = Arr::except($settings, ['source_reference', 'exchange_rate_source']) + EngineeringEstimate::preview(
                    $lines,
                    $settings['exchange_rate_idr_per_usd'],
                );
                if ($hasEstimate) {
                    try {
                        $estimateWeights = EngineeringEstimate::costWeights($draft, $lines, $settings['exchange_rate_idr_per_usd'])['weights'];
                    } catch (ValidationException) {
                        $estimateWeights = null;
                    }
                }
            }
        }
        if ($project && $section === 'ringkasan' && ($reportRevision = $period->revision ?? $baseline->revision ?? null)) {
            $published = EngineeringEstimate::find($project->id, $reportRevision);
            if ($published?->bac_idr !== null) {
                $bac = EngineeringEstimate::formatAmount($published->bac_idr);
            }
        }

        $blocks = $this->constructionBlocks($draft);
        $blockAreas = (object) DB::table('block_areas')->where('project_id', $project->id ?? 0)->pluck('points', 'item')
            ->map(fn (string $points): array => json_decode($points, true, flags: JSON_THROW_ON_ERROR))->all();
        $blockStatus = (object) $blockStatus;

        return Inertia::render('dashboard', compact('projects', 'project', 'draft', 'period', 'history', 'section', 'report', 'estimate', 'estimateWeights', 'bac', 'hasEstimate', 'canImportFormBuilder', 'sideView', 'blocks', 'blockAreas', 'blockStatus') + ['revision' => $baseline->revision ?? 0]);
    }

    public function showSideView(Request $request, int $project): StreamedResponse
    {
        $path = $this->owned($request)->where('id', $project)->firstOrFail()->side_view_path;
        abort_if($path === null || ! Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path);
    }

    public function uploadSideView(Request $request, int $project): RedirectResponse
    {
        $ownedProject = $this->owned($request)->where('id', $project);
        $previous = $ownedProject->firstOrFail()->side_view_path;
        $file = $request->validate(['image' => 'required|file|image|mimes:png,jpg,jpeg,webp|max:10240'], [
            'image.required' => 'Pilih gambar side view kapal.',
            'image.image' => 'Unggah gambar PNG, JPG, atau WEBP.',
            'image.mimes' => 'Unggah gambar PNG, JPG, atau WEBP.',
            'image.max' => 'Ukuran gambar maksimal 10 MB.',
        ])['image'];
        $size = getimagesize($file->getRealPath());
        if ($size === false) {
            throw ValidationException::withMessages(['image' => 'Unggah gambar PNG, JPG, atau WEBP.']);
        }

        $path = $file->store("side-views/$project", 'local');
        $ownedProject->update(['side_view_path' => $path, 'side_view_width' => $size[0], 'side_view_height' => $size[1]]);
        if ($previous !== null) {
            Storage::disk('local')->delete($previous);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Gambar side view disimpan.']);

        return back();
    }

    public function destroySideView(Request $request, int $project): RedirectResponse
    {
        $path = DB::transaction(function () use ($request, $project): ?string {
            $ownedProject = $this->owned($request)->where('id', $project);
            $path = $ownedProject->lockForUpdate()->firstOrFail()->side_view_path;
            $ownedProject->update(['side_view_path' => null, 'side_view_width' => null, 'side_view_height' => null]);
            DB::table('block_areas')->where('project_id', $project)->delete();

            return $path;
        });
        if ($path !== null) {
            Storage::disk('local')->delete($path);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Gambar side view dan area blok dihapus.']);

        return back();
    }

    /**
     * @param  list<array<string, mixed>>  $groups
     * @return list<array{id: string, name: string, group: string}>
     */
    private function constructionBlocks(array $groups): array
    {
        $blocks = [];
        foreach ($groups as $group) {
            if (! WorkBreakdown::isConstruction($group)) {
                continue;
            }
            foreach ($group['items'] as $item) {
                $blocks[] = ['id' => $item['id'], 'name' => $item['name'] ?? '', 'group' => $group['name'] ?? ''];
            }
        }

        return $blocks;
    }

    /**
     * @param  list<array<string, mixed>>  $groups
     * @return array<string, array{progress: float, period_label: string}>
     */
    private function measuredBlocks(array $groups, string $periodLabel): array
    {
        $measured = [];
        foreach ($groups as $group) {
            if (! WorkBreakdown::isConstruction($group)) {
                continue;
            }
            foreach ($group['items'] as $item) {
                if ($item['progress'] !== null) {
                    $measured[$item['id']] = ['progress' => round($item['progress'], 4), 'period_label' => $periodLabel];
                }
            }
        }

        return $measured;
    }

    public function downloadFormBuilderTemplate(): BinaryFileResponse
    {
        return response()->download(resource_path('form-builder-template.xlsx'), 'Template-Form-Builder.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function downloadFormBuilderExample(): BinaryFileResponse
    {
        return response()->download(resource_path('form-builder-example.xlsx'), 'Contoh-Form-Builder-ASD-Harbour-Tug.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function previewFormBuilderImport(Request $request, int $project, FormBuilderImport $import): JsonResponse
    {
        $this->ensureFormBuilderImportAvailable($this->owned($request)->where('id', $project)->firstOrFail());
        $data = $request->validate(['file' => FormBuilderImport::UPLOAD_RULES], FormBuilderImport::UPLOAD_MESSAGES);
        $file = $data['file'];
        ['groups' => $groups, 'settings' => $settings, 'lines' => $lines] = $import->prepare($file);
        $totals = EngineeringEstimate::preview($lines, $settings['exchange_rate_idr_per_usd']);
        $costCounts = array_count_values(array_filter(array_column($lines, 'wbs_group_id')));

        return response()->json([
            'preview_token' => $import->token($file, (int) $request->user()->id, $project),
            'groups' => array_map(fn (array $group): array => [
                'name' => $group['name'],
                'item_count' => count($group['items']),
                'stage_count' => count($group['stages']),
            ] + (WorkBreakdown::isConstruction($group) ? [
                'type' => 'construction',
                'cost_count' => $costCounts[$group['id']] ?? 0,
            ] : []), $groups),
            'item_count' => count($lines),
            'exchange_rate_idr_per_usd' => $settings['exchange_rate_idr_per_usd'],
            'exchange_rate_date' => $settings['exchange_rate_date'],
            'exchange_rate_is_assumption' => $settings['exchange_rate_is_assumption'],
            'local_idr' => $totals['local_idr'],
            'import_usd' => $totals['import_usd'],
            'equivalent_idr' => $totals['equivalent_idr'],
        ]);
    }

    public function applyFormBuilderImport(Request $request, int $project, FormBuilderImport $import): RedirectResponse
    {
        $ownedProject = $this->owned($request)->where('id', $project);
        $this->ensureFormBuilderImportAvailable($ownedProject->firstOrFail());
        $data = $request->validate([
            'file' => FormBuilderImport::UPLOAD_RULES,
            'preview_token' => ['required', 'string', 'max:2048'],
        ], FormBuilderImport::UPLOAD_MESSAGES + [
            'preview_token.required' => 'Tinjau file sebelum menerapkan impor.',
        ]);
        $file = $data['file'];
        $import->validateToken($data['preview_token'], $file, (int) $request->user()->id, $project);
        ['groups' => $groups, 'settings' => $settings, 'lines' => $lines] = $import->prepare($file);

        DB::transaction(function () use ($ownedProject, $project, $groups, $settings, $lines): void {
            $this->ensureFormBuilderImportAvailable($ownedProject->lockForUpdate()->firstOrFail());
            $ownedProject->update(['draft' => json_encode($groups, JSON_THROW_ON_ERROR)]);
            EngineeringEstimate::store($project, 0, $settings, $lines);
        }, attempts: 3);

        $message = array_all($groups, fn (array $group): bool => $group['stages'] !== [])
            ? 'Draft Form Builder dan EE berhasil diimpor beserta tahap pengukurannya.'
            : 'Draft Form Builder dan EE berhasil diimpor. Lengkapi tahap pengukuran sebelum menetapkan baseline.';
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return to_route('workspace', ['section' => 'builder', 'project' => $project]);
    }

    private function ensureFormBuilderImportAvailable(stdClass $project): void
    {
        $estimate = EngineeringEstimate::find($project->id, 0);
        $groups = json_decode($project->draft, true, flags: JSON_THROW_ON_ERROR);
        if (! FormBuilderImport::draftIsEmpty($groups, $estimate, $this->hasEstimateLines($estimate))) {
            throw ValidationException::withMessages(['file' => 'Impor hanya tersedia jika draft Form Builder dan EE proyek masih kosong.']);
        }
    }

    private function hasEstimateLines(?stdClass $estimate): bool
    {
        return $estimate !== null && DB::table('engineering_estimate_lines')->where('engineering_estimate_id', $estimate->id)->exists();
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate($this->identityRules($request) + ['source' => 'nullable|integer']);
        $draft = empty($data['source']) ? '[]' : $this->owned($request)->where('id', $data['source'])->firstOrFail()->draft;
        unset($data['source']);
        $id = DB::table('projects')->insertGetId($data + ['user_id' => $request->user()->id, 'draft' => $draft]);

        return $request->user()->can('form-builder.manage')
            ? to_route('workspace', ['section' => 'builder', 'project' => $id])
            : to_route('projects.index');
    }

    public function edit(Request $request, int $project): Response
    {
        return Inertia::render('projects/edit', [
            'project' => $this->owned($request)->where('id', $project)->firstOrFail(['id', 'code', 'name', 'yard', 'start', 'end']),
            'projects' => $this->owned($request)->orderBy('name')->get(['id', 'name']),
            'section' => 'ringkasan',
        ]);
    }

    public function updateIdentity(Request $request, int $project): RedirectResponse
    {
        $ownedProject = $this->owned($request)->where('id', $project);
        $ownedProject->firstOrFail(['id']);

        $duplicateCode = 'Kode pembangunan sudah digunakan pada proyek lain.';
        $data = $request->validate($this->identityRules($request, $project), [
            'code.unique' => $duplicateCode,
        ]);

        try {
            $ownedProject->update($data);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['code' => $duplicateCode]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Perubahan proyek disimpan.']);

        return $request->user()->can('ringkasan.view')
            ? to_route('workspace', ['section' => 'ringkasan', 'project' => $project])
            : to_route('projects.index');
    }

    /** @return array<string, list<string|Unique>> */
    private function identityRules(Request $request, ?int $project = null): array
    {
        $uniqueCode = Rule::unique('projects')->where('user_id', $request->user()->id);
        if ($project !== null) {
            $uniqueCode->ignore($project);
        }

        return [
            'code' => ['required', 'string', 'max:100', $uniqueCode],
            'name' => ['required', 'string', 'max:255'],
            'yard' => ['required', 'string', 'max:255'],
            'start' => ['required', 'date_format:Y-m-d'],
            'end' => ['required', 'date_format:Y-m-d', 'after_or_equal:start'],
        ];
    }

    /** Save the WBS, Engineering Estimate, and block areas together, optionally publishing a baseline. */
    public function updateFormBuilder(Request $request, int $project): RedirectResponse
    {
        $this->owned($request)->where('id', $project)->firstOrFail();
        $publish = $request->boolean('publish');
        $savesEstimate = $request->has('estimate');
        $savesAreas = $request->has('areas');
        $data = $request->validate(
            $this->structureRules($publish)
                + ($savesEstimate ? $this->estimateRules() : [])
                + ($savesAreas ? $this->areaRules() : []),
            [
                'regex' => 'Masukkan angka nonnegatif dengan maksimal enam angka desimal dan tanpa pemisah ribuan.',
                'groups.*.items.*.weight_tons.regex' => 'Isi berat dalam ton dengan maksimal enam angka desimal dan tanpa pemisah ribuan.',
                'estimate.lines.*.description.required' => 'Isi uraian biaya.',
                'areas.*.min' => 'Tandai minimal tiga titik untuk membentuk area.',
            ],
        );
        $groups = $this->normalizeGroups($data['groups']);

        $revision = DB::transaction(function () use ($request, $project, $data, $groups, $publish, $savesEstimate, $savesAreas): ?int {
            $owned = $this->owned($request)->lockForUpdate()->where('id', $project)->firstOrFail();
            if ($savesEstimate) {
                $this->storeEstimateDraft($project, $groups, $data['estimate']);
            }
            if ($savesAreas) {
                $this->replaceBlockAreas($owned, $groups, $data['areas'] ?? []);
            }

            return $this->storeStructure($project, $groups, $publish);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => $revision === null
            ? 'Draft Form Builder disimpan.'
            : "Form Builder dipublish (revisi $revision)."]);

        return back();
    }

    /** @return array<string, string|list<string>> */
    private function structureRules(bool $publish): array
    {
        $list = $publish ? 'required|array|list|min:1' : 'present|array|list';
        $name = ($publish ? 'required' : 'nullable').'|string|max:255';
        $weight = ($publish ? 'required' : 'nullable').'|numeric|between:0,100|decimal:0,6';
        $optionalWeight = 'nullable|numeric|between:0,100|decimal:0,6';
        $rules = [
            'groups' => $list,
            'groups.*' => 'array:id,name,items,stages,type,ship_weight_tons,manual_project_weight,project_weight',
            'groups.*.id' => 'required|uuid|distinct:ignore_case',
            'groups.*.name' => $name,
            'groups.*.type' => 'nullable|in:standard,construction',
            'groups.*.ship_weight_tons' => 'exclude',
            'groups.*.manual_project_weight' => $optionalWeight,
            'groups.*.project_weight' => 'exclude',
            'groups.*.items.*.weight_tons' => ['nullable', 'regex:/\A\d{1,10}(?:\.\d{1,6})?\z/'],
            'groups.*.items.*.group_weight' => 'exclude',
        ];
        foreach (['items', 'stages'] as $key) {
            $path = "groups.*.$key";
            $rules += [
                $path => $list,
                "$path.*" => $key === 'items' ? 'array:id,name,weight,weight_tons,group_weight' : 'array:id,name,weight',
                "$path.*.id" => 'required|uuid|distinct:ignore_case',
                "$path.*.name" => $name,
                "$path.*.weight" => $key === 'items' ? $optionalWeight : $weight,
            ];
        }

        return $rules;
    }

    /** @return array<string, string|list<string>> */
    private function estimateRules(): array
    {
        $quantity = ['nullable', 'regex:/\A\d{1,10}(?:\.\d{1,6})?\z/'];
        $price = ['nullable', 'regex:/\A\d{1,14}(?:\.\d{1,6})?\z/'];

        return [
            'estimate' => 'array',
            'estimate.exchange_rate_idr_per_usd' => $quantity,
            'estimate.exchange_rate_date' => 'nullable|date_format:Y-m-d',
            'estimate.exchange_rate_source' => 'nullable|string|max:255',
            'estimate.exchange_rate_is_assumption' => 'required|boolean',
            'estimate.source_reference' => 'nullable|string|max:255',
            'estimate.lines' => 'present|array|list',
            'estimate.lines.*' => 'array:id,description,quantity,unit,local_price_idr,local_price_is_lump_sum,usd_unit_price,wbs_item_id,wbs_group_id,source_reference',
            'estimate.lines.*.id' => 'nullable|integer|distinct',
            'estimate.lines.*.description' => 'required|string|max:255',
            'estimate.lines.*.quantity' => $quantity,
            'estimate.lines.*.unit' => 'nullable|string|max:50',
            'estimate.lines.*.local_price_idr' => $price,
            'estimate.lines.*.local_price_is_lump_sum' => 'required|boolean',
            'estimate.lines.*.usd_unit_price' => $price,
            'estimate.lines.*.wbs_item_id' => 'nullable|uuid',
            'estimate.lines.*.wbs_group_id' => 'nullable|uuid',
            'estimate.lines.*.source_reference' => 'nullable|string|max:255',
        ];
    }

    /** @return array<string, string> */
    private function areaRules(): array
    {
        return [
            'areas' => 'present|array',
            'areas.*' => 'required|array|list|min:3|max:200',
            'areas.*.*' => 'required|array|list|size:2',
            'areas.*.*.*' => 'required|numeric|between:0,1',
        ];
    }

    /**
     * Construction groups weigh blocks by tonnage; standard groups weigh items directly.
     *
     * @param  list<array<string, mixed>>  $groups
     * @return list<array<string, mixed>>
     */
    private function normalizeGroups(array $groups): array
    {
        foreach ($groups as &$group) {
            $construction = WorkBreakdown::isConstruction($group);
            if (! $construction) {
                unset($group['manual_project_weight']);
            }
            foreach ($group['items'] as &$item) {
                if ($construction) {
                    unset($item['weight']);
                } else {
                    unset($item['weight_tons']);
                }
            }
            unset($item);
        }
        unset($group);

        return $groups;
    }

    /**
     * Mapping targets come from the groups being saved. A stored line may keep the target it already had,
     * so removing a WBS row never blocks a draft; publishing still rejects it.
     * The caller holds the project lock inside a transaction.
     *
     * @param  list<array<string, mixed>>  $groups
     * @param  array<string, mixed>  $data
     */
    private function storeEstimateDraft(int $project, array $groups, array $data): void
    {
        $targets = EngineeringEstimate::mappingTargets($groups);
        $draft = EngineeringEstimate::find($project, 0);
        $original = $draft ? array_column(EngineeringEstimate::lines($draft->id), null, 'id') : [];
        $lines = [];
        foreach ($data['lines'] as $index => $line) {
            $id = $line['id'] ?? null;
            if ($id !== null && ! isset($original[$id])) {
                throw ValidationException::withMessages(['estimate.lines' => 'Draft EE telah berubah. Muat ulang sebelum menyimpan perubahan Anda.']);
            }
            $item = isset($line['wbs_item_id']) ? strtolower($line['wbs_item_id']) : null;
            $group = isset($line['wbs_group_id']) ? strtolower($line['wbs_group_id']) : null;
            $unchanged = $id !== null
                && $item === ($original[$id]['wbs_item_id'] ?? null)
                && $group === ($original[$id]['wbs_group_id'] ?? null);
            if (! $unchanged && $group !== null && ($item !== null || ! isset($targets['group:'.$group]))) {
                throw ValidationException::withMessages(["estimate.lines.$index.wbs_group_id" => 'Pilih satu kelompok Konstruksi dari draft WBS proyek ini.']);
            }
            if (! $unchanged && $item !== null && ! isset($targets['item:'.$item])) {
                throw ValidationException::withMessages(["estimate.lines.$index.wbs_item_id" => 'Pilih item dari draft WBS proyek ini.']);
            }
            $lines[] = [
                ...Arr::except($line, ['id', 'wbs_item_id', 'wbs_group_id']),
                'wbs_item_id' => $item,
                'wbs_group_id' => $group,
                'source_work_group' => $original[$id]['source_work_group'] ?? null,
            ] + ['source_reference' => $original[$id]['source_reference'] ?? null]
                + array_fill_keys(['quantity', 'unit', 'local_price_idr', 'usd_unit_price'], null);
        }
        $settings = Arr::except($data, ['lines']) + array_fill_keys([
            'exchange_rate_idr_per_usd', 'exchange_rate_date',
        ], null);
        EngineeringEstimate::store($project, 0, $settings, $lines);
    }

    /**
     * The caller holds the project lock inside a transaction.
     *
     * @param  list<array<string, mixed>>  $groups
     * @param  array<string, list<list<int|float|string>>>  $areas
     */
    private function replaceBlockAreas(stdClass $project, array $groups, array $areas): void
    {
        if ($areas !== [] && $project->side_view_path === null) {
            throw ValidationException::withMessages(['areas' => 'Unggah gambar side view terlebih dahulu.']);
        }
        $blocks = array_column($this->constructionBlocks($groups), 'id');
        $rows = [];
        foreach ($areas as $item => $points) {
            if (! in_array($item, $blocks, true)) {
                throw ValidationException::withMessages(['areas' => 'Area hanya dapat dipetakan pada blok kelompok Konstruksi.']);
            }
            $rows[] = ['project_id' => $project->id, 'item' => $item, 'points' => json_encode($points, JSON_THROW_ON_ERROR)];
        }
        DB::table('block_areas')->where('project_id', $project->id)->delete();
        DB::table('block_areas')->insert($rows);
    }

    /**
     * The caller holds the project lock inside a transaction.
     *
     * @param  list<array<string, mixed>>  $groups
     * @return int|null The published baseline revision, or null when only the draft was saved.
     */
    private function storeStructure(int $project, array $groups, bool $publish): ?int
    {
        $estimate = $publish ? EngineeringEstimate::find($project, 0) : null;
        $lines = $estimate ? EngineeringEstimate::lines($estimate->id) : [];
        $bac = null;
        if ($publish) {
            WorkBreakdown::validateBaseline($groups, $lines === []);
            if ($estimate && $lines !== []) {
                $result = EngineeringEstimate::baseline($groups, $lines, EngineeringEstimate::settings($estimate)['exchange_rate_idr_per_usd']);
                $groups = $result['groups'];
                $bac = $result['bac'];
            } else {
                $groups = WorkBreakdown::weightConstructionBlocks($groups, useManualWeights: true);
            }
        }

        $json = json_encode($groups, JSON_THROW_ON_ERROR);
        DB::table('projects')->where('id', $project)->update(['draft' => $json]);
        if (! $publish) {
            return null;
        }

        $query = DB::table('baselines')->where('project_id', $project);
        $revision = 1 + $query->max('revision');
        $query->insert(['project_id' => $project, 'revision' => $revision, 'structure' => $json]);
        if ($estimate && $bac !== null) {
            EngineeringEstimate::store($project, $revision, EngineeringEstimate::settings($estimate), $lines, $bac);
        }

        return $revision;
    }

    public function period(Request $request, int $project): RedirectResponse
    {
        $data = $request->validate([
            'start' => 'required|date_format:Y-m-d',
            'end' => 'required|date_format:Y-m-d|after_or_equal:start',
            'label' => self::PERIOD_LABEL_RULE,
            'target' => 'nullable|numeric|between:0,100|decimal:0,4',
        ]);
        $id = DB::transaction(function () use ($request, $project, $data) {
            $this->owned($request)->lockForUpdate()->where('id', $project)->firstOrFail();
            $baseline = DB::table('baselines')->where('project_id', $project)->orderByDesc('revision')->value('id');
            if (! $baseline) {
                throw ValidationException::withMessages(['start' => 'Publish Form Builder terlebih dahulu.']);
            }
            $this->ensurePeriodRangeAvailable($project, $data['start'], $data['end']);

            return DB::table('report_periods')->insertGetId($data + ['baseline_id' => $baseline]);
        });

        return to_route('workspace', ['section' => 'rencana', 'project' => $project, 'period' => $id]);
    }

    public function update(Request $request, int $project, int $period): RedirectResponse
    {
        // One endpoint serves both the planning and the realization pages.
        abort_unless(Gate::any(match (true) {
            $request->boolean('reopen'), $request->boolean('close') => ['rencana.manage', 'realisasi.manage'],
            $request->hasAny(['start', 'end', 'label', 'target']) => ['rencana.manage'],
            default => ['realisasi.manage'],
        }), 403);

        DB::transaction(function () use ($request, $project, $period) {
            $this->owned($request)->lockForUpdate()->where('id', $project)->firstOrFail();
            $report = $this->periods($project)->where('p.id', $period)->firstOrFail();
            if ($request->boolean('reopen')) {
                DB::table('report_periods')->where('id', $period)->update(['closed_at' => null]);

                return;
            }
            if ($report->closed_at) {
                throw ValidationException::withMessages(['period' => 'Periode telah ditutup.']);
            }
            if ($request->boolean('close')) {
                DB::table('report_periods')->where('id', $period)->update(['closed_at' => now()]);

                return;
            }
            if ($request->hasAny(['start', 'end', 'label', 'target'])) {
                $request->mergeIfMissing(['start' => $report->start, 'end' => $report->end]);
                $data = $request->validate([
                    'start' => 'required|date_format:Y-m-d',
                    'end' => 'required|date_format:Y-m-d|after_or_equal:start',
                    'label' => self::PERIOD_LABEL_RULE,
                    'target' => 'nullable|numeric|between:0,100|decimal:0,4',
                ]);
                $this->ensurePeriodRangeAvailable($project, $data['start'], $data['end'], $period);
                DB::table('report_periods')->where('id', $period)->update($data);

                return;
            }
            $data = $request->validate(['item' => 'required|uuid', 'values' => 'present|array', 'values.*' => 'nullable|numeric|between:0,100|decimal:0,4']);
            $groups = json_decode($report->structure, true, flags: JSON_THROW_ON_ERROR);
            $group = array_find($groups, fn (array $group): bool => in_array($data['item'], array_column($group['items'], 'id'), true));
            abort_if(! $group || array_diff(array_keys($data['values']), array_column($group['stages'], 'id')), 404);
            foreach ($data['values'] as $stage => $value) {
                $key = ['period_id' => $period, 'item' => $data['item'], 'stage' => $stage];
                if ($value === null) {
                    DB::table('measurements')->where($key)->delete();
                } else {
                    DB::table('measurements')->updateOrInsert($key, ['value' => $value]);
                }
            }
        });

        return back();
    }

    public function destroyPeriod(Request $request, int $project, int $period): RedirectResponse
    {
        DB::transaction(function () use ($request, $project, $period): void {
            $this->owned($request)->lockForUpdate()->where('id', $project)->firstOrFail();
            if ($this->periods($project)->where('p.id', $period)->firstOrFail()->closed_at) {
                throw ValidationException::withMessages(['period' => 'Buka kembali periode sebelum menghapus.']);
            }
            DB::table('report_periods')->where('id', $period)->delete();
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Periode laporan dihapus.']);

        return to_route('workspace', ['section' => 'rencana', 'project' => $project]);
    }

    /** Send a user without access to the summary to the first menu they can open. */
    private function redirectToFirstAllowedPage(Request $request): RedirectResponse
    {
        if ($request->user()->can('proyek.manage')) {
            return to_route('projects.index');
        }

        foreach (['builder', 'wbs', 'rencana', 'input'] as $section) {
            if ($request->user()->can(AccessControl::SECTIONS[$section])) {
                return to_route('workspace', ['section' => $section]);
            }
        }

        return to_route('profile.edit');
    }

    private function ensurePeriodRangeAvailable(int $project, string $start, string $end, ?int $ignore = null): void
    {
        $overlapping = $this->periods($project)->where('p.start', '<=', $end)->where('p.end', '>=', $start);
        if ($ignore !== null) {
            $overlapping->where('p.id', '!=', $ignore);
        }
        if ($overlapping->exists()) {
            throw ValidationException::withMessages(['start' => 'Pilih rentang tanggal yang belum digunakan periode lain.']);
        }
    }
}
