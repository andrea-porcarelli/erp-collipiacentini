<?php

namespace App\Models;

use App\Enums\ProductStatus;
use App\Traits\HasLanguageContent;
use App\Traits\InvalidatesProductSeoCache;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class Product extends LogsModel
{
    use HasLanguageContent, InvalidatesProductSeoCache;

    public function productSeoCacheIds(): array
    {
        return [$this->id];
    }

    /**
     * Risolve un identificatore prodotto accettando:
     *  - ID numerico (es. "17")
     *  - ID canonico ERP (es. "ERP-PROD-17")
     *  - codice articolo / product_code (es. "VISGU-AGAZZ00019")
     *
     * Ritorna una query Builder già filtrata — il chiamante aggiunge with() e first().
     */
    public static function queryByIdentifier(string $identifier): \Illuminate\Database\Eloquent\Builder
    {
        $query = static::query();
        if (str_starts_with($identifier, 'ERP-PROD-')) {
            return $query->whereKey((int) substr($identifier, 9));
        }
        if (ctype_digit($identifier)) {
            return $query->whereKey((int) $identifier);
        }
        return $query->where('product_code', $identifier);
    }

    public $fillable = [
        'partner_id',
        'category_id',
        'is_active',
        'label',
        'product_code',
        'duration',
        'duration_days',
        'duration_hours',
        'duration_minutes',
        'product_type',
        'occupancy',
        'occupancy_for_price',
        'free_occupancy_rule',
        'max_tickets_per_session',
        'booking_deadline_minutes',
        'support_email',
        'bill_ticket_base',
        'bill_presale',
        'bill_miticko_commission',
        'bill_bank_commission',
        'invoice_required',
    ];

    protected $casts = [
        'bill_ticket_base' => 'boolean',
        'bill_presale' => 'boolean',
        'bill_miticko_commission' => 'boolean',
        'bill_bank_commission' => 'boolean',
        'invoice_required' => 'boolean',
    ];

    public function defaultBillingFlags(): array
    {
        if (! $this->invoice_required) {
            return [
                'bill_ticket_base' => false,
                'bill_presale' => false,
                'bill_miticko_commission' => false,
                'bill_bank_commission' => false,
            ];
        }

        $ticketBase = (bool) $this->bill_ticket_base;

        return [
            'bill_ticket_base' => $ticketBase,
            'bill_presale' => (bool) $this->bill_presale,
            'bill_miticko_commission' => $ticketBase ? true : (bool) $this->bill_miticko_commission,
            'bill_bank_commission' => $ticketBase ? true : (bool) $this->bill_bank_commission,
        ];
    }

    public function status(): ProductStatus
    {
        if (! $this->is_active) {
            return ProductStatus::PENDING;
        }

        return $this->is_available ? ProductStatus::ACTIVE : ProductStatus::UNAVAILABLE;
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }

    public function companies(): BelongsToMany
    {
        return $this->belongsToMany(Company::class)->withTimestamps();
    }

    public function resellerPartners(): BelongsToMany
    {
        return $this->belongsToMany(Partner::class, 'product_reseller_partners')->withTimestamps();
    }

    public function resellerContents(): HasMany
    {
        return $this->hasMany(ProductResellerContent::class);
    }

    private array $resellerContentCache = [];

    public function resellerContentField(string $field, int $partnerId, ?string $locale = null): ?string
    {
        $locale = $locale ?? app()->getLocale();

        if (! isset($this->resellerContentCache[$partnerId][$locale])) {
            $this->resellerContentCache[$partnerId][$locale] = $this->resellerContents()
                ->where('partner_id', $partnerId)
                ->whereHas('language', fn ($q) => $q->where('iso_code', $locale))
                ->pluck('value', 'field');
        }

        return $this->resellerContentCache[$partnerId][$locale]->get($field);
    }

    public function setResellerContentFields(array $fields, int $partnerId, ?string $locale = null): void
    {
        $locale = $locale ?? app()->getLocale();
        $language = \App\Models\Language::where('iso_code', $locale)->firstOrFail();

        foreach ($fields as $field => $value) {
            $this->resellerContents()->updateOrCreate(
                ['partner_id' => $partnerId, 'language_id' => $language->id, 'field' => $field],
                ['value' => $value]
            );
        }

        unset($this->resellerContentCache[$partnerId][$locale]);
    }

    public function features(): BelongsToMany
    {
        return $this->belongsToMany(ProductFeature::class)->withTimestamps();
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function availabilities(): HasMany
    {
        return $this->hasMany(ProductAvailability::class);
    }

    public function getSharedAvailabilities()
    {
        $service = app(\App\Services\ProductAvailabilityService::class);
        $ref = now()->startOfMonth();
        $dates = [];

        for ($m = 0; $m < 12; $m++) {
            $days = $service->getAvailableDaysForMonth($this, $ref->year, $ref->month);
            $dates = array_merge($dates, $days);
            $ref->addMonth();
        }

        return collect($dates)->map(fn ($d) => (object) ['date' => $d]);
    }

    public function priceVariations(): HasMany
    {
        return $this->hasMany(ProductPriceVariation::class);
    }

    public function links(): HasMany
    {
        return $this->hasMany(ProductLink::class);
    }

    public function faqs(): HasMany
    {
        return $this->hasMany(ProductFaq::class);
    }

    public function relatedProducts(): HasMany
    {
        return $this->hasMany(ProductRelated::class);
    }

    public function customerFields(): HasMany
    {
        return $this->hasMany(ProductCustomerField::class);
    }

    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class)->orderBy('sort_order');
    }

    public function media(): MorphMany
    {
        return $this->morphMany(Media::class, 'mediable');
    }

    public function cover(): MorphMany
    {
        return $this->morphMany(Media::class, 'mediable')->where('media_type', 'cover');
    }

    public function gallery(): MorphMany
    {
        return $this->morphMany(Media::class, 'mediable')->where('media_type', 'gallery')->orderBy('sort_order');
    }

    public function specialSchedules(): HasMany
    {
        return $this->hasMany(ProductSpecialSchedule::class)->orderBy('date')->orderBy('time');
    }

    public function closedPeriods(): HasMany
    {
        return $this->hasMany(ProductClosedPeriod::class)->orderBy('date_from');
    }

    public function getProductCodeAttribute(): string
    {
        if (! empty($this->attributes['product_code'])) {
            return $this->attributes['product_code'];
        }

        if (! isset($this->category)) {
            return ' #---- ';
        }

        return isset($this->partner) ? sprintf('%s-%s%s', $this->category->category_code, $this->partner->partner_code, str_pad($this->id, 5, '0', STR_PAD_LEFT)) : ' - ';
    }

    public static function composeProductCode(int $id, ?string $categoryCode, ?string $partnerCode): ?string
    {
        if (! $categoryCode || ! $partnerCode || $id <= 0) {
            return null;
        }

        return sprintf('%s-%s%s', $categoryCode, $partnerCode, str_pad((string) $id, 5, '0', STR_PAD_LEFT));
    }

    protected static function booted(): void
    {
        static::saved(function (self $product) {
            if (! empty($product->attributes['product_code'])) {
                return;
            }

            if (! $product->category_id || ! $product->partner_id) {
                return;
            }

            $code = self::composeProductCode(
                $product->id,
                $product->category?->category_code,
                $product->partner?->partner_code,
            );

            if (! $code) {
                return;
            }

            $product->attributes['product_code'] = $code;
            DB::table('products')->where('id', $product->id)->update(['product_code' => $code]);
        });
    }

    public function getLowestPriceAttribute(): string
    {
        $generic = $this->variants
            ->whereNull('availability_id')
            ->whereNull('special_schedule_id');

        $pool = $generic->isNotEmpty() ? $generic : $this->variants;

        $min = $pool->map(fn ($v) => (float) $v->full_price)
            ->filter(fn ($p) => $p > 0)
            ->min();

        return (float) ($min ?? 0);
    }

    public function getLowestPriceWithCommissionAttribute(): float
    {
        $base = (float) $this->lowest_price;

        return $base + ($this->partner?->resolvePresaleCommission($base) ?? 0);
    }

    public function getIsFreeAttribute(): bool
    {
        $variants = $this->variants
            ->whereNull('availability_id')
            ->whereNull('special_schedule_id');

        return $variants->isNotEmpty() && $variants->every(fn ($v) => (float) $v->full_price <= 0);
    }

    public function getIsAvailableAttribute(): bool
    {
        if (! $this->is_active) {
            return false;
        }

        $service = app(\App\Services\ProductAvailabilityService::class);
        $ref = now()->startOfMonth();

        for ($m = 0; $m < 12; $m++) {
            $days = $service->getAvailableDaysForMonth($this, $ref->year, $ref->month);

            foreach ($days as $date) {
                foreach ($service->getSlotsForDate($this, $date) as $slot) {
                    if (is_null($slot['availability']) || $slot['availability'] > 0) {
                        return true;
                    }
                }
            }

            $ref->addMonth();
        }

        return false;
    }

    public function getButtonAttribute(): string
    {
        return $this->is_available ? 'primary' : 'disabled';
    }

    public function getTypeAttribute(): string
    {
        return __('products.types.'.$this->product_type);
    }

    public function getIntroAttribute(): ?string
    {
        return $this->contentField('description');
    }

    public function getDescriptionAttribute(): ?string
    {
        return $this->contentField('long_description');
    }

    public function getTitleAttribute(): ?string
    {
        return $this->contentField('title');
    }

    public function getMetaTitleAttribute(): ?string
    {
        return $this->contentField('meta_title') ?? $this->label;
    }

    public function getMetaDescriptionAttribute(): ?string
    {
        return $this->contentField('meta_description');
    }

    public function getMetaKeywordsAttribute(): ?string
    {
        return $this->contentField('meta_keywords');
    }

    public function getVisitInfoAttribute(): ?string
    {
        return $this->contentField('visit_info');
    }

    public function getImageAltAttribute(): string
    {
        $media = $this->cover->first() ?? $this->gallery->first();
        $fallback = $this->meta_title ?: $this->label ?: '';

        return \App\Support\ImageAltNormalizer::normalize($media?->file_name, $fallback);
    }

    public function getRouteAttribute(): string
    {
        try {
            $slugProduct = Str::slug($this->meta_title ?? $this->label ?? 'product');
            $productCode = $this->product_code;

            return route('booking.product', [
                'slugProduct' => $slugProduct,
                'productCode' => $productCode,
            ]);
        } catch (\Exception $e) {
            return '#';
        }
    }

    public function getPublicUrlAttribute(): string
    {
        $domain = $this->partner?->domain_name;
        if (! $domain) {
            return $this->route;
        }

        try {
            $slugProduct = Str::slug($this->meta_title ?? $this->label ?? 'product');

            return 'https://'.$domain.'/shop/'.$slugProduct.'/'.$this->product_code.'.html';
        } catch (\Exception $e) {
            return $this->route;
        }
    }

    public function getProductTagsAttribute(): ?string
    {
        return view('whitelabel.products.product_tags', ['product' => $this])->render();
    }

    public function getAvailabilityDaysAttribute(): array
    {
        return $this->availabilities()
            ->whereNotNull('day_of_week')
            ->distinct()
            ->pluck('day_of_week')
            ->values()
            ->toArray();
    }
}
