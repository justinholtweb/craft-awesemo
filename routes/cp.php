<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use JustinHoltWeb\Awesemo\Http\Controllers\CustomIconsController;
use JustinHoltWeb\Awesemo\Http\Controllers\HealthController;
use JustinHoltWeb\Awesemo\Http\Controllers\IconsController;
use JustinHoltWeb\Awesemo\Http\Controllers\UsageController;
use JustinHoltWeb\Awesemo\Plugin;

use function CraftCms\Cms\cp_url;

// The CP group already applies `auth`, `can:accessCp` and the cpTrigger prefix.

// The JSON behind every picker. Authors pick icons in fields and in CKEditor without having
// access to Awesemo's own screens, so these need control panel access and nothing more — the
// same as 5.x, where they only required a CP request.
Route::get('awesemo/icons/list', [IconsController::class, 'list'])->name('awesemo.icons.list');
Route::get('awesemo/icons/render', [IconsController::class, 'render'])->name('awesemo.icons.render');
Route::get('awesemo/icons/versions', [IconsController::class, 'versions'])->name('awesemo.icons.versions');

// Awesemo's screens. Craft only hides the nav item from users without access; the routes check.
Route::middleware('can:accessPlugin-awesemo')->group(function () {
    // `Route::redirect()` inside the CP group loses the cpTrigger.
    Route::get('awesemo', fn () => redirect(cp_url('awesemo/icons')))->name('awesemo');

    Route::get('awesemo/icons', [IconsController::class, 'index'])->name('awesemo.icons');
    Route::get('awesemo/usage', [UsageController::class, 'index'])->name('awesemo.usage');
    Route::get('awesemo/health', HealthController::class)->name('awesemo.health');

    Route::middleware('can:'.Plugin::PERMISSION_MANAGE)->group(function () {
        Route::post('awesemo/icons/build', [IconsController::class, 'build'])->name('awesemo.icons.build');
        Route::post('awesemo/icons/clear', [IconsController::class, 'clear'])->name('awesemo.icons.clear');
        Route::post('awesemo/usage/scan', [UsageController::class, 'scan'])->name('awesemo.usage.scan');
        Route::post('awesemo/usage/sprite', [UsageController::class, 'sprite'])->name('awesemo.usage.sprite');

        Route::get('awesemo/custom', [CustomIconsController::class, 'index'])->name('awesemo.custom');
        Route::get('awesemo/custom/new', [CustomIconsController::class, 'edit'])->name('awesemo.custom.new');
        Route::get('awesemo/custom/{iconId}', [CustomIconsController::class, 'edit'])->whereNumber('iconId')->name('awesemo.custom.edit');
        Route::post('awesemo/custom/save', [CustomIconsController::class, 'save'])->name('awesemo.custom.save');
        Route::post('awesemo/custom/{iconId}/delete', [CustomIconsController::class, 'destroy'])->whereNumber('iconId')->name('awesemo.custom.delete');
    });
});
