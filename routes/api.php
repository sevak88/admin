<?php

use Illuminate\Support\Facades\Route;
use WebtopUs\Admin\Http\Controllers\AccountController;
use WebtopUs\Admin\Http\Controllers\AccountTwoFactorController;
use WebtopUs\Admin\Http\Controllers\ActionController;
use WebtopUs\Admin\Http\Controllers\AuditController;
use WebtopUs\Admin\Http\Controllers\BackupController;
use WebtopUs\Admin\Http\Controllers\DashboardController;
use WebtopUs\Admin\Http\Controllers\DuplicateController;
use WebtopUs\Admin\Http\Controllers\ExportController;
use WebtopUs\Admin\Http\Controllers\FieldOptionsController;
use WebtopUs\Admin\Http\Controllers\FieldPlacesController;
use WebtopUs\Admin\Http\Controllers\FieldRefreshController;
use WebtopUs\Admin\Http\Controllers\FieldSlugController;
use WebtopUs\Admin\Http\Controllers\FieldUploadController;
use WebtopUs\Admin\Http\Controllers\FileController;
use WebtopUs\Admin\Http\Controllers\FileLibraryController;
use WebtopUs\Admin\Http\Controllers\FilterOptionsController;
use WebtopUs\Admin\Http\Controllers\GlobalSearchController;
use WebtopUs\Admin\Http\Controllers\ImpersonationController;
use WebtopUs\Admin\Http\Controllers\InlineEditController;
use WebtopUs\Admin\Http\Controllers\LogController;
use WebtopUs\Admin\Http\Controllers\MarkdownPreviewController;
use WebtopUs\Admin\Http\Controllers\MediaController;
use WebtopUs\Admin\Http\Controllers\MoveController;
use WebtopUs\Admin\Http\Controllers\RecordController;
use WebtopUs\Admin\Http\Controllers\RelatedRecordController;
use WebtopUs\Admin\Http\Controllers\ReorderController;
use WebtopUs\Admin\Http\Controllers\ResourceController;
use WebtopUs\Admin\Http\Controllers\ScreenViewController;
use WebtopUs\Admin\Http\Controllers\SystemInfoController;
use WebtopUs\Admin\Http\Controllers\TrashController;

Route::controller(AccountController::class)
    ->prefix('account')
    ->name('account.')
    ->group(function (): void {
        Route::get('/', 'show')->name('show');
        Route::put('/', 'update')->middleware('throttle:20,1')->name('update');
        Route::put('password', 'updatePassword')->middleware('throttle:6,1')->name('password');
        Route::post('other-browsers/logout', 'logoutOtherBrowsers')->middleware('throttle:6,1')->name('other-browsers.logout');
        Route::delete('/', 'destroy')->middleware('throttle:6,1')->name('destroy');
    });

Route::controller(AccountTwoFactorController::class)
    ->prefix('account/two-factor')
    ->name('account.two-factor.')
    ->group(function (): void {
        Route::post('/', 'start')->middleware('throttle:6,1')->name('start');
        Route::post('resend', 'resend')->middleware('throttle:6,1')->name('resend');
        Route::post('confirm', 'confirm')->middleware('throttle:12,1')->name('confirm');
        Route::post('recovery-codes', 'recoveryCodes')->middleware('throttle:6,1')->name('recovery-codes');
        Route::delete('/', 'destroy')->middleware('throttle:6,1')->name('destroy');
    });

Route::delete('impersonation', [ImpersonationController::class, 'destroy'])->middleware('throttle:20,1')->name('impersonation.destroy');

Route::get('dashboard', [DashboardController::class, 'show'])->name('dashboard.show');
Route::get('dashboard/widgets/{widget}', [DashboardController::class, 'widget'])->name('dashboard.widgets.show');

Route::controller(LogController::class)
    ->prefix('logs')
    ->name('logs.')
    ->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::get('{logFile}', 'show')->name('show');
        Route::get('{logFile}/download', 'download')->middleware('throttle:30,1')->name('download');
        Route::delete('{logFile}', 'destroy')->middleware('throttle:30,1')->name('destroy');
    });

Route::controller(BackupController::class)
    ->prefix('backups')
    ->name('backups.')
    ->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->middleware('throttle:6,1')->name('store');
        Route::get('{backupDisk}/{backupFile}/download', 'download')->middleware('throttle:30,1')->name('download');
        Route::delete('{backupDisk}/{backupFile}', 'destroy')->middleware('throttle:30,1')->name('destroy');
    });

Route::get('system-info', [SystemInfoController::class, 'show'])->middleware('throttle:60,1')->name('system-info');
Route::get('system-info/updates', [SystemInfoController::class, 'updates'])->middleware('throttle:60,1')->name('system-info.updates');
Route::get('system-info/security', [SystemInfoController::class, 'security'])->middleware('throttle:60,1')->name('system-info.security');

Route::post('markdown', MarkdownPreviewController::class)->middleware('throttle:120,1')->name('markdown.preview');
Route::get('search', GlobalSearchController::class)->middleware('throttle:60,1')->name('search');

Route::get('resources', [ResourceController::class, 'index'])->name('resources.index');
Route::get('resources/{adminResource}', [ResourceController::class, 'show'])->name('resources.show');

Route::get('resources/{adminResource}/views/{screen}', [ScreenViewController::class, 'resource'])
    ->whereIn('screen', ['index', 'create'])
    ->name('resources.view');

Route::get('resources/{adminResource}/fields/{attribute}/options', FieldOptionsController::class)
    ->name('fields.options');

Route::get('resources/{adminResource}/filters/{filter}/options', FilterOptionsController::class)
    ->name('filters.options');

Route::post('resources/{adminResource}/fields/{attribute}/uploads', FieldUploadController::class)
    ->name('fields.upload');

Route::post('resources/{adminResource}/fields/{attribute}/refresh', FieldRefreshController::class)
    ->middleware('throttle:120,1')
    ->name('fields.refresh');

Route::get('resources/{adminResource}/fields/{attribute}/slug', FieldSlugController::class)
    ->middleware('throttle:120,1')
    ->name('fields.slug');

Route::get('resources/{adminResource}/fields/{attribute}/places', [FieldPlacesController::class, 'search'])
    ->middleware('throttle:120,1')
    ->name('fields.places');

Route::get('resources/{adminResource}/fields/{attribute}/places/find', [FieldPlacesController::class, 'find'])
    ->middleware('throttle:120,1')
    ->name('fields.places.find');

Route::post('resources/{adminResource}/actions/{action}', [ActionController::class, 'standalone'])->name('actions.run');
Route::get('resources/{adminResource}/actions/{action}/form', [ActionController::class, 'standaloneForm'])->name('actions.form');
Route::get('resources/{adminResource}/actions/{action}/fields/{attribute}/options', [ActionController::class, 'standaloneOptions'])->name('actions.options');

Route::post('resources/{adminResource}/bulk-actions/{action}', [ActionController::class, 'bulk'])->name('bulk-actions.run');
Route::post('resources/{adminResource}/bulk-actions/{action}/form', [ActionController::class, 'bulkForm'])->name('bulk-actions.form');
Route::get('resources/{adminResource}/bulk-actions/{action}/fields/{attribute}/options', [ActionController::class, 'bulkOptions'])->name('bulk-actions.options');

Route::post('resources/{adminResource}/reorder', ReorderController::class)
    ->middleware('throttle:120,1')
    ->name('reorder');

Route::post('resources/{adminResource}/move', MoveController::class)
    ->middleware('throttle:120,1')
    ->name('move');

Route::delete('resources/{adminResource}/trash', [TrashController::class, 'empty'])
    ->middleware('throttle:6,1')
    ->name('trash.empty');

Route::get('resources/{adminResource}/export', ExportController::class)
    ->middleware('throttle:20,1')
    ->name('export');

Route::get('files', FileController::class)->name('files.show');

Route::get('media/{media}', MediaController::class)->name('media.show');

Route::controller(FileLibraryController::class)
    ->prefix('resources/{adminResource}/fields/{attribute}/library')
    ->name('fields.library.')
    ->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('files', 'upload')->name('upload');
        Route::post('folders', 'folder')->name('folders');
        Route::post('move', 'move')->name('move');
        Route::post('copy', 'copy')->name('copy');
        Route::delete('/', 'destroy')->name('destroy');
    });

Route::controller(RecordController::class)
    ->prefix('resources/{adminResource}/records')
    ->name('records.')
    ->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::get('{adminRecord}', 'show')->withTrashed()->name('show');
        Route::get('{adminRecord}/edit', 'edit')->name('edit');
        Route::get('{adminRecord}/views/{screen}', [ScreenViewController::class, 'record'])->whereIn('screen', ['show', 'edit', 'history'])->withTrashed()->name('view');
        Route::get('{adminRecord}/audit', [AuditController::class, 'index'])->withTrashed()->name('audit');
        Route::get('{adminRecord}/duplicate', [DuplicateController::class, 'show'])->name('duplicate.show');
        Route::post('{adminRecord}/duplicate', [DuplicateController::class, 'store'])->name('duplicate.store');
        Route::get('{adminRecord}/related/{attribute}', [RelatedRecordController::class, 'index'])->name('related');
        Route::get('{adminRecord}/related/{attribute}/record', [RelatedRecordController::class, 'one'])->name('related.record');
        Route::get('{adminRecord}/related/{attribute}/attachable', [RelatedRecordController::class, 'attachable'])->name('related.attachable');
        Route::post('{adminRecord}/related/{attribute}/attach', [RelatedRecordController::class, 'attach'])->name('related.attach');
        Route::delete('{adminRecord}/related/{attribute}/{key}', [RelatedRecordController::class, 'detach'])->name('related.detach');
        Route::put('{adminRecord}', 'update')->name('update');
        Route::get('{adminRecord}/fields/{attribute}', [InlineEditController::class, 'show'])->name('fields.show');
        Route::patch('{adminRecord}/fields/{attribute}', [InlineEditController::class, 'update'])->name('fields.update');
        Route::post('{adminRecord}/actions/{action}', [ActionController::class, 'record'])->name('actions.run');
        Route::get('{adminRecord}/actions/{action}/form', [ActionController::class, 'recordForm'])->name('actions.form');
        Route::get('{adminRecord}/actions/{action}/fields/{attribute}/options', [ActionController::class, 'recordOptions'])->name('actions.options');
        Route::delete('{adminRecord}', 'destroy')->name('destroy');
        Route::post('{adminRecord}/restore', [TrashController::class, 'restore'])->withTrashed()->name('restore');
        Route::delete('{adminRecord}/force', [TrashController::class, 'forceDelete'])->withTrashed()->name('force-delete');
    });
