<?php

namespace App\Services\Invoicing;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Risolve un'aliquota IVA interna (float es. 22.0 / 10.0 / 4.0, oppure codice natura
 * "N1".."N6.9") sull'ID del vat_type configurato nella company Fatture in Cloud.
 *
 * I vat_type si leggono con GET /c/{company}/info/vat_types una volta sola e si cachano
 * per 24 ore (sono amministrati da FIC e cambiano raramente). In caso di miss nella cache
 * o di errore HTTP, resolve() ritorna null e il chiamante lascerà la riga senza `vat`:
 * FIC in bozza accetterà comunque la fattura, l'admin la correggerà prima dell'invio SdI.
 */
class FicVatMapper
{
    private const CACHE_KEY_PREFIX = 'fic_vat_types';

    private const CACHE_TTL_SECONDS = 86400;

    public function __construct(
        private ?string $accessToken,
        private ?int $companyId,
        private string $apiBase,
    ) {}

    public function isConfigured(): bool
    {
        return ! empty($this->accessToken) && ! empty($this->companyId);
    }

    /**
     * Ritorna la tabella vat_types della company, cachata per 24h.
     * Shape per entry (semplificata): { id:int, value:float, description:string, e_invoice:bool, ei_type:string|null, notes:string|null, editable:bool }.
     *
     * @return array<int,array<string,mixed>>
     */
    public function list(): array
    {
        if (! $this->isConfigured()) {
            return [];
        }

        return Cache::remember(
            self::CACHE_KEY_PREFIX.":{$this->companyId}",
            self::CACHE_TTL_SECONDS,
            function (): array {
                try {
                    $response = Http::withToken($this->accessToken)
                        ->acceptJson()
                        ->timeout(15)
                        ->get("{$this->apiBase}/c/{$this->companyId}/info/vat_types");

                    if ($response->failed()) {
                        Log::warning('FIC vat_types fetch failed', [
                            'status' => $response->status(),
                            'body' => $response->body(),
                        ]);

                        return [];
                    }

                    return (array) ($response->json('data') ?? []);
                } catch (\Throwable $e) {
                    Log::warning('FIC vat_types fetch exception', ['exception' => $e->getMessage()]);

                    return [];
                }
            }
        );
    }

    /**
     * Mappa un'aliquota interna all'entry FIC corrispondente.
     * - float  → cerca per `value` esatta (tolleranza 0.001) e `ei_type` vuoto (aliquota imponibile).
     * - string "N..." → cerca per `ei_type` uguale (case-insensitive).
     *
     * Nota: la risposta di `GET /info/vat_types` di FIC NON include `ei_type` per tutte le company
     * (dipende da come sono configurate le aliquote della fatturazione elettronica). Se la natura
     * non trova un match, questo metodo ritorna null e il chiamante omette `vat` dalla riga: FIC
     * applicherà il default company (tipicamente 22%) e l'admin dovrà correggere l'aliquota
     * direttamente nella bozza su Fatture in Cloud prima di trasmetterla allo SdI.
     *
     * @return array<string,mixed>|null
     */
    public function resolve(float|string|null $vat): ?array
    {
        if ($vat === null || $vat === '') {
            return null;
        }

        $types = $this->list();
        if (empty($types)) {
            return null;
        }

        if (is_string($vat) && preg_match('/^N/i', $vat)) {
            $nature = strtoupper($vat);
            foreach ($types as $t) {
                if (strtoupper((string) ($t['ei_type'] ?? '')) === $nature) {
                    return $t;
                }
            }

            return null;
        }

        $target = (float) $vat;
        foreach ($types as $t) {
            $value = (float) ($t['value'] ?? -1);
            $eiType = (string) ($t['ei_type'] ?? '');
            if (abs($value - $target) < 0.001 && $eiType === '') {
                return $t;
            }
        }

        return null;
    }

    public function flush(): void
    {
        if ($this->companyId) {
            Cache::forget(self::CACHE_KEY_PREFIX.":{$this->companyId}");
        }
    }
}
