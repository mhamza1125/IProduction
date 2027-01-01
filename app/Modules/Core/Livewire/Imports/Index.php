<?php

namespace App\Modules\Core\Livewire\Imports;

use App\Support\Documents\DocumentException;
use App\Support\Imports\MasterImports;
use App\Support\Security\Throttle;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Master-data import (P13): choose a type, download its template, check the
 * file (dry run: errors per row and column, what will be created or updated),
 * then import it in one go.
 */
#[Title('Import data')]
class Index extends Component
{
    use WithFileUploads;

    #[Url(except: '')]
    public string $type = '';

    /** @var TemporaryUploadedFile|null */
    public $file = null;

    /** @var array{rows: list<array<string, mixed>>, creates: int, updates: int, errors: int}|null */
    public ?array $plan = null;

    public function updatedType(): void
    {
        $this->reset('plan', 'file');
    }

    public function check(MasterImports $imports): void
    {
        $this->authorize('imports.create');
        $this->validate(['type' => ['required', 'in:'.implode(',', array_keys($imports->available()))], 'file' => ['required', 'file', 'mimes:csv,txt,xlsx,xls', 'max:10240']]);
        try {
            $this->plan = $imports->dryRun($this->type, $this->file->getRealPath());
        } catch (DocumentException $e) {
            $this->plan = null;
            $this->addError('file', $e->getMessage());
        }
    }

    public function import(MasterImports $imports): void
    {
        $this->authorize('imports.create');
        Throttle::hit('imports', static::class);
        $this->validate(['type' => ['required', 'in:'.implode(',', array_keys($imports->available()))], 'file' => ['required', 'file', 'mimes:csv,txt,xlsx,xls', 'max:10240']]);
        try {
            $result = $imports->commit($this->type, $this->file->getRealPath(), $this->file->getClientOriginalName());
        } catch (DocumentException $e) {
            $this->addError('file', $e->getMessage());

            return;
        }
        $this->reset('plan', 'file');
        $this->dispatch('toast', message: __('Imported: :c created, :u updated.', ['c' => $result['creates'], 'u' => $result['updates']]));
    }

    public function render(MasterImports $imports): View
    {
        $types = $imports->available();

        return view('core::livewire.imports.index', [
            'types' => array_map(fn ($t) => __($t->label()), $types),
            'current' => $types[$this->type] ?? null,
            'history' => DB::table('master_imports as i')->leftJoin('users as u', 'u.id', '=', 'i.created_by')->orderByDesc('i.id')->limit(20)->get(['i.*', 'u.name as user']),
        ]);
    }
}
