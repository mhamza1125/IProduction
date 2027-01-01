<?php

namespace App\Modules\Catalog\Livewire\Items;

use App\Modules\Catalog\Models\Item;
use App\Modules\Core\Models\Lookup;
use App\Modules\Core\Models\Unit;
use App\Modules\Core\Services\DocumentNumber;
use App\Modules\Finance\Models\TaxRule;
use App\Support\Database\Atomic;
use App\Support\Livewire\WithCustomFields;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\ImageManager;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

class Form extends Component
{
    use WithCustomFields;
    use WithFileUploads;

    #[Locked]
    public ?Item $item = null;

    public string $code = '';

    public string $name = '';

    public string $hs_code = '';

    public string $origin_country = '';

    public ?int $category_id = null;

    public string $type = Item::RAW_MATERIAL;

    public string $description = '';

    public ?int $stock_unit_id = null;

    public ?int $purchase_unit_id = null;

    public ?int $sales_unit_id = null;

    public string $default_selling_price = '';

    public string $default_purchase_cost = '';

    public string $min_stock = '';

    /** X5: '' = as the category, '1' = inspect every receipt, '0' = never. */
    public string $inspection_required = '';

    public string $tax_notes = '';

    /** standard | reduced | zero | exempt: with the party's tax status it decides the default tax group (P7). */
    public string $tax_category = '';

    /** Default analytic dimension values (P11). */
    public int|string|null $dimension1_id = null;

    public int|string|null $dimension2_id = null;

    public string $over_receipt_percent = '';

    public bool $can_buy = true;

    public bool $can_make = false;

    public bool $can_sell = false;

    public bool $is_active = true;

    public ?TemporaryUploadedFile $image = null;

    public function customFieldEntity(): string
    {
        return 'item';
    }

    public function mount(?Item $item = null): void
    {
        $this->mountCustomFields($item?->exists ? $item : null);
        if ($item?->exists) {
            $this->authorize(Item::ability($item->type, 'edit'));
            $this->item = $item;
            $this->fill(array_map(fn ($v) => $v ?? '', $item->only([
                'code', 'name', 'hs_code', 'origin_country', 'type', 'description', 'default_selling_price', 'min_stock', 'tax_category', 'tax_notes',
                'over_receipt_percent', 'can_buy', 'can_make', 'can_sell', 'is_active',
            ])));
            $this->category_id = $item->category_id;
            $this->inspection_required = $item->inspection_required === null ? '' : ($item->inspection_required ? '1' : '0');
            $this->dimension1_id = $item->dimension1_id;
            $this->dimension2_id = $item->dimension2_id;
            $this->stock_unit_id = $item->stock_unit_id;
            $this->purchase_unit_id = $item->purchase_unit_id;
            $this->sales_unit_id = $item->sales_unit_id;
            $this->default_purchase_cost = auth()->user()?->can('cost.view') ? (string) $item->default_purchase_cost : '';
        } else {
            $this->stock_unit_id = Unit::query()->where('symbol', 'pcs')->value('id');
            // Opened from Products or Materials: start with that kind of item.
            $type = (string) request()->query('type', '');
            if (isset(Item::TYPES[$type])) {
                $this->authorize(Item::ability($type, 'create'));
                $this->type = $type;
                $this->updatedType($type);
            } elseif (! auth()->user()?->can('items.create')) {
                // Only allowed one kind: start with it.
                foreach ([Item::FINISHED_GOOD, Item::SEMI_FINISHED, Item::RAW_MATERIAL] as $kind) {
                    if (auth()->user()?->can(Item::ability($kind, 'create'))) {
                        $this->type = $kind;
                        $this->updatedType($kind);
                        break;
                    }
                }
            }
        }
    }

    public function updatedType(string $type): void
    {
        // Sensible defaults when the type changes; users can still adjust them.
        if (! $this->item) {
            $this->can_buy = $type !== Item::FINISHED_GOOD;
            $this->can_make = $type !== Item::RAW_MATERIAL;
            $this->can_sell = $type === Item::FINISHED_GOOD;
        }
    }

    public function save(): void
    {
        // Both the kind it was and the kind it becomes.
        if ($this->item) {
            $this->authorize(Item::ability($this->item->type, 'edit'));
        }
        $this->authorize(Item::ability(isset(Item::TYPES[$this->type]) ? $this->type : Item::RAW_MATERIAL, $this->item ? 'edit' : 'create'));
        $this->validateCustomFields();

        $canSeeCost = auth()->user()?->can('cost.view') ?? false;
        $activeUnit = Rule::exists('units', 'id')->where('is_active', true)->whereNull('deleted_at');

        $data = $this->validate([
            'code' => ['nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9._-]+$/', Rule::unique('items', 'code')->ignore($this->item?->id)],
            'name' => ['required', 'string', 'max:150'],
            'hs_code' => ['nullable', 'string', 'max:20', 'regex:/^[0-9. ]+$/'],
            'origin_country' => ['nullable', 'string', 'max:60'],
            'category_id' => ['nullable', Rule::exists('lookups', 'id')->where('type', 'item_category')],
            'type' => ['required', Rule::in(array_keys(Item::TYPES))],
            'description' => ['nullable', 'string', 'max:2000'],
            'stock_unit_id' => ['required', $activeUnit],
            'purchase_unit_id' => ['nullable', $activeUnit],
            'sales_unit_id' => ['nullable', $activeUnit],
            'default_selling_price' => ['nullable', 'numeric', 'min:0', 'decimal:0,4'],
            'default_purchase_cost' => $canSeeCost ? ['nullable', 'numeric', 'min:0', 'decimal:0,4'] : ['nullable'],
            'min_stock' => ['nullable', 'numeric', 'min:0', 'decimal:0,4'],
            'inspection_required' => ['nullable', Rule::in(['', '0', '1'])],
            'tax_notes' => ['nullable', 'string', 'max:255'],
            'tax_category' => ['nullable', Rule::in(array_keys(TaxRule::ITEM_CATEGORIES))],
            'dimension1_id' => ['nullable', Rule::exists('dimension_values', 'id')],
            'dimension2_id' => ['nullable', Rule::exists('dimension_values', 'id')],
            'over_receipt_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'can_buy' => ['boolean'],
            'can_make' => ['boolean'],
            'can_sell' => ['boolean'],
            'is_active' => ['boolean'],
            'image' => ['nullable', 'image', 'max:4096'],
        ], ['code.regex' => 'Use letters, numbers, dots, dashes or underscores.', 'hs_code.regex' => 'An HS code is digits, optionally with dots, e.g. 4203.29.10.']);

        if (! $data['can_buy'] && ! $data['can_make']) {
            $this->addError('can_buy', __('An item must be bought, made, or both.'));

            return;
        }

        unset($data['image']);
        $data = array_map(fn ($v) => $v === '' ? null : $v, $data);
        $data['inspection_required'] = $data['inspection_required'] === null ? null : $data['inspection_required'] === '1';

        if (! $canSeeCost) {
            unset($data['default_purchase_cost']);
        }

        // The stock unit can change until the item is used anywhere (stock, documents, material lists,
        // PTCs, rates): after that, quantities already recorded are in it.
        if ($this->unitLocked()) {
            unset($data['stock_unit_id']);
        }

        $item = Atomic::save(function () use ($data) {
            $item = $this->item ?? new Item;

            if (! $item->exists && blank($data['code'])) {
                $data['code'] = app(DocumentNumber::class)->next('item');
            }

            if ($this->image) {
                $data['image_path'] = $this->storeImage($this->image, $item->image_path);
            }

            $item->fill($data)->save();

            return $item;
        }, retry: $this->item === null);

        $this->saveCustomFields($item);
        session()->flash('toast', $this->item ? 'Item updated.' : "Item {$item->code} created.");
        $this->redirectRoute('catalog.items.show', $item, navigate: true);
    }

    private function storeImage(TemporaryUploadedFile $file, ?string $old): string
    {
        $jpg = (new ImageManager(new Driver))->read($file->getRealPath())->scaleDown(width: 800)->toJpeg(80);
        $path = 'items/'.Str::random(16).'.jpg';
        Storage::disk('public')->put($path, (string) $jpg);

        if ($old) {
            Storage::disk('public')->delete($old);
        }

        return $path;
    }

    /** The stock unit is fixed once the item (or any of its variants) is used. */
    public function unitLocked(): bool
    {
        return $this->item !== null && $this->item->isInUse();
    }

    public function render(): View
    {
        $units = Unit::query()->active()->orderBy('name')->get()->mapWithKeys(fn (Unit $u) => [$u->id => "{$u->name} ({$u->symbol})"]);

        return view('catalog::livewire.items.form', [
            'types' => Item::TYPES,
            'categories' => Lookup::options('item_category', $this->category_id),
            'units' => $units,
            'canSeeCost' => auth()->user()?->can('cost.view') ?? false,
        ])->title($this->item ? 'Edit item' : 'New item');
    }
}
