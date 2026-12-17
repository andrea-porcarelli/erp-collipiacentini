<?php

namespace App\Http\Controllers\Backoffice\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;

class StoreUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Auth::check();
    }

    public function rules(): array
    {
        $assignable = $this->assignableRoles();

        $rules = [
            'name' => ['required'],
            'email' => ['required', 'email', 'unique:users,email'],
            'password' => ['required', Password::min(10)->letters()->mixedCase()->numbers()],
            'role' => ['required', 'in:'.implode(',', $assignable)],
        ];

        if (in_array($this->get('role'), ['partner-admin', 'partner-collaboratore'], true)) {
            $rules['partner_id'] = ['required', 'exists:partners,id'];
        }

        return $rules;
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Il nome è obbligatorio',
            'email.required' => 'L\'email è obbligatoria',
            'email.email' => 'Inserisci un indirizzo email valido',
            'email.unique' => 'Questa email è già stata usata',
            'password.required' => 'La password è obbligatoria',
            'password.min' => 'La password deve avere almeno 10 caratteri con lettere maiuscole, minuscole e numeri',
            'role.required' => 'Il ruolo è obbligatorio',
            'role.in' => 'Ruolo non consentito',
            'partner_id.required' => 'Devi selezionare un partner',
        ];
    }

    /**
     * @return list<string>
     */
    private function assignableRoles(): array
    {
        $user = Auth::user();
        if (! $user) {
            return [];
        }

        if ($user->can('users.manage-miticko')) {
            return ['miticko-admin', 'miticko-collaboratore', 'partner-admin', 'partner-collaboratore'];
        }

        if ($user->isMiticko()) {
            return ['miticko-collaboratore', 'partner-admin', 'partner-collaboratore'];
        }

        if ($user->isPartnerUser()) {
            return ['partner-admin', 'partner-collaboratore'];
        }

        return [];
    }
}
