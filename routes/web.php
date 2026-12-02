<?php

use App\Http\Controllers\MonitoringController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\UserController;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', fn (Request $request): RedirectResponse => redirect()->route(
    $request->user() ? 'dashboard' : 'login',
))->name('home');
Route::middleware(['auth', 'verified'])->controller(MonitoringController::class)->group(function () {
    Route::get('dashboard', 'index')->name('dashboard');
    Route::get('monitoring/{section}', 'index')->whereIn('section', ['ringkasan', 'wbs', 'builder', 'rencana', 'input', 'approval', 'baru'])->name('workspace');
    Route::get('projects/{project}/side-view', 'showSideView')->whereNumber('project')->name('projects.sideView.show');
    Route::patch('projects/{project}/periods/{period}', 'update')->name('projects.update');
    Route::get('submission-attachments/{attachment}', 'showAttachment')->whereNumber('attachment')->name('submissions.attachments.show');

    Route::middleware('can:realisasi.approve')->group(function () {
        Route::post('projects/{project}/submissions/{submission}/approve', 'approveSubmission')->whereNumber(['project', 'submission'])->name('projects.submissions.approve');
        Route::post('projects/{project}/submissions/{submission}/reject', 'rejectSubmission')->whereNumber(['project', 'submission'])->name('projects.submissions.reject');
    });

    Route::middleware('can:proyek.manage')->group(function () {
        Route::post('projects', 'store')->name('projects.store');
        Route::get('projects/{project}/edit', 'edit')->whereNumber('project')->name('projects.edit');
        Route::patch('projects/{project}', 'updateIdentity')->whereNumber('project')->name('projects.updateIdentity');
        Route::post('projects/{project}/members', 'storeMember')->whereNumber('project')->name('projects.members.store');
        Route::delete('projects/{project}/members/{user}', 'destroyMember')->whereNumber(['project', 'user'])->name('projects.members.destroy');
    });

    Route::middleware('can:form-builder.manage')->group(function () {
        Route::get('monitoring/templates/form-builder', 'downloadFormBuilderTemplate')->name('projects.formBuilderTemplate');
        Route::get('monitoring/templates/form-builder/example', 'downloadFormBuilderExample')->name('projects.formBuilderExample');
        Route::put('projects/{project}/form-builder', 'updateFormBuilder')->whereNumber('project')->name('projects.formBuilder.update');
        Route::post('projects/{project}/form-builder/import/preview', 'previewFormBuilderImport')->whereNumber('project')->name('projects.formBuilderImport.preview');
        Route::post('projects/{project}/form-builder/import', 'applyFormBuilderImport')->whereNumber('project')->name('projects.formBuilderImport.apply');
        Route::post('projects/{project}/side-view', 'uploadSideView')->whereNumber('project')->name('projects.sideView.store');
        Route::delete('projects/{project}/side-view', 'destroySideView')->whereNumber('project')->name('projects.sideView.destroy');
    });

    Route::middleware('can:rencana.manage')->group(function () {
        Route::post('projects/{project}/periods', 'period')->name('projects.period');
        Route::post('projects/{project}/periods/plan/preview', 'previewPeriodPlan')->whereNumber('project')->name('projects.periodPlan.preview');
        Route::post('projects/{project}/periods/plan', 'generatePeriodPlan')->whereNumber('project')->name('projects.periodPlan.store');
        Route::delete('projects/{project}/periods/{period}', 'destroyPeriod')->whereNumber(['project', 'period'])->name('projects.periods.destroy');
    });
});
Route::middleware(['auth', 'verified', 'can:proyek.manage'])->controller(ProjectController::class)->group(function () {
    Route::get('projects', 'index')->name('projects.index');
    Route::delete('projects/{project}', 'destroy')->whereNumber('project')->name('projects.destroy');
});
Route::middleware(['auth', 'verified'])->prefix('master')->group(function () {
    Route::resource('users', UserController::class)->except('show')->middleware('can:pengguna.manage');
    Route::resource('roles', RoleController::class)->except('show')->middleware('can:peran.manage');
});
require __DIR__.'/settings.php';
