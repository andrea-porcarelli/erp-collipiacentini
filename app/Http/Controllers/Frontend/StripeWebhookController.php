<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Models\Cart;
use App\Models\Order;
use App\Services\OrderService;
use App\Services\StripePaymentService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Stripe\Exception\SignatureVerificationException;

class StripeWebhookController extends Controller
{
    public function __construct(
        protected StripePaymentService $stripeService,
        protected OrderService $orderService
    ) {}

    /**
     * Gestisce gli eventi webhook di Stripe
     */
    public function handle(Request $request): Response
    {
        $payload = $request->getContent();
        $sigHeader = $request->header('Stripe-Signature');

        try {
            $event = $this->stripeService->constructWebhookEvent($payload, $sigHeader);
        } catch (SignatureVerificationException $e) {
            Log::error('Stripe webhook signature verification failed', [
                'error' => $e->getMessage(),
            ]);

            return response('Invalid signature', 400);
        } catch (\Exception $e) {
            Log::error('Stripe webhook error', [
                'error' => $e->getMessage(),
            ]);

            return response('Webhook error', 400);
        }

        Log::info('Stripe webhook received', [
            'type' => $event->type,
            'id' => $event->id,
        ]);

        // L'account Stripe è condiviso con altre app Miticko: ignora gli eventi
        // non marcati come nostri per evitare che un PaymentIntent di un'altra
        // app con un metadata.order_id casualmente collidente marchi un nostro
        // ordine come pagato. Risponde 200 per non innescare retry da Stripe.
        if (! $this->isMitickoEvent($event)) {
            Log::info('Stripe webhook ignored: not a Miticko event', ['id' => $event->id, 'type' => $event->type]);

            return response('OK', 200);
        }

        switch ($event->type) {
            case 'payment_intent.succeeded':
                $this->handlePaymentIntentSucceeded($event->data->object);
                break;

            case 'payment_intent.payment_failed':
                $this->handlePaymentIntentFailed($event->data->object);
                break;

            default:
                Log::info('Unhandled Stripe webhook event', ['type' => $event->type]);
        }

        return response('OK', 200);
    }

    /**
     * Gestisce il pagamento riuscito
     */
    protected function handlePaymentIntentSucceeded($paymentIntent): void
    {
        $paymentIntentId = $paymentIntent->id;

        Log::info('Payment intent succeeded', [
            'payment_intent_id' => $paymentIntentId,
            'metadata' => $paymentIntent->metadata->toArray(),
        ]);

        // Payment Link generato da backoffice per un ordine manuale: il webhook
        // deve trovare l'ordine via metadata.order_id e marcarlo come pagato.
        $metadataOrderId = $paymentIntent->metadata->order_id ?? null;
        if ($metadataOrderId) {
            $manualOrder = Order::find($metadataOrderId);
            if ($manualOrder && $manualOrder->paid_at === null) {
                $manualOrder->update(['stripe_payment_intent_id' => $paymentIntentId]);
                $this->orderService->completeOrder($manualOrder, $paymentIntent->payment_method);
                Log::info('Manual order completed via checkout webhook', [
                    'order_id' => $manualOrder->id,
                    'order_number' => $manualOrder->order_number,
                ]);

                return;
            }
        }

        // Verifica se l'ordine esiste già
        $existingOrder = $this->orderService->findByPaymentIntent($paymentIntentId);

        if ($existingOrder) {
            // Assicurati che l'ordine sia marcato come completato
            if ($existingOrder->paid_at === null) {
                $this->orderService->completeOrder($existingOrder, $paymentIntent->payment_method);
                Log::info('Order completed via webhook', [
                    'order_id' => $existingOrder->id,
                    'order_number' => $existingOrder->order_number,
                ]);
            }

            return;
        }

        // L'ordine non esiste, proviamo a crearlo
        $metadata = $paymentIntent->metadata;
        $sessionId = $metadata->session_id ?? null;

        if (! $sessionId) {
            Log::warning('Cannot create order from webhook: missing session_id metadata', [
                'payment_intent_id' => $paymentIntentId,
            ]);

            return;
        }

        $cart = Cart::where('session_id', $sessionId)->first();

        if (! $cart) {
            Log::warning('Cannot create order from webhook: cart not found', [
                'payment_intent_id' => $paymentIntentId,
                'session_id' => $sessionId,
            ]);

            return;
        }

        if (! $cart->email) {
            Log::warning('Cannot create order from webhook: cart missing customer data', [
                'payment_intent_id' => $paymentIntentId,
                'cart_id' => $cart->id,
            ]);

            return;
        }

        try {
            $order = $this->orderService->createOrderFromCart(
                $cart,
                $paymentIntentId,
                $paymentIntent->payment_method
            );

            // Completa l'ordine
            $this->orderService->completeOrder($order, $paymentIntent->payment_method);

            // Elimina il carrello
            $cart->delete();

            Log::info('Order created via webhook', [
                'order_id' => $order->id,
                'order_number' => $order->order_number,
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to create order from webhook', [
                'payment_intent_id' => $paymentIntentId,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Gestisce il pagamento fallito
     */
    protected function handlePaymentIntentFailed($paymentIntent): void
    {
        $paymentIntentId = $paymentIntent->id;

        Log::info('Payment intent failed', [
            'payment_intent_id' => $paymentIntentId,
            'error' => $paymentIntent->last_payment_error?->message ?? 'Unknown error',
        ]);

        $existingOrder = $this->orderService->findByPaymentIntent($paymentIntentId);

        if ($existingOrder) {
            $errorMessage = $paymentIntent->last_payment_error?->message ?? 'Pagamento fallito';
            $this->orderService->failOrder($existingOrder, $errorMessage);

            Log::info('Order marked as failed via webhook', [
                'order_id' => $existingOrder->id,
                'order_number' => $existingOrder->order_number,
            ]);
        }
    }

    /**
     * Verifica se l'evento Stripe è destinato a Miticko.
     * L'account Stripe è condiviso con altre app: ogni app marca i suoi PaymentIntent/Charge
     * con metadata.app = <marcatore>. Senza marcatore o con marcatore diverso, ignoriamo.
     * Legacy fallback: PaymentIntent pre-marcatore avevano cart_id/order_id → li accettiamo.
     */
    protected function isMitickoEvent($event): bool
    {
        $obj = $event->data->object ?? null;
        if (! $obj) {
            return false;
        }

        $metadata = $obj->metadata ?? null;
        if (! $metadata) {
            return false;
        }

        $meta = is_array($metadata) ? $metadata : $metadata->toArray();

        if (($meta['app'] ?? null) === StripePaymentService::APP_MARKER) {
            return true;
        }

        // Legacy: PaymentIntent creati prima dell'introduzione del marcatore.
        if (! empty($meta['cart_id']) || ! empty($meta['order_id'])) {
            return true;
        }

        return false;
    }
}
