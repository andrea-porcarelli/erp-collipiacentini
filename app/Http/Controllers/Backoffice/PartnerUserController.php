<?php

namespace App\Http\Controllers\Backoffice;

use App\Interfaces\UserInterface;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class PartnerUserController extends CrudController
{
    public UserInterface $interface;

    public string $path = 'users';

    public function __construct(UserInterface $interface)
    {
        $this->interface = $interface;
    }

    public function store(Request $request, int $partnerId): JsonResponse
    {
        try {
            $current = Auth::user();
            abort_unless($current?->can('users.manage'), 403);
            $this->ensurePartnerScope($current, $partnerId);

            $request->validate([
                'name' => 'nullable|string|max:255',
                'email' => 'required|email|unique:users,email',
                'password' => ['required', 'string', Password::min(10)->letters()->mixedCase()->numbers()],
                'role' => ['required', 'string', Rule::in(['partner-admin', 'partner-collaboratore'])],
                'is_active' => 'nullable|boolean',
            ], [
                'email.required' => 'L\'email è obbligatoria',
                'email.email' => 'Inserisci un indirizzo email valido',
                'email.unique' => 'Questa email è già in uso',
                'password.required' => 'La password è obbligatoria',
                'password.min' => 'La password deve avere almeno 10 caratteri con lettere maiuscole, minuscole e numeri',
                'role.required' => 'Il ruolo è obbligatorio',
                'role.in' => 'Ruolo non consentito per utente partner',
            ]);

            /** @var User $user */
            $user = $this->interface->store([
                'name' => $request->input('name'),
                'email' => $request->input('email'),
                'password' => $request->input('password'),
                'is_active' => (int) $request->input('is_active', 1),
                'partner_id' => $partnerId,
            ]);
            $user->syncRoles([$request->input('role')]);

            return $this->success([
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $request->input('role'),
                'is_active' => (int) $user->is_active,
            ]);
        } catch (\Exception $e) {
            return $this->exception($e, $request);
        }
    }

    public function update(Request $request, int $partnerId, int $userId): JsonResponse
    {
        try {
            $current = Auth::user();
            abort_unless($current?->can('users.manage'), 403);
            $this->ensurePartnerScope($current, $partnerId);

            $request->validate([
                'name' => 'nullable|string|max:255',
                'email' => 'required|email|unique:users,email,'.$userId,
                'password' => ['nullable', 'string', Password::min(10)->letters()->mixedCase()->numbers()],
                'is_active' => 'nullable|boolean',
            ], [
                'email.required' => 'L\'email è obbligatoria',
                'email.email' => 'Inserisci un indirizzo email valido',
                'email.unique' => 'Questa email è già in uso',
                'password.min' => 'La password deve avere almeno 10 caratteri con lettere maiuscole, minuscole e numeri',
            ]);

            $user = $this->interface->find($userId);
            $this->ensureTargetAccessible($current, $user, $partnerId);

            $data = [
                'name' => $request->input('name'),
                'email' => $request->input('email'),
            ];

            if ($request->has('is_active')) {
                $data['is_active'] = (int) $request->input('is_active');
            }

            if ($request->filled('password')) {
                $data['password'] = Hash::make($request->input('password'));
            }

            $this->interface->edit($user, $data);

            return $this->success();
        } catch (\Exception $e) {
            return $this->exception($e, $request);
        }
    }

    public function destroy(int $partnerId, int $userId): JsonResponse
    {
        try {
            $current = Auth::user();
            abort_unless($current?->can('users.manage'), 403);
            $this->ensurePartnerScope($current, $partnerId);

            $user = $this->interface->find($userId);
            $this->ensureTargetAccessible($current, $user, $partnerId);

            $this->interface->remove($userId);

            return $this->success();
        } catch (\Exception $e) {
            return $this->exception($e);
        }
    }

    /**
     * Un partner-user può operare solo sul proprio partner_id; un utente Miticko
     * può passare qualunque $partnerId esistente.
     */
    private function ensurePartnerScope(User $current, int $partnerId): void
    {
        if ($current->isPartnerUser() && (int) $current->partner_id !== $partnerId) {
            abort(403);
        }
    }

    /**
     * Il target deve appartenere al $partnerId dell'URL e non deve essere un
     * miticko-admin (quelli si gestiscono da UserController con il permesso
     * `users.manage-miticko`).
     */
    private function ensureTargetAccessible(User $current, User $target, int $partnerId): void
    {
        if ((int) $target->partner_id !== $partnerId) {
            abort(403);
        }

        if ($target->hasRole('miticko-admin') && ! $current->can('users.manage-miticko')) {
            abort(403, 'Non puoi modificare un utente Miticko Admin');
        }
    }
}
