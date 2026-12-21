<?php

namespace App\Http\Controllers\Backoffice;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\TwoFactorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Session;
use Illuminate\View\View;

class TwoFactorController extends Controller
{
    private const SETUP_SECRET_KEY = 'two_factor:setup_secret';

    private const PENDING_LOGIN_KEY = 'two_factor:login.id';

    public function __construct(private TwoFactorService $service) {}

    public function setup(): View
    {
        /** @var User $user */
        $user = Auth::user();

        // Riuso lo stesso secret di sessione se l'utente ricarica la pagina
        // senza aver ancora confermato (evita di generarne uno nuovo e
        // invalidare il QR appena scansionato).
        $secret = Session::get(self::SETUP_SECRET_KEY);
        if (! $secret) {
            $secret = $this->service->generateSecret();
            Session::put(self::SETUP_SECRET_KEY, $secret);
        }

        return view('backoffice.two-factor.setup', [
            'secret' => $secret,
            'qrSvg' => $this->service->qrCodeSvg($user, $secret),
            'enforced' => $user->two_factor_enforced,
        ]);
    }

    public function enable(Request $request): JsonResponse
    {
        $request->validate([
            'code' => ['required', 'string', 'regex:/^\d{6}$/'],
        ], [
            'code.required' => 'Inserisci il codice generato dall\'app.',
            'code.regex' => 'Il codice deve essere di 6 cifre numeriche.',
        ]);

        $secret = Session::get(self::SETUP_SECRET_KEY);
        if (! $secret) {
            return response()->json(['message' => 'Sessione di setup scaduta. Ricarica la pagina.'], 422);
        }

        if (! $this->service->verify($secret, $request->input('code'))) {
            return response()->json(['message' => 'Codice non valido. Verifica l\'orologio del dispositivo e riprova.'], 422);
        }

        /** @var User $user */
        $user = Auth::user();
        $recoveryCodes = $this->service->generateRecoveryCodes();

        $user->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_recovery_codes' => $recoveryCodes,
            'two_factor_confirmed_at' => now(),
        ])->save();

        Session::forget(self::SETUP_SECRET_KEY);
        Session::put('two_factor:recovery_codes', $recoveryCodes);

        return response()->json([
            'response' => 'ok',
            'url' => route('two-factor.recovery-codes'),
        ]);
    }

    public function recoveryCodes(): View|RedirectResponse
    {
        $codes = Session::pull('two_factor:recovery_codes');

        if (! $codes) {
            return redirect()->route('dashboard');
        }

        return view('backoffice.two-factor.recovery-codes', ['codes' => $codes]);
    }

    public function disable(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = Auth::user();

        $request->validate([
            'current_password' => ['required', 'string'],
        ], [
            'current_password.required' => 'Inserisci la password attuale per disattivare la 2FA.',
        ]);

        if (! Hash::check($request->input('current_password'), $user->password)) {
            return response()->json(['message' => 'Password non corretta.'], 422);
        }

        if ($user->two_factor_enforced) {
            return response()->json([
                'message' => 'La verifica in due passaggi è obbligatoria per il tuo ruolo e non può essere disattivata.',
            ], 403);
        }

        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ])->save();

        $this->service->revokeTrustedDevices($user);

        return response()->json(['response' => 'ok']);
    }

    /**
     * Pagina mostrata dopo il login quando l'utente ha 2FA attiva: chiede
     * il codice a 6 cifre (oppure un recovery code di 10).
     */
    public function challengeView(): View|RedirectResponse
    {
        if (! Session::has(self::PENDING_LOGIN_KEY)) {
            return redirect()->route('login');
        }

        return view('backoffice.two-factor.challenge');
    }

    public function challenge(Request $request): JsonResponse
    {
        $request->validate([
            'code' => ['nullable', 'string', 'regex:/^\d{6}$/'],
            'recovery_code' => ['nullable', 'string', 'min:6', 'max:32'],
            'remember_device' => ['nullable', 'boolean'],
        ], [
            'code.regex' => 'Il codice deve essere di 6 cifre.',
        ]);

        if (! $request->filled('code') && ! $request->filled('recovery_code')) {
            return response()->json(['message' => 'Inserisci un codice.'], 422);
        }

        $userId = Session::get(self::PENDING_LOGIN_KEY);
        if (! $userId) {
            return response()->json(['message' => 'Sessione scaduta. Rifai login.', 'url' => route('login')], 422);
        }

        /** @var User|null $user */
        $user = User::find($userId);
        if (! $user || ! $user->hasTwoFactorEnabled()) {
            Session::forget(self::PENDING_LOGIN_KEY);

            return response()->json(['message' => 'Utente non valido.', 'url' => route('login')], 422);
        }

        $ok = false;

        if ($request->filled('code')) {
            $ok = $this->service->verify($user->two_factor_secret, $request->input('code'));
        } elseif ($request->filled('recovery_code')) {
            $ok = $this->service->consumeRecoveryCode($user, $request->input('recovery_code'));
        }

        if (! $ok) {
            return response()->json(['message' => 'Codice non valido.'], 422);
        }

        Session::forget(self::PENDING_LOGIN_KEY);
        Auth::login($user);
        $request->session()->regenerate();

        $response = response()->json([
            'response' => 'ok',
            'url' => Session::pull('url.intended') ?? route('dashboard'),
        ]);

        if ($request->boolean('remember_device')) {
            $token = $this->service->trustDevice($user, $request);
            $response->cookie(
                TwoFactorService::TRUSTED_DEVICE_COOKIE,
                $token,
                60 * 24 * TwoFactorService::TRUSTED_DEVICE_DAYS,
                '/',
                null,
                $request->isSecure(),
                true,
                false,
                'Lax',
            );
        }

        return $response;
    }

    /**
     * Admin reset 2FA di un altro utente: azzera il setup, lasciando
     * `two_factor_enforced` invariato. Al prossimo login l'utente dovrà
     * rifare l'enrollment.
     */
    public function adminReset(User $user): JsonResponse
    {
        $current = Auth::user();
        abort_unless($current?->hasRole('miticko-admin'), 403);

        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ])->save();

        $this->service->revokeTrustedDevices($user);

        return response()->json(['response' => 'ok']);
    }
}
