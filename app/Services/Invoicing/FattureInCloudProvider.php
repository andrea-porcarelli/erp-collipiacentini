<?php

namespace App\Services\Invoicing;

use App\Contracts\InvoiceProvider;
use App\Models\Invoice;
use App\Models\InvoiceLog;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Adapter Fatture in Cloud (API v2). Crea la fattura su FIC come BOZZA di fattura elettronica:
 * l'invio al Sistema di Interscambio NON viene effettuato automaticamente — l'admin apre la
 * bozza su Fatture in Cloud (link `web_url` esposto in UI), fa le verifiche necessarie e
 * conferma l'invio da lì.
 *
 * Docs: https://developers.fattureincloud.it/reference
 *
 * Env richieste (config/services.php → fatture_in_cloud):
 *   FIC_ACCESS_TOKEN — token personale long-lived per la company
 *   FIC_COMPANY_ID   — id della company Miticko su Fatture in Cloud
 *   FIC_API_BASE     — default https://api-v2.fattureincloud.it (override per sandbox)
 */
class FattureInCloudProvider implements InvoiceProvider
{
    public function __construct(
        private ?string $accessToken,
        private ?int $companyId,
        private string $apiBase,
        private FicVatMapper $vatMapper,
        private ?int $paymentAccountId = null,
        private string $eiPaymentMethod = 'MP08',
    ) {}

    public function name(): string
    {
        return 'fatture_in_cloud';
    }

    public function isConfigured(): bool
    {
        return ! empty($this->accessToken) && ! empty($this->companyId);
    }

    public function send(Invoice $invoice): Invoice
    {
        if (! $this->isConfigured()) {
            $invoice->update([
                'status' => Invoice::STATUS_ERROR,
                'provider' => $this->name(),
                'provider_error' => 'FIC access token o company id mancanti.',
            ]);
            $this->writeLog($invoice, null, null, null, 'FIC access token o company id mancanti.');

            return $invoice;
        }

        $payload = null;
        try {
            $payload = $this->buildPayload($invoice);

            $response = Http::withToken($this->accessToken)
                ->acceptJson()
                ->asJson()
                ->timeout(30)
                // Retry solo su errori transienti (429/5xx/timeout): 2 tentativi con 500ms di pausa.
                ->retry(2, 500, function ($exception, $request) {
                    if ($exception instanceof \Illuminate\Http\Client\ConnectionException) {
                        return true;
                    }
                    if ($exception instanceof \Illuminate\Http\Client\RequestException) {
                        $status = $exception->response?->status() ?? 0;

                        return $status === 429 || $status >= 500;
                    }

                    return false;
                }, throw: false)
                ->post("{$this->apiBase}/c/{$this->companyId}/issued_documents", $payload);

            if ($response->failed()) {
                $invoice->update([
                    'status' => Invoice::STATUS_ERROR,
                    'provider' => $this->name(),
                    'provider_error' => sprintf('FIC HTTP %d: %s', $response->status(), $response->body()),
                    'provider_payload' => json_encode($payload),
                ]);
                $this->writeLog($invoice, $payload, $response->status(), $response->body(), null);

                return $invoice;
            }

            $data = $response->json('data') ?? [];

            $invoice->update([
                // STATUS_SENT = "trasmessa a FIC come bozza"; l'invio allo SdI va confermato
                // manualmente dall'admin dall'interfaccia Fatture in Cloud (ei_status iniziale
                // sarà "not_sent"). Il campo provider_uuid tiene traccia dell'ei_status FIC.
                'status' => Invoice::STATUS_SENT,
                'provider' => $this->name(),
                'provider_id' => (string) ($data['id'] ?? ''),
                'provider_uuid' => (string) ($data['ei_data']['ei_status'] ?? $data['ei_status'] ?? 'not_sent'),
                'provider_error' => null,
                'provider_payload' => json_encode($payload),
                'number' => $data['number'] ?? $invoice->number,
            ]);
            $this->writeLog($invoice, $payload, $response->status(), $response->body(), null);
        } catch (\Throwable $e) {
            Log::error('FattureInCloud send failed', ['invoice_id' => $invoice->id, 'exception' => $e]);
            $invoice->update([
                'status' => Invoice::STATUS_ERROR,
                'provider' => $this->name(),
                'provider_error' => $e->getMessage(),
            ]);
            $this->writeLog($invoice, $payload, null, null, $e->getMessage());
        }

        return $invoice;
    }

    /**
     * Persiste un InvoiceLog con snapshot immutabile del tentativo appena fatto.
     * Il campo `attempt` viene incrementato in base al numero di log già presenti per
     * la invoice (coerenza garantita dalla transazione del chiamante).
     */
    private function writeLog(Invoice $invoice, ?array $payload, ?int $status, ?string $body, ?string $error): void
    {
        $attempt = InvoiceLog::where('invoice_id', $invoice->id)->max('attempt') ?? 0;

        InvoiceLog::create([
            'invoice_id' => $invoice->id,
            'attempt' => $attempt + 1,
            'provider' => $this->name(),
            'request_payload' => $payload,
            'response_status' => $status,
            'response_body' => $this->decodeResponseBody($body),
            'error_message' => $error,
            'user_id' => Auth::id(),
            'created_at' => now(),
        ]);
    }

    /**
     * La risposta può essere JSON (shape FIC) oppure testo libero su errori generici:
     * provo a decodificare come JSON e, se fallisce, incapsulo il testo in `['raw' => …]`
     * così il cast `array` sul model non va in errore.
     */
    private function decodeResponseBody(?string $body): ?array
    {
        if ($body === null || $body === '') {
            return null;
        }
        $decoded = json_decode($body, true);
        if (is_array($decoded)) {
            return $decoded;
        }

        return ['raw' => $body];
    }

    /**
     * Costruisce il payload `POST /issued_documents` per una fattura elettronica in bozza.
     * Note di design:
     *  - `type: 'invoice'` → fattura di vendita (TD01).
     *  - `date` esplicita dalla `emitted_at` dell'ordine, così la bozza non prende "oggi".
     *  - `e_invoice: true` dichiara che è una FE; FIC la salverà in "da inviare". Non chiamiamo
     *    l'endpoint `/e_invoice/send` → la fattura resta in bozza, visibile e modificabile su FIC.
     *  - `payments_list`: se l'ordine Stripe è già pagato, la riga pagamento viene marcata `paid`
     *    con paid_date = emessa, altrimenti `not_paid` con scadenza a 0 giorni.
     *  - `items_list[].vat`: risolto via FicVatMapper (aliquota numerica o natura N1..N6.9);
     *    se manca il mapping la riga va senza `vat` → FIC applica il default company.
     */
    private function buildPayload(Invoice $invoice): array
    {
        $order = $invoice->order;
        $date = ($invoice->emitted_at ?? now())->format('Y-m-d');
        $isPaid = $order && ! empty($order->paid_at);

        // `unit_amount` nelle Invoice è il prezzo LORDO (IVA inclusa) che il cliente ha pagato
        // su Stripe: passiamo `gross_price` così FIC ricalcola il netto a partire dal lordo
        // con l'aliquota IVA. Usando `net_price` FIC applicherebbe IVA sopra e sballa il totale,
        // disallineando amount_gross dalla somma dei payments (che è il lordo pagato).
        $items = collect($invoice->lines ?? [])
            ->map(function (array $line) {
                $vat = $this->vatMapper->resolve($line['vat_rate'] ?? null);

                $entry = [
                    'name' => (string) ($line['label'] ?? 'Voce'),
                    'qty' => (float) ($line['quantity'] ?? 1),
                    'gross_price' => (float) ($line['unit_amount'] ?? 0),
                ];
                if (! empty($line['code'])) {
                    $entry['category'] = (string) $line['code'];
                }
                if ($vat) {
                    $entry['vat'] = ['id' => (int) $vat['id']];
                }

                return $entry;
            })
            ->values()
            ->toArray();

        // FIC pretende `payment_account.id` quando lo status è "paid". Se non abbiamo
        // configurato un conto di saldo, downgradiamo la riga a "not_paid" per evitare
        // il 422: l'admin segnerà il pagamento manualmente dalla bozza su FIC.
        $canMarkPaid = $isPaid && ! empty($this->paymentAccountId);
        $payment = [
            'amount' => (float) $invoice->total,
            'due_date' => $date,
            'paid_date' => $canMarkPaid ? $date : null,
            'status' => $canMarkPaid ? 'paid' : 'not_paid',
        ];
        if ($canMarkPaid) {
            $payment['payment_account'] = ['id' => (int) $this->paymentAccountId];
        }
        $payments = [$payment];

        return [
            'data' => [
                'type' => 'invoice',
                'entity' => [
                    'name' => (string) ($invoice->recipient_name ?? ''),
                    'vat_number' => (string) ($invoice->recipient_vat_number ?? ''),
                    'tax_code' => (string) ($invoice->recipient_tax_code ?? ''),
                    'address_street' => (string) ($invoice->recipient_address ?? ''),
                    'address_postal_code' => (string) ($invoice->recipient_postal_code ?? ''),
                    'address_city' => (string) ($invoice->recipient_city ?? ''),
                    'address_province' => (string) ($invoice->recipient_province ?? ''),
                    'country_iso' => (string) ($invoice->recipient_country ?? 'IT'),
                    'email' => (string) ($invoice->recipient_email ?? ''),
                    'certified_email' => (string) ($invoice->recipient_pec ?? ''),
                    'ei_code' => (string) ($invoice->recipient_sdi_code ?? ''),
                ],
                'date' => $date,
                'subject' => $this->buildSubject($invoice),
                'visible_subject' => $this->buildVisibleSubject($invoice),
                'notes' => (string) ($invoice->description ?? ''),
                'currency' => ['id' => $invoice->currency ?? 'EUR'],
                // Modalità "prezzi lordi": richiesta da FIC per poter passare `gross_price`
                // nelle items_list (i nostri unit_amount sono IVA inclusa). Senza questo flag
                // FIC pretende `net_price` e ricalcola il lordo applicando l'IVA.
                'use_gross_prices' => true,
                'items_list' => $items,
                'payments_list' => $payments,
                'e_invoice' => true,
                // FIC convalida ei_data.payment_method anche sulle bozze FE (è un campo
                // obbligatorio dell'XML SdI). MP08 = carta di credito per i pagamenti Stripe.
                'ei_data' => [
                    'payment_method' => $this->eiPaymentMethod,
                ],
            ],
        ];
    }

    /**
     * Oggetto interno della fattura (non stampato sul PDF): identifica la pratica lato backoffice.
     */
    private function buildSubject(Invoice $invoice): string
    {
        $parts = [];
        if ($invoice->order?->order_number) {
            $parts[] = 'Ordine #'.$invoice->order->order_number;
        }
        $parts[] = $invoice->recipient_type === Invoice::RECIPIENT_PARTNER ? 'Partner' : 'Cliente finale';

        return implode(' · ', $parts);
    }

    /**
     * Oggetto stampato sul PDF: visibile al destinatario.
     */
    private function buildVisibleSubject(Invoice $invoice): string
    {
        return $invoice->order?->order_number
            ? 'Ordine #'.$invoice->order->order_number
            : 'Fattura';
    }
}
