<?php

use Illuminate\Support\Facades\Route;
use App\Training\Routes as ExampleRoutes;

// Đây là điểm vào thực hành, không tuyên bố module nghiệp vụ đã hoàn thành.
// Scanner lõi đã bọc web + module.active:Inventory; vẫn phải thêm auth/can ở đây.
Route::redirect('/modules/inventory', '/modules/inventory/examples')
    ->middleware(['auth', 'can:access Inventory'])->name('modules.inventory.index');
ExampleRoutes::register('Inventory', 'inventory');

Route::post('/modules/inventory/receipts/confirm', \Modules\Inventory\Receipts\ConfirmReceipt::class)
    ->middleware(['auth', 'can:access Inventory'])
    ->name('modules.inventory.receipts.confirm');

Route::middleware(['auth', 'can:access Inventory'])->group(function () {
    Route::get('/modules/inventory/counts', \Modules\Inventory\Counts\CountPage::class)
        ->name('modules.inventory.counts.index');
    Route::post('/modules/inventory/counts', \Modules\Inventory\Counts\CreateCount::class)
        ->name('modules.inventory.counts.store');
});

Route::post('/modules/inventory/counts/{count}/count', \Modules\Inventory\Counts\SubmitCount::class)
    ->middleware(['auth', 'can:access Inventory'])
    ->name('modules.inventory.counts.submit');

Route::post('/modules/inventory/counts/{count}/recount', \Modules\Inventory\Counts\SubmitRecount::class)
    ->middleware(['auth', 'can:access Inventory'])
    ->name('modules.inventory.counts.recount');

Route::post('/modules/inventory/counts/{count}/submit-approval', \Modules\Inventory\Counts\SubmitApproval::class)
    ->middleware(['auth', 'can:access Inventory'])
    ->name('modules.inventory.counts.submitApproval');

Route::post('/modules/inventory/counts/{count}/approve', \Modules\Inventory\Counts\ApproveCount::class)
    ->middleware(['auth', 'can:approve Inventory'])
    ->name('modules.inventory.counts.approve');
