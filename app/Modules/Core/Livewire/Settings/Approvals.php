<?php

namespace App\Modules\Core\Livewire\Settings;

use App\Modules\Core\Models\ApprovalLevel;
use App\Support\Decimal;
use App\Support\Documents\ApprovalLimits;
use App\Support\Documents\Approvals as ApprovalSettings;
use App\Support\Documents\DocumentCatalog;
use App\Support\Documents\HasApprovalAmount;
use App\Support\Modules\ModuleRegistry;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;
use Spatie\Permission\Models\Permission;

/**
 * Whether each document type needs approval before it can be posted (level 1,
 * any amount), and further levels above an amount in base currency (X3).
 */
#[Title('Approvals')]
class Approvals extends Component
{
    /** @var array<string, bool> */
    public array $required = [];

    /** @var array<string, list<array{min_amount?: string|null, permission?: string|null, label?: string|null}>> */
    public array $levels = [];

    public function mount(ModuleRegistry $modules, ApprovalSettings $approvals): void
    {
        foreach ($modules->documentTypes() as $key => $type) {
            if ($type->approvable) {
                $this->required[$key] = $approvals->required($key);
            }
        }
        foreach ($this->amountTypes() as $key) {
            $this->levels[$key] = ApprovalLevel::query()->where('document_type', $key)->orderBy('min_amount')->get()
                ->map(fn (ApprovalLevel $l) => ['min_amount' => $l->min_amount, 'permission' => $l->permission, 'label' => $l->label])->all();
        }
    }

    /** @return list<string> document types whose documents have an amount */
    private function amountTypes(): array
    {
        $types = [];
        foreach (app(DocumentCatalog::class)->classes() as $class) {
            $sample = new $class;
            if ($sample instanceof HasApprovalAmount) {
                $types[] = $sample->documentType();
            }
        }

        return array_values(array_unique($types));
    }

    /** @return array<string, string> approve permissions a level can require */
    private function approvePermissions(): array
    {
        return Permission::query()->where('name', 'like', '%.approve')->orderBy('name')->pluck('name', 'name')->all();
    }

    public function addLevel(string $type): void
    {
        if (in_array($type, $this->amountTypes(), true)) {
            $this->levels[$type][] = ['min_amount' => '', 'permission' => 'high_value_documents.approve', 'label' => __('Director approval')];
        }
    }

    public function removeLevel(string $type, int $i): void
    {
        unset($this->levels[$type][$i]);
        $this->levels[$type] = array_values($this->levels[$type] ?? []);
    }

    public function save(ModuleRegistry $modules, ApprovalSettings $approvals): void
    {
        $this->authorize('settings.edit');
        $amountTypes = $this->amountTypes();
        $this->levels = array_intersect_key($this->levels, array_flip($amountTypes));
        $this->validate([
            'levels.*' => ['array', 'max:5'],
            'levels.*.*.min_amount' => ['required', 'numeric', 'gt:0', 'max:9999999999999999'],
            'levels.*.*.permission' => ['required', Rule::in(array_keys($this->approvePermissions()))],
            'levels.*.*.label' => ['required', 'string', 'max:100'],
        ], [], ['levels.*.*.min_amount' => 'amount', 'levels.*.*.permission' => 'permission', 'levels.*.*.label' => 'name']);
        foreach ($this->levels as $type => $rows) {
            $amounts = array_map(fn ($r) => Decimal::round((string) $r['min_amount'], 2), $rows);
            if (count($amounts) !== count(array_unique($amounts))) {
                $this->addError("levels.$type", __('Two levels of one document cannot start at the same amount.'));

                return;
            }
        }

        DB::transaction(function () use ($modules, $approvals, $amountTypes) {
            foreach ($modules->documentTypes() as $key => $type) {
                if ($type->approvable) {
                    $approvals->set($key, (bool) ($this->required[$key] ?? true));
                }
            }
            foreach ($amountTypes as $type) {
                $keep = [];
                foreach ($this->levels[$type] ?? [] as $row) {
                    $keep[] = ApprovalLevel::query()->updateOrCreate(
                        ['document_type' => $type, 'min_amount' => Decimal::round((string) $row['min_amount'], 2)],
                        ['permission' => (string) $row['permission'], 'label' => trim((string) $row['label'])],
                    )->id;
                }
                ApprovalLevel::query()->where('document_type', $type)->whereNotIn('id', $keep)->get()->each->delete();
            }
        });
        app(ApprovalLimits::class)->forgetCache();

        activity('settings')->event('updated')->withProperties(['approvals' => $this->required, 'levels' => $this->levels])->log('Changed approval settings');
        $this->dispatch('toast', message: __('Approval settings saved.'));
    }

    public function render(ModuleRegistry $modules): View
    {
        return view('core::livewire.settings.approvals', [
            'types' => array_filter($modules->documentTypes(), fn ($type) => $type->approvable),
            'amountTypes' => $this->amountTypes(),
            'permissions' => $this->approvePermissions(),
        ]);
    }
}
