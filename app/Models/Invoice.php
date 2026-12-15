<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Invoice extends LogsModel
{
    public const RECIPIENT_PARTNER = 'partner';

    public const RECIPIENT_CUSTOMER = 'customer';

    public const STATUS_DRAFT = 'draft';

    public const STATUS_QUEUED = 'queued';

    public const STATUS_SENT = 'sent';

    public const STATUS_ACCEPTED = 'accepted';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_ERROR = 'error';

    public $fillable = [
        'order_id',
        'recipient_type',
        'partner_id',
        'recipient_name',
        'recipient_vat_number',
        'recipient_tax_code',
        'recipient_address',
        'recipient_postal_code',
        'recipient_city',
        'recipient_province',
        'recipient_country',
        'recipient_email',
        'recipient_pec',
        'recipient_sdi_code',
        'number',
        'description',
        'lines',
        'total',
        'currency',
        'status',
        'provider',
        'provider_id',
        'provider_uuid',
        'provider_error',
        'provider_payload',
        'emitted_at',
        'emitted_by_user_id',
    ];

    protected $casts = [
        'lines' => 'array',
        'total' => 'decimal:2',
        'emitted_at' => 'datetime',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }

    public function emittedBy(): BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'emitted_by_user_id');
    }

    public function logs(): HasMany
    {
        return $this->hasMany(InvoiceLog::class)->orderBy('attempt');
    }

    /**
     * URL diretto alla bozza su Fatture in Cloud per aprire la fattura dall'interfaccia FIC.
     * Disponibile solo quando il provider è FIC e la chiamata di creazione ha restituito un id.
     */
    public function webUrl(): ?string
    {
        if ($this->provider !== 'fatture_in_cloud' || empty($this->provider_id)) {
            return null;
        }
        $companyId = config('services.fatture_in_cloud.company_id');
        if (empty($companyId)) {
            return null;
        }

        return sprintf('https://secure.fattureincloud.it/%s/issued_documents/%s/edit', $companyId, $this->provider_id);
    }
}
