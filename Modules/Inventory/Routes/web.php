<?php

use Illuminate\Support\Facades\Route;
use App\Training\Routes as ExampleRoutes;

// Đây là điểm vào thực hành, không tuyên bố module nghiệp vụ đã hoàn thành.
// Scanner lõi đã bọc web + module.active:Inventory; vẫn phải thêm auth/can ở đây.
Route::redirect('/modules/inventory', '/modules/inventory/receipts')
    ->middleware(['auth', 'can:access Inventory'])->name('modules.inventory.index');
ExampleRoutes::register('Inventory', 'inventory');

Route::post('/modules/inventory/receipts/confirm', \Modules\Inventory\Receipts\ConfirmReceipt::class)
    ->middleware(['auth', 'can:access Inventory'])
    ->name('modules.inventory.receipts.confirm');

Route::middleware(['auth', 'can:access Inventory'])->group(function () {
    Route::get('/modules/inventory/receipts', [\Modules\Inventory\Receipts\ReceiptPage::class, 'index'])
        ->name('modules.inventory.receipts.index');
    Route::post('/modules/inventory/receipts/lookup', [\Modules\Inventory\Receipts\ReceiptPage::class, 'lookup'])
        ->name('modules.inventory.receipts.lookup');
});
