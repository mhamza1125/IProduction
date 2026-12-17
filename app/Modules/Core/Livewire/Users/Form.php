<?php

namespace App\Modules\Core\Livewire\Users;

use App\Models\User;
use App\Modules\Core\Console\SyncPermissions;
use App\Support\Licensing\Licensing;
use App\Support\Security\AccountLockout;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Spatie\Permission\Models\Role;

class Form extends Component
{
    #[Locked]
    public ?User $user = null;

    public string $name = '';

    public string $email = '';

    public string $username = '';

    public string $password = '';

    public string $password_confirmation = '';

    public bool $is_active = true;

    /** @var list<string> */
    public array $roles = [];

    public function mount(?User $user = null): void
    {
        if ($user?->exists) {
            $this->user = $user;
            $this->name = $user->name;
            $this->email = $user->email;
            $this->username = (string) $user->username;
            $this->is_active = $user->is_active;
            $this->roles = $user->roles->pluck('name')->values()->all();
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($this->user?->id)],
            'username' => ['nullable', 'string', 'max:50', 'alpha_dash', Rule::unique('users', 'username')->ignore($this->user?->id)],
            'password' => [$this->user ? 'nullable' : 'required', 'confirmed', Password::defaults()],
            'is_active' => ['boolean'],
            'roles' => ['array'],
            'roles.*' => ['string', Rule::exists('roles', 'name')],
        ];
    }

    public function save(): void
    {
        $this->authorize($this->user ? 'users.edit' : 'users.create');

        $data = $this->validate();
        $editingSelf = $this->user?->is(auth()->user()) ?? false;

        if ($editingSelf && ! $data['is_active']) {
            $this->addError('is_active', __('You cannot deactivate your own account.'));

            return;
        }

        // Admin can do everything, so only an Admin may give or remove it, or change an Admin's account.
        if (! auth()->user()?->hasRole(SyncPermissions::ADMIN)) {
            if ($this->user?->hasRole(SyncPermissions::ADMIN)) {
                $this->addError('roles', __('Only an administrator can change an administrator\'s account.'));

                return;
            }
            if (in_array(SyncPermissions::ADMIN, $data['roles'], true)) {
                $this->addError('roles', __('Only an administrator can give the Admin role.'));

                return;
            }
        }

        if ($editingSelf && $this->user->hasRole(SyncPermissions::ADMIN) && ! in_array(SyncPermissions::ADMIN, $data['roles'], true)) {
            $this->addError('roles', __('You cannot remove the Admin role from yourself.'));

            return;
        }

        // Licence user limit: counts active users (deactivated users do not count).
        $limit = app(Licensing::class)->current()?->userLimit;
        $becomesActive = $data['is_active'] && ! ($this->user !== null && $this->user->is_active);
        if ($limit !== null && $becomesActive && User::query()->where('is_active', true)->count() >= $limit) {
            $this->addError('is_active', __('The licence allows :n active users. Deactivate a user or extend the licence.', ['n' => $limit]));

            return;
        }

        DB::transaction(function () use ($data) {
            $user = $this->user ?? new User;
            $user->fill([
                'name' => $data['name'],
                'email' => $data['email'],
                'username' => $data['username'] ?: null,
                'is_active' => $data['is_active'],
            ]);

            $passwordChanged = $data['password'] !== null && $data['password'] !== '';
            if ($passwordChanged) {
                $user->password = $data['password'];
            }

            $user->save();
            if ($passwordChanged && $this->user !== null) {
                // A new password set by an administrator: unlock and end the user's sessions (P16).
                $lockout = app(AccountLockout::class);
                $lockout->unlock($user);
                $lockout->signOutEverywhere($user, $user->id === auth()->id() ? session()->getId() : null);
            }
            $user->syncRoles($data['roles']);
        });

        session()->flash('toast', $this->user ? 'User updated.' : 'User created.');

        $this->redirectRoute('core.users.index', navigate: true);
    }

    /** Unlocks an account locked after wrong passwords (P16). */
    public function unlock(AccountLockout $lockout): void
    {
        $this->authorize('users.edit');
        abort_if($this->user === null, 404);
        abort_if($this->user->hasRole(SyncPermissions::ADMIN) && ! auth()->user()?->hasRole(SyncPermissions::ADMIN), 403);
        $lockout->unlock($this->user);
        $this->user->refresh();
        $this->dispatch('toast', message: __('Account unlocked.'));
    }

    public function render(): View
    {
        return view('core::livewire.users.form', [
            // Only an Admin is offered the Admin role (save() enforces it too).
            'allRoles' => Role::query()->orderBy('name')
                ->when(! auth()->user()?->hasRole(SyncPermissions::ADMIN), fn ($q) => $q->where('name', '!=', SyncPermissions::ADMIN))->pluck('name'),
        ])->title($this->user ? 'Edit user' : 'New user');
    }
}
