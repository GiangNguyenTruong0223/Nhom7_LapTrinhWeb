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

Route::post('/modules/inventory/returns', \Modules\Inventory\Returns\RecordReturnController::class)
    ->middleware(['auth', 'can:access Inventory'])
    ->name('modules.inventory.returns.record');

Route::post('/modules/inventory/returns/{returnId}/approve', \Modules\Inventory\Returns\ApproveReturnController::class)
    ->middleware(['auth', 'can:access Inventory'])
    ->name('modules.inventory.returns.approve');

Route::get('/modules/inventory/traceability', \Modules\Inventory\Traceability\TraceLotSerialController::class)
    ->middleware(['auth', 'can:access Inventory'])
    ->name('modules.inventory.traceability.show');
