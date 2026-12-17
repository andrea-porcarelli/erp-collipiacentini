<?php

namespace App\Services;

use App\Models\User;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

/**
 * Wrapper attorno a pragmarx/google2fa-laravel + bacon-qr-code per il flusso
 * 2FA custom del backoffice. Niente Fortify perché non ci serve il resto
 * del framework (registration/reset/email verification).
 */
class TwoFactorService
{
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
        return $this->engine->verifyKey($secret, $code);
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
}
