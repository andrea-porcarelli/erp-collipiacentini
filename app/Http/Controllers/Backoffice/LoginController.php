<?php

namespace App\Http\Controllers\Backoffice;

use App\Http\Controllers\Backoffice\Requests\ChangePasswordRequest;
use App\Http\Controllers\Backoffice\Requests\LoginRequest;
use App\Http\Controllers\Controller;
use App\Interfaces\UserInterface;
use App\Models\User;
use App\Services\TwoFactorService;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Session;
use Illuminate\View\View;

class LoginController extends Controller
{
    protected UserInterface $user;

    public function __construct(UserInterface $user, private TwoFactorService $twoFactor)
    {
        $this->user = $user;
    }

    public function index(): View
    {
        return view('backoffice.login');
    }

    public function login(LoginRequest $request): JsonResponse
    {
        try {
            $credentials = $request->only(['email', 'password']);
            if (! Auth::validate($credentials)) {
                return response()->json(['message' => 'I dati inseriti sono errati'], 422);
            }
            /** @var User $user */
            $user = Auth::getProvider()->retrieveByCredentials($credentials);

            // Se l'utente ha 2FA attiva, non lo loggo direttamente: salvo l'id
            // in sessione e lo mando alla challenge. L'autenticazione vera
            // avviene solo dopo verifica codice TOTP (vedi TwoFactorController::challenge).
            // Eccezione: se il browser ha un cookie di "dispositivo fidato"
            // ancora valido per questo utente, saltiamo la challenge.
            if ($user->hasTwoFactorEnabled()) {
                $trustedToken = $request->cookie(TwoFactorService::TRUSTED_DEVICE_COOKIE);
                if ($trustedToken && $this->twoFactor->isDeviceTrusted($user, $trustedToken)) {
                    Auth::login($user);
                    $request->session()->regenerate();

                    return response()->json(['response' => 'ok', 'url' => redirect()->getIntendedUrl() ?? '/index']);
                }

                Session::put('two_factor:login.id', $user->id);

                return response()->json([
                    'response' => 'ok',
                    'url' => route('two-factor.challenge'),
                ]);
            }

            Auth::login($user);

            return response()->json(['response' => 'ok', 'url' => redirect()->getIntendedUrl() ?? '/index']);
        } catch (Exception $e) {
            return $this->exception($e, $request);
        }
    }

    public function logout(Request $request): JsonResponse|RedirectResponse
    {
        Session::flush();
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($request->expectsJson()) {
            return response()->json(['response' => 'ok']);
        }

        return redirect()->route('login');
    }

    public function change_password(): View
    {
        return view('backoffice.change-password');
    }

    public function reset_password(ChangePasswordRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = Auth::user();

        $user->update([
            'password' => Hash::make($request->input('password')),
            'must_change_password' => false,
        ]);

        return response()->json([
            'response' => 'ok',
            'url' => session()->pull('url.intended') ?? route('dashboard'),
        ]);
    }
}
