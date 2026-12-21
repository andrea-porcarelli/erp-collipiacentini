<?php

namespace App\Livewire;

use App\Interfaces\UserInterface;
use App\Models\Partner;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;
use Livewire\Attributes\Computed;
use Livewire\Component;

class PartnerUsers extends Component
{
    public Partner $partner;

    /** @var array<int, array{id:int,name:?string,email:string,password:string,role:string,is_active:int,is_owner:bool}> */
    public array $users = [];

    /** @var array<int, array{id:int,name:?string,email:string,role:string,is_active:int}> */
    public array $original = [];

    public array $newUser = [
        'name' => '',
        'email' => '',
        'password' => '',
        'role' => 'partner-collaboratore',
        'is_active' => 1,
    ];

    public function mount(Partner $partner): void
    {
        $this->partner = $partner;
        $this->loadUsers();
    }

    #[Computed]
    public function hasDirty(): bool
    {
        foreach ($this->users as $i => $row) {
            $orig = $this->original[$i] ?? null;
            if (! $orig) {
                return true;
            }
            if (($row['password'] ?? '') !== '') {
                return true;
            }
            if ((string) $row['name'] !== (string) $orig['name']) {
                return true;
            }
            if ($row['email'] !== $orig['email']) {
                return true;
            }
            if ($row['role'] !== $orig['role']) {
                return true;
            }
            if ((int) $row['is_active'] !== (int) $orig['is_active']) {
                return true;
            }
        }

        return false;
    }

    public function createUser(UserInterface $interface): void
    {
        $this->authorizeManage();

        $this->validate([
            'newUser.name' => 'nullable|string|max:255',
            'newUser.email' => 'required|email|unique:users,email',
            'newUser.password' => ['required', 'string', Password::min(10)->letters()->mixedCase()->numbers()],
            'newUser.role' => ['required', Rule::in(['partner-admin', 'partner-collaboratore'])],
            'newUser.is_active' => 'nullable|boolean',
        ], [
            'newUser.email.required' => 'L\'email è obbligatoria',
            'newUser.email.email' => 'Inserisci un indirizzo email valido',
            'newUser.email.unique' => 'Questa email è già in uso',
            'newUser.password.required' => 'La password è obbligatoria',
            'newUser.password.min' => 'La password deve avere almeno 10 caratteri con lettere maiuscole, minuscole e numeri',
            'newUser.role.required' => 'Il ruolo è obbligatorio',
            'newUser.role.in' => 'Ruolo non consentito per utente partner',
        ]);

        /** @var User $user */
        $user = $interface->store([
            'name' => $this->newUser['name'],
            'email' => $this->newUser['email'],
            'password' => $this->newUser['password'],
            'is_active' => (int) $this->newUser['is_active'],
            'partner_id' => $this->partner->id,
        ]);
        $user->syncRoles([$this->newUser['role']]);

        $this->resetNewUser();
        $this->loadUsers();

        $this->dispatch('partner-user-modal-close');
        $this->notify('success', 'Account aggiunto con successo');
    }

    public function saveAll(UserInterface $interface): void
    {
        $this->authorizeManage();

        $dirtyIndexes = [];
        foreach ($this->users as $i => $row) {
            $orig = $this->original[$i] ?? null;
            $passwordChanged = ($row['password'] ?? '') !== '';
            $isDirty = ! $orig
                || $passwordChanged
                || (string) $row['name'] !== (string) $orig['name']
                || $row['email'] !== $orig['email']
                || $row['role'] !== $orig['role']
                || (int) $row['is_active'] !== (int) $orig['is_active'];

            if ($isDirty) {
                $dirtyIndexes[] = $i;
            }
        }

        if (empty($dirtyIndexes)) {
            return;
        }

        $rules = [];
        $messages = [];
        foreach ($dirtyIndexes as $i) {
            $row = $this->users[$i];
            $rules["users.{$i}.name"] = 'nullable|string|max:255';
            $rules["users.{$i}.email"] = 'required|email|unique:users,email,'.$row['id'];
            $rules["users.{$i}.is_active"] = 'nullable|boolean';
            if (($row['password'] ?? '') !== '') {
                $rules["users.{$i}.password"] = ['required', 'string', Password::min(10)->letters()->mixedCase()->numbers()];
            }

            $messages["users.{$i}.email.required"] = 'L\'email è obbligatoria';
            $messages["users.{$i}.email.email"] = 'Inserisci un indirizzo email valido';
            $messages["users.{$i}.email.unique"] = 'Questa email è già in uso';
            $messages["users.{$i}.password.min"] = 'La password deve avere almeno 10 caratteri con lettere maiuscole, minuscole e numeri';
        }

        $this->validate($rules, $messages);

        foreach ($dirtyIndexes as $i) {
            $row = $this->users[$i];
            $target = $interface->find($row['id']);
            $this->ensureTargetAccessible($target);

            $data = [
                'name' => $row['name'],
                'email' => $row['email'],
                'is_active' => (int) $row['is_active'],
            ];
            if (($row['password'] ?? '') !== '') {
                $data['password'] = Hash::make($row['password']);
            }
            $interface->edit($target, $data);
        }

        $this->loadUsers();
        $this->notify('success', 'Account aggiornati con successo');
    }

    public function deleteUser(int $id, UserInterface $interface): void
    {
        $this->authorizeManage();

        $target = $interface->find($id);
        $this->ensureTargetAccessible($target);

        $interface->remove($id);
        $this->loadUsers();
        $this->notify('success', 'Account eliminato');
    }

    public function resetNewUser(): void
    {
        $this->newUser = [
            'name' => '',
            'email' => '',
            'password' => '',
            'role' => 'partner-collaboratore',
            'is_active' => 1,
        ];
        $this->resetErrorBag();
    }

    private function loadUsers(): void
    {
        $users = $this->partner->users()->with('roles')->get();
        $this->users = $users->map(function (User $u) {
            $role = $u->roles->pluck('name')->first() ?? 'partner-collaboratore';

            return [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'password' => '',
                'role' => $role,
                'is_active' => (int) $u->is_active,
                'is_owner' => $role === 'partner-admin',
            ];
        })->toArray();

        $this->original = array_map(fn ($r) => [
            'id' => $r['id'],
            'name' => $r['name'],
            'email' => $r['email'],
            'role' => $r['role'],
            'is_active' => $r['is_active'],
        ], $this->users);
    }

    private function authorizeManage(): void
    {
        $current = Auth::user();
        abort_unless($current?->can('users.manage'), 403);
        if ($current->isPartnerUser() && (int) $current->partner_id !== (int) $this->partner->id) {
            abort(403);
        }
    }

    private function ensureTargetAccessible(User $target): void
    {
        $current = Auth::user();
        if ((int) $target->partner_id !== (int) $this->partner->id) {
            abort(403);
        }
        if ($target->hasRole('miticko-admin') && ! $current->can('users.manage-miticko')) {
            abort(403, 'Non puoi modificare un utente Miticko Admin');
        }
    }

    private function notify(string $type, string $message): void
    {
        $this->dispatch('partner-users-notify', type: $type, message: $message);
    }

    public function render(): View
    {
        return view('livewire.partner-users');
    }
}
