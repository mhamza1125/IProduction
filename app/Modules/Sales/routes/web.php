<?php

use App\Modules\Sales\Http\PrintController;
use App\Modules\Sales\Livewire\Orders;
use App\Modules\Sales\Livewire\Planning;
use App\Modules\Sales\Livewire\Quotations;
use App\Modules\Sales\Livewire\Settings\Credit;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->prefix('sales')->name('sales.')->group(function () {
    Route::get('quotations', Quotations\Index::class)->middleware('can:quotations.view')->name('quotations.index');
    Route::get('quotations/create', Quotations\Form::class)->middleware('can:quotations.create')->name('quotations.create');
    Route::get('quotations/{quotation}', Quotations\Show::class)->middleware('can:quotations.view')->name('quotations.show');
    Route::get('quotations/{quotation}/edit', Quotations\Form::class)->middleware('can:quotations.edit')->name('quotations.edit');
    Route::get('quotations/{quotation}/print', [PrintController::class, 'quotation'])->middleware('can:quotations.print')->name('quotations.print');
    Route::get('settings/credit', Credit::class)->middleware('can:settings.view')->name('settings.credit');
    Route::get('orders', Orders\Index::class)->middleware('can:sales_orders.view')->name('orders.index');
    Route::get('orders/create', Orders\Form::class)->middleware('can:sales_orders.create')->name('orders.create');
    Route::get('orders/{order}', Orders\Show::class)->middleware('can:sales_orders.view')->name('orders.show');
    Route::get('orders/{order}/edit', Orders\Form::class)->middleware('can:sales_orders.edit')->name('orders.edit');
    Route::get('orders/{order}/print', [PrintController::class, 'order'])->middleware('can:sales_orders.print')->name('orders.print');
    Route::get('orders/{order}/proforma', [PrintController::class, 'proforma'])->middleware('can:sales_orders.print')->name('orders.proforma');
    Route::get('planning', Planning\Index::class)->middleware('can:planning.view')->name('planning');
});
