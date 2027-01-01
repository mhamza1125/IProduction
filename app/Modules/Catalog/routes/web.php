<?php

use App\Modules\Catalog\Livewire\Attributes;
use App\Modules\Catalog\Livewire\Boms;
use App\Modules\Catalog\Livewire\Items;
use App\Modules\Catalog\Livewire\Routes;
use App\Modules\Catalog\Livewire\Variants;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->prefix('catalog')->name('catalog.')->group(function () {
    Route::get('items', Items\Index::class)->middleware('can:items.view')->name('items.index');
    Route::get('products', Items\Index::class)->middleware('can:item-kind.products.view')->name('products.index');
    Route::get('semi-finished', Items\Index::class)->middleware('can:item-kind.semi-finished.view')->name('semi-finished.index');
    Route::get('materials', Items\Index::class)->middleware('can:item-kind.materials.view')->name('materials.index');
    // The item's own kind is checked in the component (items.* or that kind's permission).
    Route::get('items/create', Items\Form::class)->middleware('can:item-kind.any.create')->name('items.create');
    Route::get('items/{item}', Items\Show::class)->middleware('can:item-kind.any.view')->name('items.show');
    Route::get('items/{item}/edit', Items\Form::class)->middleware('can:item-kind.any.edit')->name('items.edit');

    Route::get('variants', Variants\Index::class)->middleware('can:items.view')->name('variants.index');
    Route::get('attributes', Attributes\Index::class)->middleware('can:attributes.view')->name('attributes.index');

    // Routes and BOMs belong to production.
    Route::middleware('module:production')->group(function () {
        Route::get('routes', Routes\Index::class)->middleware('can:routes.view')->name('routes.index');
        Route::get('routes/create', Routes\Form::class)->middleware('can:routes.create')->name('routes.create');
        Route::get('routes/{productionRoute}', Routes\Form::class)->middleware('can:routes.view')->name('routes.edit');

        Route::get('boms', Boms\Index::class)->middleware('can:boms.view')->name('boms.index');
        Route::get('boms/{bom}', Boms\Edit::class)->middleware('can:boms.view')->name('boms.edit');
    });
});
