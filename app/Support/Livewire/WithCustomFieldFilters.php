<?php

namespace App\Support\Livewire;

use App\Modules\Core\Services\CustomFields;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\Url;

/**
 * Custom field filters for a list screen (Y1). The component implements
 * HasCustomFieldList; the view adds <x-custom-fields.filters> to the toolbar
 * and <x-custom-fields.heads> / <x-custom-fields.cells> to the table.
 */
trait WithCustomFieldFilters
{
    /** @var array<string, mixed> custom field key => filter value */
    #[Url(as: 'cf', except: [])]
    public array $cf = [];

    public function updatedCf(): void
    {
        $this->resetPage();
    }

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    protected function applyCustomFieldFilters(Builder $query): Builder
    {
        app(CustomFields::class)->filter($query, $this->customFieldEntity(), $this->cf);

        return $query;
    }
}
