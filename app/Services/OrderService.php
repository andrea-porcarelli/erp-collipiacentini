<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Http\Middleware\CaptureAttribution;
use App\Mail\OrderConfirmationMail;
use App\Models\Cart;
use App\Models\Order;
use App\Models\OrderConsent;
use App\Models\OrderParticipant;
use App\Models\OrderProduct;
use App\Models\OrderProductItem;
use App\Models\Partner;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ProductVariantPrice;
use App\Notifications\NewOrderTelegramNotify;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;

class OrderService
{
    public function __construct(
        private ProductAvailabilityService $availabilityService,
        private OrderLogger $logger,
    ) {}

    /**
     * Create an order from the cart, transferring cart items to order_product_items.
     */
    public function createOrderFromCart(
        Cart $cart,
        ?string $stripePaymentIntentId = null,
        ?string $stripePaymentMethod = null
    ): Order {
        return DB::transaction(function () use ($cart, $stripePaymentIntentId, $stripePaymentMethod) {
            $cart->loadMissing(['partner', 'product.partner']);
            $ownerPartner = $cart->product?->partner ?? $cart->partner;
            $orderNumber = $this->generateOrderNumber($ownerPartner->partner_code);

            $order = Order::create(array_merge([
                'partner_id' => $ownerPartner->id,
                'order_number' => $orderNumber,
                'amount' => $cart->total,
                'order_status' => OrderStatus::PENDING,
                'stripe_payment_intent_id' => $stripePaymentIntentId,
                'stripe_payment_method' => $stripePaymentMethod,
                'name' => $cart->name,
                'surname' => $cart->surname,
                'email' => $cart->email,
                'customer_type' => $cart->customer_type,
                'prefix_phone' => $cart->prefix_phone,
                'phone' => $cart->phone,
                'address' => $cart->address,
                'city' => $cart->city,
                'zip_code' => $cart->zip_code,
                'country_id' => $cart->country_id,
                'fiscal_code' => $cart->fiscal_code,
                'vat_number' => $cart->vat_number,
                'sdi_pec' => $cart->sdi_pec,
                'birth_date' => $cart->birth_date,
                'privacy_accepted' => (bool) $cart->privacy_accepted,
                'newsletter' => (bool) $cart->newsletter,
            ], $this->attributionPayload()));

            $cart->loadMissing('items');
            $totalQuantity = $cart->items->sum('quantity');

            $orderProduct = OrderProduct::create([
                'order_id' => $order->id,
                'product_id' => $cart->product_id,
                'booking_date' => $cart->date,
                'booking_time' => $cart->time,
                'slot_type' => $cart->slot_type,
                'slot_id' => $cart->slot_id,
                'applied_price_variation_id' => $cart->applied_price_variation_id,
                'price' => $cart->total,
                'quantity' => $totalQuantity,
                'total' => $cart->total,
            ]);

            // Snapshot delle commissioni del partner proprietario del prodotto:
            // le condizioni economiche sono quelle di chi eroga il servizio,
            // non di chi lo rivende sul proprio dominio.
            $partner = $ownerPartner;
            $commissionSnapshot = (float) $cart->total > 0 && $partner ? $this->partnerCommissionSnapshot($partner) : [];

            $billingFlagsSnapshot = ($cart->product ?? Product::find($cart->product_id))?->defaultBillingFlags() ?? [];

            foreach ($cart->items as $item) {
                $vatSnap = $this->snapshotVatRate((int) $item->product_variant_id, (float) $item->unit_price, $partner);
                $opi = OrderProductItem::create([
                    'order_product_id' => $orderProduct->id,
                    'product_variant_id' => $item->product_variant_id,
                    'quantity' => $item->quantity,
                    'unit_price' => $item->unit_price,
                    'vat_rate' => $vatSnap['rate'],
                    'vat_nature' => $vatSnap['nature'],
                    ...$commissionSnapshot,
                    ...$billingFlagsSnapshot,
                ]);

                // Una riga participant per ogni biglietto, stato di default "Prenotato".
                for ($i = 0; $i < (int) $item->quantity; $i++) {
                    OrderParticipant::create([
                        'order_id' => $order->id,
                        'order_product_item_id' => $opi->id,
                        'status' => 'booked',
                    ]);
                }
            }

            $this->snapshotCartConsents($cart, $order);

            $this->logger->promoteCartLogs($cart, $order);
            $this->logger->logOrderCreated($order);
            $this->logger->endBatch();

            return $order;
        });
    }

    /**
     * Snapshot per-ordine dei consensi accettati nel carrello: una riga per
     * partner_consent_id (versione), immutabile una volta scritta. Il consenso
     * puntato può essere superseded in futuro senza intaccare questo record.
     */
    protected function snapshotCartConsents(Cart $cart, Order $order): void
    {
        $payload = $cart->consents_payload;
        if (! is_array($payload) || empty($payload)) {
            return;
        }

        foreach ($payload as $entry) {
            if (! is_array($entry) || empty($entry['partner_consent_id'])) {
                continue;
            }

            OrderConsent::create([
                'order_id' => $order->id,
                'partner_consent_id' => $entry['partner_consent_id'],
                'partner_id' => $cart->partner_id,
                'accepted' => (bool) ($entry['accepted'] ?? false),
                'subscribed_at' => $entry['subscribed_at'] ?? now(),
                'expires_at' => $entry['expires_at'] ?? null,
            ]);
        }
    }

    /**
     * Mark order as paid.
     */
    public function completeOrder(Order $order, ?string $paymentMethod = null): Order
    {
        $effectivePaymentMethod = $paymentMethod ?? $order->stripe_payment_method;

        $cardBrand = null;
        $cardLast4 = null;
        if ($effectivePaymentMethod) {
            try {
                $pm = app(StripePaymentService::class)->retrievePaymentMethod($effectivePaymentMethod);
                $cardBrand = $pm->card->brand ?? null;
                $cardLast4 = $pm->card->last4 ?? null;
            } catch (\Throwable $e) {
                report($e);
            }
        }

        // Transizione atomica: solo l'esecuzione che effettivamente sposta
        // l'ordine da non-PAID a PAID invia email e notifiche. Se una seconda
        // chiamata concorrente (webhook Stripe vs frontend confirm) arriva,
        // l'update ritorna 0 righe modificate e non ripete la notifica.
        $wasPaid = Order::where('id', $order->id)
            ->where('order_status', '!=', OrderStatus::PAID->value)
            ->update([
                'order_status' => OrderStatus::PAID->value,
                'paid_at' => now(),
                'stripe_payment_method' => $effectivePaymentMethod,
                'card_brand' => $cardBrand ?? $order->card_brand,
                'card_last4' => $cardLast4 ?? $order->card_last4,
                'payment_error' => null,
            ]) === 1;

        $order = $order->fresh();

        if ($wasPaid) {
            $this->logger->logOrderPaid($order);
            $this->sendConfirmationEmail($order);
            $this->notifyTelegramNewOrder($order);
        }

        return $order;
    }

    protected function notifyTelegramNewOrder(Order $order): void
    {
        try {
            $chatId = config('services.telegram.group_id');
            if (empty($chatId)) {
                return;
            }

            Notification::route('telegram', $chatId)
                ->notify(new NewOrderTelegramNotify($order));
        } catch (\Throwable $e) {
            report($e);
        }
    }

    protected function sendConfirmationEmail(Order $order): void
    {
        try {
            $order->loadMissing(['partner', 'country', 'orderProducts.product.category', 'orderProducts.items.variant']);
            if ($order->email) {
                Mail::to($order->email)->send(new OrderConfirmationMail($order));
                $this->logger->logEmailSent($order, $order->email);
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /**
     * Mark order as failed.
     */
    public function failOrder(Order $order, ?string $errorMessage = null): Order
    {
        $order->update([
            'order_status' => OrderStatus::FAILED,
            'payment_error' => $errorMessage,
        ]);

        $this->logger->logOrderFailed($order, $errorMessage);

        return $order->fresh();
    }

    /**
     * Find order by Stripe PaymentIntent ID.
     */
    public function findByPaymentIntent(string $paymentIntentId): ?Order
    {
        return Order::where('stripe_payment_intent_id', $paymentIntentId)->first();
    }

    /**
     * Restituisce i campi di attribuzione (utm_*, referrer, gclid, fbclid) da
     * inserire sull'ordine. Legge dalla sessione popolata da CaptureAttribution
     * e ripulisce dopo l'uso per non attribuire ordini successivi allo stesso
     * canale (l'attribuzione è per singola conversione, non per sessione persistente).
     */
    protected function attributionPayload(): array
    {
        if (! Session::isStarted() || ! Session::has(CaptureAttribution::SESSION_KEY)) {
            return [];
        }

        $data = Session::get(CaptureAttribution::SESSION_KEY, []);
        Session::forget(CaptureAttribution::SESSION_KEY);

        return array_intersect_key($data, array_flip([
            'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content',
            'referrer', 'gclid', 'fbclid',
        ]));
    }

    protected function generateOrderNumber(string $partnerCode): string
    {
        $prefix = 'ORD';
        $date = now()->format('Ymd');
        $random = strtoupper(Str::random(4));

        return "{$prefix}-{$partnerCode}-{$date}-{$random}";
    }

    /**
     * Crea un ordine manualmente dal backoffice, senza Cart né Stripe.
     *
     * $payload:
     *   - partner_id: int
     *   - product_id: int
     *   - date: 'Y-m-d'
     *   - time: 'H:i'
     *   - items: [ ['variant_id' => int, 'quantity' => int], ... ]
     *   - customer: [
     *         'id' => ?int, 'name', 'surname', 'email', 'phone', 'prefix_phone',
     *         'address', 'city', 'zip_code', 'fiscal_code'
     *     ]
     *   - order_status: 'pending' | 'paid'
     *   - send_email: bool
     *
     * L'operatore ha già visto il prezzo calcolato lato server: qui ricalcoliamo
     * comunque per evitare che dati manomessi lato client alterino l'importo.
     */
    public function createOrderManually(array $payload): Order
    {
        $partner = Partner::findOrFail($payload['partner_id']);
        $product = Product::with(['variants.prices', 'partner'])->findOrFail($payload['product_id']);

        if ($product->partner_id !== $partner->id) {
            throw new \InvalidArgumentException('Il prodotto selezionato non appartiene al partner scelto');
        }

        if ($this->availabilityService->isDateClosed($product, $payload['date'])) {
            throw new \InvalidArgumentException('Il prodotto non è disponibile in questa data');
        }

        $slot = $this->availabilityService->getSlot($product, $payload['date'], $payload['time']);
        if (! $slot) {
            throw new \InvalidArgumentException('Orario non disponibile per questa data');
        }

        $totalQuantity = collect($payload['items'])->sum('quantity');
        if (! is_null($slot['availability']) && $slot['availability'] < $totalQuantity) {
            throw new \InvalidArgumentException('Disponibilità insufficiente per l\'orario selezionato');
        }

        if ($product->max_tickets_per_session && $totalQuantity > $product->max_tickets_per_session) {
            throw new \InvalidArgumentException(sprintf(
                'Puoi registrare al massimo %d biglietti per prenotazione',
                $product->max_tickets_per_session
            ));
        }

        $variation = $this->availabilityService->getApplicablePriceVariation($product, $payload['date']);
        $variantMap = $product->variants->keyBy('id');

        $itemsResolved = [];
        $total = 0;
        foreach ($payload['items'] as $item) {
            $variant = $variantMap->get($item['variant_id']);
            if (! $variant) {
                throw new \InvalidArgumentException('Variante non trovata');
            }
            $unitPrice = $this->availabilityService->applyPriceVariation((float) $variant->full_price, $variation);
            $unitPrice += $partner->resolvePresaleCommission($unitPrice) ?? 0;
            $itemsResolved[] = [
                'variant_id' => $variant->id,
                'quantity' => (int) $item['quantity'],
                'unit_price' => $unitPrice,
            ];
            $total += $unitPrice * (int) $item['quantity'];
        }
        $total = round($total, 2);

        return DB::transaction(function () use ($partner, $product, $payload, $itemsResolved, $total, $variation, $slot, $totalQuantity) {
            $customerData = $this->normalizeManualCustomerData($payload['customer'] ?? []);

            $orderStatus = OrderStatus::from($payload['order_status']);
            $orderNumber = $this->generateOrderNumber($partner->partner_code);

            $order = Order::create(array_merge([
                'partner_id' => $partner->id,
                'order_number' => $orderNumber,
                'amount' => $total,
                'order_status' => $orderStatus,
                'paid_at' => $orderStatus === OrderStatus::PAID ? now() : null,
                'privacy_accepted' => true,
                'newsletter' => false,
            ], $customerData));

            $orderProduct = OrderProduct::create([
                'order_id' => $order->id,
                'product_id' => $product->id,
                'booking_date' => $payload['date'],
                'booking_time' => $payload['time'],
                'slot_type' => $slot['slot_type'],
                'slot_id' => $slot['slot_id'],
                'applied_price_variation_id' => $variation?->id,
                'price' => $total,
                'quantity' => $totalQuantity,
                'total' => $total,
            ]);

            $commissionSnapshot = $total > 0 ? $this->partnerCommissionSnapshot($partner) : [];

            $billingFlagsSnapshot = $product->defaultBillingFlags();

            foreach ($itemsResolved as $item) {
                $vatSnap = $this->snapshotVatRate((int) $item['variant_id'], (float) $item['unit_price'], $partner);
                $opi = OrderProductItem::create([
                    'order_product_id' => $orderProduct->id,
                    'product_variant_id' => $item['variant_id'],
                    'quantity' => $item['quantity'],
                    'unit_price' => $item['unit_price'],
                    'vat_rate' => $vatSnap['rate'],
                    'vat_nature' => $vatSnap['nature'],
                    ...$commissionSnapshot,
                    ...$billingFlagsSnapshot,
                ]);

                for ($i = 0; $i < $item['quantity']; $i++) {
                    OrderParticipant::create([
                        'order_id' => $order->id,
                        'order_product_item_id' => $opi->id,
                        'status' => 'booked',
                    ]);
                }
            }

            $this->logger->logOrderCreated($order);

            if ($orderStatus === OrderStatus::PAID) {
                $this->logger->logOrderPaid($order);
                if (! empty($payload['send_email'])) {
                    $this->sendConfirmationEmail($order);
                }
            }

            $this->logger->endBatch();

            return $order->fresh();
        });
    }

    /**
     * Normalizza il payload anagrafico dell'ordine manuale sui campi
     * corrispondenti su orders. I dati sono uno snapshot immutabile:
     * ordini precedenti con la stessa email non vengono toccati.
     */
    protected function normalizeManualCustomerData(array $data): array
    {
        $fields = [
            'name' => $data['name'] ?? null,
            'surname' => $data['surname'] ?? null,
            'email' => $data['email'] ?? null,
            'phone' => $data['phone'] ?? null,
            'prefix_phone' => $data['prefix_phone'] ?? null,
            'address' => $data['address'] ?? null,
            'city' => $data['city'] ?? null,
            'zip_code' => $data['zip_code'] ?? null,
            'country_id' => $data['country_id'] ?? null,
            'fiscal_code' => $data['fiscal_code'] ?? null,
        ];

        return array_filter($fields, fn ($v) => $v !== null && $v !== '');
    }

    /**
     * Restituisce l'URL di pagamento Stripe per un ordine pending, generandolo
     * se non presente. Riusa l'URL già memorizzato per evitare Checkout Session duplicate.
     */
    public function ensurePaymentLink(Order $order): string
    {
        if ($order->stripe_payment_link_url) {
            return $order->stripe_payment_link_url;
        }

        $session = app(StripePaymentService::class)->createPaymentLinkForOrder($order);

        $order->update([
            'stripe_payment_link_id' => $session->id,
            'stripe_payment_link_url' => $session->url,
        ]);

        return $session->url;
    }

    /**
     * Calcola prezzo e varianti disponibili per una combinazione product/date/time.
     * Usato dall'UI di creazione ordine per mostrare i prezzi correnti prima del submit.
     */
    public function quoteVariants(Product $product, string $date, string $time): array
    {
        $slot = $this->availabilityService->getSlot($product, $date, $time);
        if (! $slot) {
            return ['slot' => null, 'variants' => []];
        }

        $variation = $this->availabilityService->getApplicablePriceVariation($product, $date);

        if ($slot['slot_type'] === 'weekly') {
            $variants = $product->variants->where('availability_id', $slot['slot_id']);
            if ($variants->isEmpty()) {
                $variants = $product->variants
                    ->whereNull('availability_id')
                    ->whereNull('special_schedule_id');
            }
        } else {
            $variants = $product->variants->where('special_schedule_id', $slot['slot_id']);
            if ($variants->isEmpty()) {
                $variants = $product->variants
                    ->whereNull('availability_id')
                    ->whereNull('special_schedule_id');
            }
        }

        $partner = $product->partner;

        $mapped = $variants->map(function (ProductVariant $v) use ($variation, $partner) {
            $basePrice = (float) $v->full_price;
            $price = $this->availabilityService->applyPriceVariation($basePrice, $variation);
            $priceWithCommission = $price + ($partner?->resolvePresaleCommission($price) ?? 0);

            return [
                'id' => $v->id,
                'label' => $v->label,
                'price' => round($priceWithCommission, 2),
            ];
        })->values()->all();

        return [
            'slot' => [
                'time' => $slot['time'],
                'slot_type' => $slot['slot_type'],
                'slot_id' => $slot['slot_id'],
                'availability' => $slot['availability'],
            ],
            'variants' => $mapped,
        ];
    }

    /**
     * Snapshot dell'aliquota IVA + natura del biglietto al momento della creazione dell'OPI.
     *
     * Il `unit_price` dell'item include già la prevendita (vedi BookingController@add),
     * mentre ProductVariantPrice.price è il prezzo di listino "puro". Per matchare il PVP
     * giusto devo sottrarre la quota prevendita stimata dal unit_price.
     *
     * Ritorna ['rate' => null, 'nature' => null] se non c'è un PVP coincidente, così il preview
     * può fare fallback.
     *
     * @return array{rate: ?float, nature: ?string}
     */
    protected function snapshotVatRate(int $variantId, float $unitPrice, ?Partner $partner): array
    {
        $thresholdHigh = $partner?->commission_presale_threshold_high;
        $thresholdLow = $partner?->commission_presale_threshold_low;
        $low = (float) ($partner?->commission_presale_low ?? 0);
        $high = (float) ($partner?->commission_presale_high ?? 0);

        $presaleUnit = 0.0;
        if (! is_null($thresholdHigh) && ($unitPrice - $high) > (float) $thresholdHigh) {
            $presaleUnit = $high;
        } elseif (! is_null($thresholdLow) && ($unitPrice - $low) < (float) $thresholdLow) {
            $presaleUnit = $low;
        }
        $purePrice = round($unitPrice - $presaleUnit, 2);

        $matched = ProductVariantPrice::with('vatRate')
            ->where('product_variant_id', $variantId)
            ->whereBetween('price', [$purePrice - 0.01, $purePrice + 0.01])
            ->first();

        return [
            'rate' => $matched?->vatRate?->rate === null ? null : (float) $matched->vatRate->rate,
            'nature' => $matched?->vatRate?->nature,
        ];
    }

    protected function partnerCommissionSnapshot(Partner $partner): array
    {
        return [
            'partner_commission_presale_low' => $partner->commission_presale_low,
            'partner_commission_presale_low_vat' => $partner->commission_presale_low_vat,
            'partner_commission_presale_high' => $partner->commission_presale_high,
            'partner_commission_presale_high_vat' => $partner->commission_presale_high_vat,
            'partner_commission_presale_threshold_high' => $partner->commission_presale_threshold_high,
            'partner_commission_presale_threshold_low' => $partner->commission_presale_threshold_low,
            'partner_commission_miticko_fixed' => $partner->commission_miticko_fixed,
            'partner_commission_miticko_fixed_vat' => $partner->commission_miticko_fixed_vat,
            'partner_commission_miticko_variable' => $partner->commission_miticko_variable,
            'partner_commission_miticko_variable_vat' => $partner->commission_miticko_variable_vat,
            'partner_commission_payment' => $partner->commission_payment,
            'partner_commission_payment_vat' => $partner->commission_payment_vat,
        ];
    }
}
