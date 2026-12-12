<?php

namespace App\Modules\Core\Livewire\Shared;

use App\Modules\Core\Models\Attachment;
use App\Support\Models\Attachable;
use App\Support\Security\ImageSanitizer;
use App\Support\Security\Throttle;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * File attachments for any record using HasAttachmentsAndNotes.
 * Viewing needs "{resource}.view"; uploading and deleting need "{resource}.edit".
 */
class Attachments extends Component
{
    use WithFileUploads;

    /** @var Model&Attachable */
    #[Locked]
    public Model $model;

    /** @var list<TemporaryUploadedFile> */
    public array $files = [];

    public function mount(Model $model): void
    {
        abort_unless($model instanceof Attachable, 500, 'Model does not support attachments and notes.');
        abort_unless(auth()->user()?->can($model->permissionKey().'.view'), 403);

        $this->model = $model;
    }

    // Not named upload(): in Livewire 4 that name is its own browser-side file-upload
    // helper, so wire:submit="upload" never reached this method.
    public function attachFiles(): void
    {
        $this->authorize($this->model->permissionKey().'.edit');
        Throttle::hit('uploads');

        $this->validate([
            'files' => ['required', 'array', 'max:10'],
            // The extension and the file's actual content must both be allowed types
            // (a renamed executable is refused). Office files are zip containers, which
            // some systems report as zip, so that content is allowed for them.
            'files.*' => ['file', 'max:'.Attachment::MAX_KB, 'extensions:'.implode(',', Attachment::EXTENSIONS), 'mimes:'.implode(',', [...Attachment::EXTENSIONS, 'zip'])],
        ], [
            'files.*.mimes' => 'Each file must really be one of: '.implode(', ', Attachment::EXTENSIONS).'.',
            'files.*.extensions' => 'Each file must be one of: '.implode(', ', Attachment::EXTENSIONS).'.',
            'files.*.max' => 'Each file must be '.(Attachment::MAX_KB / 1024).' MB or smaller.',
        ]);

        foreach ($this->files as $file) {
            // Photos lose their hidden metadata (EXIF, GPS) before they are stored (P16).
            ImageSanitizer::clean($file->getRealPath(), $file->getMimeType());
            clearstatcache(true, $file->getRealPath());
            $path = $file->store('attachments/'.now()->format('Y/m'), 'local');

            $this->model->attachments()->create([
                'disk' => 'local',
                'path' => $path,
                'original_name' => str(basename($file->getClientOriginalName()))->limit(250, '')->toString(),
                'mime_type' => $file->getMimeType(),
                'size' => (int) filesize(Storage::disk('local')->path($path)),
                'uploaded_by' => auth()->id(),
            ]);
        }

        activity('attachments')->performedOn($this->model)->event('attached')
            ->withProperties(['files' => collect($this->files)->map->getClientOriginalName()->all()])
            ->log('Attached files');

        $this->files = [];
        $this->dispatch('attachments-saved');
        $this->dispatch('toast', message: __('Files attached.'));
    }

    public function delete(int $id): void
    {
        $this->authorize($this->model->permissionKey().'.edit');

        $attachment = $this->model->attachments()->findOrFail($id);
        $attachment->delete();

        activity('attachments')->performedOn($this->model)->event('detached')
            ->withProperties(['file' => $attachment->original_name])->log('Removed attachment');
    }

    public function render(): View
    {
        return view('core::livewire.shared.attachments', [
            'attachments' => $this->model->attachments()->with('uploader:id,name')->get(),
            'canEdit' => auth()->user()?->can($this->model->permissionKey().'.edit') ?? false,
        ]);
    }
}
