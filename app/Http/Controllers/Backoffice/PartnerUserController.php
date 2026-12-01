<?php

namespace App\Http\Controllers\Backoffice;

use App\Interfaces\UserInterface;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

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
            abort_unless(Auth::user()?->can('users.manage'), 403);

            $request->validate([
                'name' => 'nullable|string|max:255',
                'email' => 'required|email|unique:users,email',
                'password' => 'required|string|min:8',
                'role' => ['required', 'string', Rule::in(['partner-admin', 'partner-collaboratore'])],
                'is_active' => 'nullable|boolean',
            ], [
                'email.required' => 'L\'email è obbligatoria',
                'email.email' => 'Inserisci un indirizzo email valido',
                'email.unique' => 'Questa email è già in uso',
                'password.required' => 'La password è obbligatoria',
                'password.min' => 'La password deve avere almeno 8 caratteri',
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
            abort_unless(Auth::user()?->can('users.manage'), 403);

            $request->validate([
                'name' => 'nullable|string|max:255',
                'email' => 'required|email|unique:users,email,'.$userId,
                'password' => 'nullable|string|min:8',
                'is_active' => 'nullable|boolean',
            ], [
                'email.required' => 'L\'email è obbligatoria',
                'email.email' => 'Inserisci un indirizzo email valido',
                'email.unique' => 'Questa email è già in uso',
                'password.min' => 'La password deve avere almeno 8 caratteri',
            ]);

            $user = $this->interface->find($userId);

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
            abort_unless(Auth::user()?->can('users.manage'), 403);

            $this->interface->remove($userId);

            return $this->success();
        } catch (\Exception $e) {
            return $this->exception($e);
        }
    }
}
