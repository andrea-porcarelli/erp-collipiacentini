@extends('whitelabel.layout', compact('partner'))

@section('head')
    <meta name="robots" content="noindex, nofollow, noarchive">
    <title>Ordine confermato{{ $partner ? ' - ' . $partner->partner_name : '' }}</title>
@endsection

@section('content')
    <div class="container mt-5" style="min-height: 600px">
        <div class="row w-100">
            <div class="col-12 col-sm-8 offset-sm-2">
                <div class="row w-100">
                    <div class="col-12 text-center hero">
                        <div class="success-icon">
                            <i class="fa-solid fa-circle-check"></i>
                        </div>
                        <h1 class="mt-spacing-l mb-spacing-l" data-mode= typoTitle-Large">Ordine completato!</h1>
                        <p class="success-subtitle" data-mode="typoBody-Small">Ti abbiamo inviato la email di conferma da presentare all’ingresso (controlla anche lo spam)</p>
                    </div>
                </div>

                <x-card class="order-success-card" h1="true" leading="fa-ticket">
                    <div class="order-details">
                        <div class="order-header">
                            <h3 data-mode="typoTitle-Medium">Dettagli ordine</h3>
                            <p data-mode="typoBody-Small" class="order-number">Ordine #{{ $order->order_number }}</p>
                        </div>

                        <div class="order-info" data-mode="typoBody-Small">
                            <div class="info-row">
                                <span class="info-label">Data ordine</span>
                                <span class="info-value">{{ $order->created_at->locale('it')->isoFormat('D MMMM YYYY, HH:mm') }}</span>
                            </div>
                            <div class="info-row">
                                <span class="info-label">Stato ordine</span>
                                @php
                                 $icon = 'fa-check';
                                 if (in_array($order->order_status, [\App\Enums\OrderStatus::FAILED, \App\Enums\OrderStatus::CANCELLED, \App\Enums\OrderStatus::REFUNDED])) {
                                   $icon = 'fa-xmark';
                                 }
                                @endphp
                                <x-label
                                    appearance="{{ strtolower($order->order_status->value) }}"
                                    icon="fa {{ $icon }}"
                                >{{ $order->order_status->label() }}</x-label>
                            </div>
                        </div>

                        @foreach($order->orderProducts as $orderProduct)
                            <div class="product-summary">
                                <h4 data-mode="typoTitle-Medium">{{ $orderProduct->product->partner->partner_name }}</h4>
                                <h5 data-mode="typoTitle-Small">{{ $orderProduct->product->meta_title }}</h5>

                                <div class="booking-details" data-mode="typoBody-Small">
                                    @if($orderProduct->booking_date)
                                        <div class="detail-item">
                                            <i class="fa-regular fa-calendar"></i>
                                            <span>{{ \Carbon\Carbon::parse($orderProduct->booking_date)->locale('it')->isoFormat('ddd D MMMM YYYY') }}</span>
                                        </div>
                                    @endif
                                    @if($orderProduct->booking_time)
                                        <div class="detail-item">
                                            <i class="fa-regular fa-clock"></i>
                                            <span>{{ \Carbon\Carbon::parse($orderProduct->booking_time)->format('H:i') }}</span>
                                        </div>
                                    @endif
                                </div>
                                <hr />
                                <div class="tickets-summary" data-mode="typoBody-Small">
                                    @foreach($orderProduct->items as $item)
                                        <div class="ticket-row">
                                            <span>{{ $item->variant?->label ?? 'Biglietto' }}</span>
                                            <span>x{{ $item->quantity }} </span>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @endforeach

                        <div class="order-total">
                            <div class="d-flex align-items-center justify-content-between">
                                <span data-mode="typoTitle-Medium" class="total-label">Totale pagato</span>
                                <span data-mode="typoTitle-Medium" class="total-amount">{{ Utils::price($order->amount) }}</span>
                            </div>
                            <div class="order-total-info" data-mode="typoBody-Small">
                                oneri e commissioni incluse
                            </div>

                            <hr style="margin-bottom: 0; margin-top: var(--spacing-xl)"/>
                        </div>
                        <div class="customer-info">
                            <h4 data-mode="typoTitle-Medium">I tuoi dati</h4>
                            <p data-mode="typoTitle-Small">{{ $order->full_name }}</p>
                            <p data-mode="typoBody-Medium">{{ $order->email }}</p>
                            @if($order->phone)
                                <p data-mode="typoBody-Medium">{{ $order->phone }}</p>
                            @endif
                        </div>
                    </div>
                </x-card>


                <div class="confirmation-message" data-mode="typoBody-Small">
                    <p>Per gestire eventuali problemi con l’ordine, <a href="">contatta l’assistenza</a></p>
                    <p>Puoi chiudere questa schermata</p>
                </div>
                <div class="order-actions">
                    <x-button label="Torna ai prodotti" status="Primary" emphasis="High" size="Large"  class="w-100" trailing="fa-chevron-right" :href="url('/')" />
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
<style>
    a {
        color: var(--brand-primary-brand, #D24600);

        /* Body */
        font-family: var(--typography-web-body-font, "DM Sans");
        font-size: var(--size, 14px);
        font-style: normal;
        font-weight: var(--weight, 300);
        line-height: var(--line-height, 16px);
        text-decoration: none;
    }
    .success-icon {
        font-size: 80px;
        color: var(--brand-success-brand, #28a745);
    }

    .success-subtitle {
        color: var(--text-secondary, #666);
        text-align: center;

        /* Body */
        font-family: var(--typography-web-body-font, "DM Sans"), sans-serif;
        font-size: var(--size, 14px);
        font-style: normal;
        font-weight: var(--weight, 300);
        line-height: var(--line-height, 16px); /* 114.286% */
        margin-bottom: var(--spacing-l);
    }


    .order-details {
        display: flex;
        flex-direction: column;
        gap: 24px;
    }

    .order-header {
        padding-bottom: var(--spacing-xl);
    }

    .order-header h3 {
        color: var(--text-main, #0D0D0D);
        /* Title */
        font-family: var(--typography-web-title-font, "DM Sans");
        font-size: var(--size, 18px);
        font-style: normal;
        font-weight: var(--weight, 700);
        line-height: var(--line-height, 24px); /* 133.333% */
        margin-bottom: var(--spacing-m) !important;
    }

    .order-number {
        color: var(--text-secondary, #666);
        /* Body */
        font-family: var(--typography-web-body-font, "DM Sans");
        font-size: var(--size, 14px);
        font-style: normal;
        font-weight: var(--weight, 300);
        line-height: var(--line-height, 16px); /* 114.286% */
        margin:0;
    }

    .order-info {
        display: flex;
        flex-direction: column;
        gap: var(--spacing-m);
    }

    .info-row {
        display: flex;
        justify-content: space-between;
        align-items: center;
    }

    .info-label {
        color: var(--text-secondary, #666);
        /* Body */
        font-family: var(--typography-web-body-font, "DM Sans");
        font-size: var(--size, 14px);
        font-style: normal;
        font-weight: var(--weight, 300);
        line-height: var(--line-height, 16px); /* 114.286% */
    }

    .info-value {
        font-family: var(--font-font-2, "DM Sans"), sans-serif;
        font-size: var(--typography-body-size-small, 14px);
        color: var(--text-main, #0D0D0D);
        font-weight: 500;
    }

    .status-badge {
        padding: 4px 12px;
        border-radius: 16px;
        font-size: 12px;
        font-weight: 600;
    }

    .status-paid {
        background-color: rgba(40, 167, 69, 0.1);
        color: var(--success, #28a745);
    }

    .status-pending {
        background-color: rgba(255, 193, 7, 0.1);
        color: #ffc107;
    }

    .status-failed {
        background-color: rgba(220, 53, 69, 0.1);
        color: var(--error, #DC3545);
    }

    .product-summary {
        border-radius: var(--corner-radius-l, 16px);
        background: var(--background-global-paper2, #FAFAFA);
        padding: 16px;
    }

    .product-summary h4,.product-summary h5 {
        color: var(--text-main, #0D0D0D);
        /* Title */
        font-family: var(--typography-web-title-font, "DM Sans");
        font-size: var(--size, 18px);
        font-style: normal;
        font-weight: var(--weight, 700);
        line-height: var(--line-height, 24px); /* 133.333% */
        margin-bottom: var(--spacing-m);
    }
    .product-summary hr {
        background: var(--border-color, #E6E6E6);
        margin: var(--spacing-xl) 0;
    }
    .booking-details {
        display: flex;
        flex-wrap: wrap;
        gap: 16px;
        margin-bottom: 0;
    }

    .detail-item {
        display: flex;
        align-items: center;
        gap: 6px;
        color: var(--foreground-text, #0D0D0D);
        /* Body */
        font-family: var(--typography-web-body-font, "DM Sans");
        font-size: var(--size, 14px);
        font-style: normal;
        font-weight: var(--weight, 300);
        line-height: var(--line-height, 16px); /* 114.286% */
    }
    .detail-item .fa-regular {
        color: var(--foreground-icon, #2A3493);
    }

    .ticket-row {
        display: flex;
        justify-content: space-between;
        color: var(--text-main, #0D0D0D);

        /* Body */
        font-family: var(--typography-web-body-font, "DM Sans");
        font-size: var(--size, 14px);
        font-style: normal;
        font-weight: var(--weight, 300);
        line-height: var(--line-height, 16px); /* 114.286% */
        margin-bottom: var(--spacing-s);
    }

    .order-total-info {
        color: var(--text-secondary, #666);

        /* Body */
        font-family: var(--Typography-web-body-font, "DM Sans");
        font-size: var(--size, 14px);
        font-style: normal;
        font-weight: var(--weight, 300);
        line-height: var(--line-height, 16px); /* 114.286% */
        margin-top: var(--spacing-xs);
    }

    .total-amount,
    .total-label,
    .customer-info h4  {
        color: var(--text-main, #0D0D0D);

        /* Title */
        font-family: var(--typography-web-title-font, "DM Sans");
        font-size: var(--size, 18px);
        font-style: normal;
        font-weight: var(--weight, 700);
        line-height: var(--line-height, 24px); /* 133.333% */
    }
    .customer-info h4 {
        margin-bottom: var(--spacing-l);
    }

    .customer-info p {
        color: var(--text-secondary, #666);
        font-family: var(--typography-web-title-font, "DM Sans"), sans-serif;
        font-size: var(--size, 14px);
        font-style: normal;
        font-weight: var(--weight, 700);
        line-height: var(--line-height, 18px); /* 128.571% */
        margin-bottom: var(--spacing-s);
    }

    .confirmation-message {
        display: flex;
        flex-direction: column;
        align-items:center;
        gap: var(--spacing-s);
        color: var(--text-secondary, #666);
        text-align: center;

        /* Body */
        font-family: var(--typography-web-body-font, "DM Sans"), sans-serif;
        font-size: var(--size, 14px);
        font-style: normal;
        font-weight: var(--weight, 300);
        line-height: var(--line-height, 16px); /* 114.286% */
    }

    .confirmation-message i {
        font-size: 24px;
        color: var(--secondary-brand, #2A3493);
        flex-shrink: 0;
    }

    .confirmation-message p {
        font-family: var(--font-font-2, "DM Sans"), sans-serif;
        font-size: var(--typography-body-size-small, 14px);
        color: var(--text-main, #0D0D0D);
        margin: 0;
    }

    .order-actions {
        margin-top: 24px;
        margin-bottom: 48px;
    }
</style>
@endpush
