<?php

namespace App\Modules\Core\Livewire\Users;

use App\Models\User;
use App\Modules\Core\Console\SyncPermissions;
use App\Support\Format;
use App\Support\Livewire\WithDataTable;
use App\Support\Livewire\WithExport;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Title('Users')]
class Index extends Component
{
    use WithDataTable, WithExport;

    #[Url(except: '')]
    public string $status = '';

    protected function sortable(): array
    {
        return ['name', 'email', 'last_login_at', 'created_at'];
    }

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    public function toggleActive(int $id): void
    {
        $this->authorize('users.edit');

        $user = User::query()->findOrFail($id);

        if ($user->is(auth()->user())) {
            $this->dispatch('toast', type: 'error', message: __('You cannot deactivate your own account.'));

            return;
        }
        if ($user->hasRole(SyncPermissions::ADMIN) && ! auth()->user()?->hasRole(SyncPermissions::ADMIN)) {
            $this->dispatch('toast', type: 'error', message: __('Only an administrator can deactivate an administrator.'));

            return;
        }

        $user->update(['is_active' => ! $user->is_active]);

        $this->dispatch('toast', message: $user->is_active ? "{$user->name} activated." : "{$user->name} deactivated.");
    }

    /**
     * @return Builder<User>
     */
    private function query(): Builder
    {
        $query = User::query()->with('roles:id,name');

        if ($this->status !== '') {
            $query->where('is_active', $this->status === 'active');
        }

        return $this->applySearch($query, ['name', 'email', 'username']);
    }

    protected function exportPermission(): string
    {
        return 'users.export';
    }

    /**
     * @return Builder<User>
     */
    protected function exportQuery(): Builder
    {
        return $this->query()->orderBy('name');
    }

    /**
     * @return array<string, \Closure(User): mixed>
     */
    protected function exportColumns(): array
    {
        return [
            'Name' => fn (User $u) => $u->name,
            'Email' => fn (User $u) => $u->email,
            'Username' => fn (User $u) => $u->username,
            'Roles' => fn (User $u) => $u->roles->pluck('name')->implode(', '),
            'Active' => fn (User $u) => $u->is_active ? 'Yes' : 'No',
            'Last sign-in' => fn (User $u) => Format::datetime($u->last_login_at),
        ];
    }

    public function render(): View
    {
        $users = $this->applySorting($this->query(), 'name')->paginate($this->perPage);

        return view('core::livewire.users.index', ['users' => $users]);
    }
}
