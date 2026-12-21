<?php

namespace App\Services;

use App\Models\TwoFactorTrustedDevice;
use App\Models\User;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

/**
 * Wrapper attorno a pragmarx/google2fa-laravel + bacon-qr-code per il flusso
 * 2FA custom del backoffice. Niente Fortify perché non ci serve il resto
 * del framework (registration/reset/email verification).
 */
class TwoFactorService
{
    public const TRUSTED_DEVICE_COOKIE = 'trusted_device_2fa';

    public const TRUSTED_DEVICE_DAYS = 15;

    public function __construct(private Google2FA $engine) {}

    public function generateSecret(): string
    {
        return $this->engine->generateSecretKey(32);
    }

    /**
     * QR code SVG inline da dare in pasto a <img src="data:image/svg+xml;base64,...">
     * o da renderizzare direttamente dentro un div.
     */
    public function qrCodeSvg(User $user, string $secret): string
    {
        $otpauthUrl = $this->engine->getQRCodeUrl(
            config('app.name', 'Miticko'),
            $user->email,
            $secret,
        );

        $renderer = new ImageRenderer(
            new RendererStyle(240, 1),
            new SvgImageBackEnd,
        );

        return (new Writer($renderer))->writeString($otpauthUrl);
    }

    public function verify(string $secret, string $code): bool
    {
        // window=2 tollera ±60s di clock skew fra server e authenticator app
        // (default della libreria è 1 ⇒ ±30s, troppo stretto se l'orologio del
        // server drifta o se l'utente digita lento ed il TOTP scade nel mezzo).
        return $this->engine->verifyKey($secret, $code, 2);
    }

    /**
     * Verifica se il codice è un recovery code valido. Se sì, consuma il
     * codice (lo rimuove dalla lista) e ritorna true.
     */
    public function consumeRecoveryCode(User $user, string $code): bool
    {
        $codes = $user->two_factor_recovery_codes ?? [];
        $normalized = strtoupper(trim($code));

        if (! in_array($normalized, $codes, true)) {
            return false;
        }

        $user->forceFill([
            'two_factor_recovery_codes' => array_values(array_diff($codes, [$normalized])),
        ])->save();

        return true;
    }

    /**
     * Genera 8 recovery codes a 10 char ciascuno. Da mostrare una tantum
     * all'utente, idealmente da stampare o salvare in password manager.
     */
    public function generateRecoveryCodes(int $count = 8): array
    {
        return collect(range(1, $count))
            ->map(fn () => strtoupper(Str::random(10)))
            ->all();
    }

    /**
     * Registra il dispositivo come fidato per 15 giorni. Il token in chiaro
     * finisce nel cookie HttpOnly del client; il DB tiene solo l'hash sha256
     * per evitare che un dump esponga token utilizzabili.
     */
    public function trustDevice(User $user, Request $request): string
    {
        $token = Str::random(64);

        TwoFactorTrustedDevice::create([
            'user_id' => $user->id,
            'token_hash' => hash('sha256', $token),
            'user_agent' => Str::limit((string) $request->userAgent(), 255, ''),
            'ip' => $request->ip(),
            'last_used_at' => now(),
            'expires_at' => now()->addDays(self::TRUSTED_DEVICE_DAYS),
        ]);

        return $token;
    }

    /**
     * Verifica un token ricevuto dal cookie: deve appartenere all'utente,
     * non essere scaduto. Se matcha aggiorna last_used_at e ritorna true.
     */
    public function isDeviceTrusted(User $user, string $token): bool
    {
        $device = TwoFactorTrustedDevice::query()
            ->where('user_id', $user->id)
            ->where('token_hash', hash('sha256', $token))
            ->where('expires_at', '>', now())
            ->first();

        if (! $device) {
            return false;
        }

        $device->forceFill(['last_used_at' => now()])->save();

        return true;
    }

    public function revokeTrustedDevices(User $user): void
    {
        TwoFactorTrustedDevice::where('user_id', $user->id)->delete();
    }
}
