<?php

namespace App\Modules\Catalog;

use App\Models\User;
use App\Modules\Catalog\Models\BomLine;
use App\Modules\Catalog\Models\Item;
use App\Modules\Catalog\Models\ItemVariant;
use App\Modules\Catalog\Models\RouteStage;
use App\Modules\Catalog\Services\BomExplosion;
use App\Modules\Catalog\Services\BomService;
use App\Modules\Catalog\Services\VariantGenerator;
use App\Modules\Core\Models\Lookup;
use App\Modules\Core\Models\Stage;
use App\Modules\Core\Models\Unit;
use App\Modules\Core\Services\CustomFields;
use App\Support\Barcodes\Labels;
use App\Support\Barcodes\ScanLookup;
use App\Support\Format;
use App\Support\Imports\MasterImports;
use App\Support\Modules\DocumentType;
use App\Support\Modules\ModuleServiceProvider;
use App\Support\Modules\NavItem;
use App\Support\Modules\PermissionSet;
use Illuminate\Support\Facades\Gate;

/**
 * Catalog (Module 3): items, attributes, variants, routes and BOMs.
 */
class CatalogServiceProvider extends ModuleServiceProvider
{
    public function name(): string
    {
        return 'Catalog';
    }

    public function register(): void
    {
        parent::register();

        $this->app->singleton(VariantGenerator::class);
        $this->app->singleton(BomService::class);
        $this->app->singleton(BomExplosion::class);
    }

    public function boot(): void
    {
        parent::boot();
        // Access to one kind of item: items.{action} (every kind) or the kind's own permission.
        foreach (['view', 'create', 'edit'] as $action) {
            foreach (Item::GROUP_PERMISSIONS as $group => $permission) {
                Gate::define(Item::ability($group, $action), fn (User $user) => $user->can("items.{$action}") || $user->can("{$permission}.{$action}"));
            }
            Gate::define(Item::ability('any', $action), fn (User $user) => $user->can("items.{$action}")
                || collect(Item::GROUP_PERMISSIONS)->contains(fn ($p) => $user->can("{$p}.{$action}")));
        }
        // Custom fields (Y1).
        CustomFields::register('item', 'Items', Item::class);

        // Labels and scanning (P14): a variant's code is its barcode, else its SKU.
        Labels::entity('variant', 'Item variants', ['sku' => 'SKU', 'name' => 'Item name', 'price' => 'Selling price', 'barcode' => 'Barcode'],
            fn (array $ids) => ItemVariant::query()->with('item')->whereIn('id', $ids)->get()->map(fn ($v) => ['code' => (string) ($v->barcode ?: $v->sku),
                'values' => ['sku' => (string) $v->sku, 'name' => $v->fullLabel(), 'price' => $v->item->default_selling_price === null ? '' : Format::money((string) $v->item->default_selling_price), 'barcode' => (string) $v->barcode]])->all(),
            'items.view', 'catalog');
        ScanLookup::register('catalog.variant', function (string $code) {
            $v = ItemVariant::query()->where('barcode', $code)->orWhere('sku', $code)->first();
            if ($v === null) {
                // An item code works when the item has one variant.
                $item = Item::query()->where('code', $code)->first();
                $v = $item && $item->variants()->count() === 1 ? $item->variants()->first() : null;
            }

            return $v ? ['type' => 'variant', 'id' => $v->id, 'label' => $v->fullLabel(), 'variant_id' => $v->id] : null;
        });

        MasterImports::register(Imports\ItemsImport::class);
        MasterImports::register(Imports\ItemPricesImport::class);
        MasterImports::register(Imports\BomLinesImport::class);

        // Master records used by the catalog can only be deactivated.
        Unit::whenUsed('catalog.unit', fn (Unit $u) => Item::withTrashed()->where(fn ($q) => $q->where('stock_unit_id', $u->id)->orWhere('purchase_unit_id', $u->id)->orWhere('sales_unit_id', $u->id))->exists()
            || BomLine::query()->where('unit_id', $u->id)->exists());
        Stage::whenUsed('catalog.stage', fn (Stage $s) => RouteStage::query()->where('stage_id', $s->id)->exists() || BomLine::query()->where('stage_id', $s->id)->exists());
        Lookup::whenUsed('catalog.lookup', fn (Lookup $l) => $l->type === 'item_category' && Item::withTrashed()->where('category_id', $l->id)->exists());
        Item::whenUsed('catalog.item', fn (Item $i) => BomLine::query()->where('component_item_id', $i->id)->exists() || $i->boms()->exists());
        ItemVariant::whenUsed('catalog.itemvariant', fn (ItemVariant $v) => BomLine::query()->where('component_variant_id', $v->id)->exists());
        // An item is in use when any of its variants is: every module's variant checks then protect the item too.
        Item::whenUsed('catalog.item.variants', fn (Item $i) => $i->variants()->withTrashed()->get()->contains(fn (ItemVariant $v) => $v->isInUse()));
    }

    public function permissions(): array
    {
        return [
            new PermissionSet('items', 'Items and variants (all kinds)', [...PermissionSet::MASTER, 'print'], 'Catalog'),
            // One kind of item only, for people who look after just that list (Items above covers all kinds).
            new PermissionSet('products', 'Products (finished goods) only', ['view', 'create', 'edit'], 'Catalog'),
            new PermissionSet('semi_finished', 'Semi-finished items only', ['view', 'create', 'edit'], 'Catalog'),
            new PermissionSet('materials', 'Materials only', ['view', 'create', 'edit'], 'Catalog'),
            new PermissionSet('attributes', 'Attributes', ['view', 'create', 'edit', 'delete'], 'Catalog'),
            new PermissionSet('routes', 'Routes', PermissionSet::MASTER, 'Catalog', 'production'),
            new PermissionSet('boms', 'BOMs', ['view', 'create', 'edit', 'delete', 'approve', 'print', 'export'], 'Catalog', 'production'),
        ];
    }

    public function documentTypes(): array
    {
        return [
            new DocumentType('item', 'Item code', 'ITM', approvable: false, yearFormat: 'none', table: 'items', column: 'code'),
        ];
    }

    public function navigation(): array
    {
        return [
            new NavItem('Products', 'catalog.products.index', 'cube', Item::ability('products', 'view'), 'Catalog', 500, 'catalog.products.*'),
            new NavItem('Semi-finished', 'catalog.semi-finished.index', 'archive', Item::ability('semi-finished', 'view'), 'Catalog', 502, 'catalog.semi-finished.*'),
            new NavItem('Materials', 'catalog.materials.index', 'squares', Item::ability('materials', 'view'), 'Catalog', 505, 'catalog.materials.*'),
            new NavItem('Variants', 'catalog.variants.index', 'tag', 'items.view', 'Catalog', 510),
            new NavItem('Attributes', 'catalog.attributes.index', 'list', 'attributes.view', 'Catalog', 520),
            new NavItem('Routes', 'catalog.routes.index', 'arrows', 'routes.view', 'Catalog', 530, 'catalog.routes.*', 'production'),
            new NavItem('BOMs', 'catalog.boms.index', 'clipboard', 'boms.view', 'Catalog', 540, 'catalog.boms.*', 'production'),
        ];
    }
}
