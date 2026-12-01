<?php

namespace App\Http\Controllers\Backoffice;

use App\Facades\Utils;
use App\Http\Controllers\Backoffice\Requests\StoreProductRequest;
use App\Http\Controllers\Backoffice\Requests\UpdateProductRequest;
use App\Interfaces\ProductInterface;
use App\Jobs\SyncProductToWooCommerce;
use App\Models\Category;
use App\Models\CustomerFieldType;
use App\Models\Language;
use App\Models\LanguageContent;
use App\Models\Media;
use App\Models\OrderProduct;
use App\Models\Partner;
use App\Models\Product;
use App\Models\ProductCustomerField;
use App\Models\ProductFaq;
use App\Models\ProductFeature;
use App\Models\ProductLink;
use App\Models\ProductRelated;
use App\Models\ProductVariant;
use App\Models\ProductVariantPrice;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Foundation\Validation\ValidatesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class ProductController extends CrudController
{
    use AuthorizesRequests, ValidatesRequests;

    public ProductInterface $interface;

    public string $path;

    public function __construct(ProductInterface $interface)
    {
        $this->interface = $interface;
        $this->path = 'products';
    }

    public function index(): View
    {
        $user = Auth::user();
        $partners = [];

        if (in_array($user->role, ['god', 'admin', 'company'])) {
            $partners = Utils::map_collection(Partner::active());
        }

        return view('backoffice.'.$this->path.'.index', compact('partners'))
            ->with('path', $this->path);
    }

    public function data(Request $request): JsonResponse
    {
        try {
            $user = Auth::user();
            $filters = $request->get('filters') ?? [];

            $elements = $this->interface->filters($filters)
                ->with(['variants.prices'])
                ->orderBy('created_at', 'desc');

            if (in_array($user->role, ['partner', 'admin'])) {
                $partnerId = $user->partner_id;
                $elements->where(function ($q) use ($partnerId) {
                    $q->where('partner_id', $partnerId)
                        ->orWhereHas('resellerPartners', fn ($r) => $r->where('partners.id', $partnerId));
                });
            }

            return $this->editColumns(datatables()->of($elements), $this->route_name(__CLASS__), ['edit'])
                ->addColumn('is_reseller', function ($item) use ($user) {
                    if (! isset($user->partner_id)) {
                        return false;
                    }

                    return (int) $item->partner_id !== (int) $user->partner_id;
                })
                ->addColumn('created_at', function ($item) {
                    return Utils::data_long($item->created_at);
                })
                ->addColumn('product_code', function ($item) {
                    return '#'.$item->product_code;
                })
                ->addColumn('partner', function ($item) {
                    if (isset($item->partner)) {
                        return $item->partner->partner_name;
                    }

                    return ' -- ';
                })
                ->addColumn('category', function ($item) {
                    return $item->category->label ?? ' - ';
                })
                ->addColumn('pricing', function ($item) {
                    $main = $item->variants
                        ->whereNull('availability_id')
                        ->whereNull('special_schedule_id');

                    $variants = $main->isNotEmpty() ? $main : $item->variants;

                    $rows = $variants
                        ->sortBy('sort_order')
                        ->map(fn ($v) => e(($v->label ?? 'Variante').' '.Utils::price($v->full_price)))
                        ->implode('<br>');

                    return $rows ? '<small>'.$rows.'</small>' : ' - ';
                })
                ->addColumn('options', function ($item) {
                    return ' > ';
                })
                ->addColumn('status', function ($item) {
                    return view('backoffice.components.label', ['status' => $item->status()->status(), 'label' => $item->status()->label()])->render();
                })
                ->rawColumns(['status', 'pricing'])
                ->toJson();
        } catch (\Exception $e) {
            return $this->exception($e);
        }
    }

    public function store(StoreProductRequest $request): JsonResponse
    {
        $user = Auth::user();

        $data = [
            'label' => $request->get('label'),
            'is_active' => 0,
        ];

        if ($user->role === 'partner') {
            $data['partner_id'] = $user->partner_id;
        } elseif ($request->has('partner_id')) {
            $data['partner_id'] = $request->get('partner_id');
        }

        $product = $this->interface->store($data);

        return $this->success(['redirect' => route($this->path.'.show', $product->id)]);
    }

    public function show(int $id)
    {
        $model = $this->interface->find($id);
        $this->authorizeAccess($model);
        $model->loadMissing('features');

        $categories = Utils::map_collection(Category::where('is_active', 1));
        $languages = Language::where('is_active', 1)
            ->get()
            ->map(fn ($l) => ['id' => $l->id, 'label' => $l->custom_label ?? $l->label, 'iso_code' => $l->iso_code])
            ->values()
            ->toArray();
        $fieldTypes = CustomerFieldType::orderBy('sort_order')->get();
        $features = ProductFeature::orderBy('category')->orderBy('sort_order')->get()->groupBy('category');

        return view('backoffice.'.$this->path.'.show', compact('model', 'categories', 'languages', 'fieldTypes', 'features'))
            ->with('path', $this->path);
    }

    public function update(UpdateProductRequest $request, int $id): JsonResponse
    {
        try {
            $product = $this->interface->find($id);
            $this->authorizeAccess($product);

            match ($request->input('section')) {
                'settings' => $this->updateSettings($product, $request),
                'ecommerce' => $this->updateEcommerce($product, $request),
                'duration' => $this->updateDuration($product, $request),
                'categories' => $this->updateCategories($product, $request),
                'public' => $this->updatePublic($product, $request),
                'description' => $this->updateDescription($product, $request),
                'occupancy' => $this->updateOccupancy($product, $request),
                'long_description' => $this->updateLongDescription($product, $request),
                'features' => $this->updateFeatures($product, $request),
                'visit' => $this->updateVisit($product, $request),
                'billing' => $this->updateBilling($product, $request),
                'resellers' => $this->updateResellers($product, $request),
                default => throw new \Exception('Sezione non valida'),
            };

            return $this->success();
        } catch (\Exception $e) {
            return $this->exception($e, $request);
        }
    }

    private function updateSettings(Product $product, UpdateProductRequest $request): void
    {
        $data = ['label' => $request->label];
        if ($request->has('is_active')) {
            $data['is_active'] = $request->input('is_active', '0');
        }
        $this->interface->edit($product, $data);
    }

    private function updateEcommerce(Product $product, UpdateProductRequest $request): void
    {
        $product->setContentFields([
            'short_title' => $request->input('short_title'),
            'short_description' => $request->input('short_description'),
            'long_title' => $request->input('long_title'),
        ]);
    }

    private function updateDuration(Product $product, UpdateProductRequest $request): void
    {
        $days = (int) $request->input('duration_days', 0);
        $hours = (int) $request->input('duration_hours', 0);
        $minutes = (int) $request->input('duration_minutes', 0);

        $duration = ($days * 1440) + ($hours * 60) + $minutes;

        $bookingDeadline = $request->input('booking_deadline_minutes');

        $this->interface->edit($product, [
            'duration' => $duration,
            'duration_days' => $days,
            'duration_hours' => $hours,
            'duration_minutes' => $minutes,
            'booking_deadline_minutes' => $bookingDeadline === null || $bookingDeadline === '' ? null : (int) $bookingDeadline,
        ]);
    }

    private function updateCategories(Product $product, UpdateProductRequest $request): void
    {
        $data = [];
        if ($request->has('category_id')) {
            $data['category_id'] = $request->category_id ?: null;
        }
        if (! empty($data)) {
            $this->interface->edit($product, $data);
        }
    }

    private function updatePublic(Product $product, UpdateProductRequest $request): void
    {
        $product->setContentFields([
            'title' => $request->input('title'),
            'meta_title' => $request->meta_title,
            'meta_description' => $request->input('meta_description'),
            'meta_keywords' => $request->input('meta_keywords'),
        ]);
    }

    private function updateDescription(Product $product, UpdateProductRequest $request): void
    {
        $product->setContentFields([
            'description' => $request->input('description'),
        ]);
    }

    private function updateLongDescription(Product $product, UpdateProductRequest $request): void
    {
        $langId = $request->input('language_id');
        $locale = $langId ? Language::findOrFail($langId)->iso_code : null;

        $product->setContentFields([
            'long_description' => $request->input('long_description'),
        ], $locale);
    }

    private function updateOccupancy(Product $product, UpdateProductRequest $request): void
    {
        $maxTickets = $request->input('max_tickets_per_session');

        $this->interface->edit($product, [
            'occupancy' => (int) $request->input('occupancy'),
            'occupancy_for_price' => $request->boolean('occupancy_for_price'),
            'free_occupancy_rule' => $request->boolean('free_occupancy_rule'),
            'max_tickets_per_session' => $maxTickets === null || $maxTickets === '' ? null : (int) $maxTickets,
        ]);
    }

    private function updateFeatures(Product $product, UpdateProductRequest $request): void
    {
        $ids = array_map('intval', (array) $request->input('features', []));
        $product->features()->sync($ids);
    }

    private function updateVisit(Product $product, UpdateProductRequest $request): void
    {
        $this->interface->edit($product, [
            'support_email' => $request->input('support_email') ?: null,
        ]);

        $product->setContentFields([
            'visit_info' => $request->input('visit_info') ?? '',
        ]);
    }

    private function updateBilling(Product $product, UpdateProductRequest $request): void
    {
        $required = (bool) $request->input('invoice_required');

        if (! $required) {
            $this->interface->edit($product, [
                'invoice_required' => false,
                'bill_ticket_base' => false,
                'bill_presale' => false,
                'bill_miticko_commission' => false,
                'bill_bank_commission' => false,
            ]);

            return;
        }

        $ticketBase = (bool) $request->input('bill_ticket_base');

        $this->interface->edit($product, [
            'invoice_required' => true,
            'bill_ticket_base' => $ticketBase,
            'bill_presale' => (bool) $request->input('bill_presale'),
            // Se il biglietto base è on, le commissioni sono comprese e forzate on lato server (invariante).
            'bill_miticko_commission' => $ticketBase ? true : (bool) $request->input('bill_miticko_commission'),
            'bill_bank_commission' => $ticketBase ? true : (bool) $request->input('bill_bank_commission'),
        ]);
    }

    private function updateResellers(Product $product, UpdateProductRequest $request): void
    {
        $ids = collect($request->input('reseller_partner_ids', []))
            ->map(fn ($v) => (int) $v)
            ->filter(fn ($id) => $id > 0 && $id !== (int) $product->partner_id)
            ->unique()
            ->values()
            ->all();

        $product->resellerPartners()->sync($ids);
    }

    public function getVisitInfoTranslations(int $id): JsonResponse
    {
        try {
            $product = $this->interface->find($id);
            $this->authorizeAccess($product);
            $languages = Language::where('is_active', 1)->get();

            $data = $languages->map(fn ($lang) => [
                'language_id' => $lang->id,
                'language' => $lang->label,
                'iso_code' => $lang->iso_code,
                'visit_info' => $product->contentField('visit_info', $lang->iso_code) ?? '',
            ]);

            return $this->success(['data' => $data]);
        } catch (\Exception $e) {
            return $this->exception($e);
        }
    }

    public function saveVisitInfoTranslations(Request $request, int $id): JsonResponse
    {
        try {
            $product = $this->interface->find($id);
            $this->authorizeAccess($product);

            foreach ($request->input('translations', []) as $translation) {
                $lang = Language::find($translation['language_id']);
                if (! $lang) {
                    continue;
                }

                $product->setContentFields([
                    'visit_info' => $translation['visit_info'] ?? '',
                ], $lang->iso_code);
            }

            return $this->success();
        } catch (\Exception $e) {
            return $this->exception($e, $request);
        }
    }

    public function getPublicMetaTranslations(int $id): JsonResponse
    {
        try {
            $product = $this->interface->find($id);
            $this->authorizeAccess($product);
            $languages = Language::where('is_active', 1)->get();

            $data = $languages->map(fn ($lang) => [
                'language_id' => $lang->id,
                'language' => $lang->label,
                'iso_code' => $lang->iso_code,
                'title' => $product->contentField('title', $lang->iso_code) ?? '',
                'meta_title' => $product->contentField('meta_title', $lang->iso_code) ?? '',
                'meta_description' => $product->contentField('meta_description', $lang->iso_code) ?? '',
                'meta_keywords' => $product->contentField('meta_keywords', $lang->iso_code) ?? '',
            ]);

            return $this->success(['data' => $data]);
        } catch (\Exception $e) {
            return $this->exception($e);
        }
    }

    public function savePublicMetaTranslations(Request $request, int $id): JsonResponse
    {
        try {
            $product = $this->interface->find($id);
            $this->authorizeAccess($product);

            $allowed = ['title', 'meta_title', 'meta_description', 'meta_keywords'];

            foreach ($request->input('translations', []) as $translation) {
                $lang = Language::find($translation['language_id'] ?? null);
                if (! $lang) {
                    continue;
                }

                $payload = [];
                foreach ($allowed as $field) {
                    if (array_key_exists($field, $translation)) {
                        $payload[$field] = $translation[$field] ?? '';
                    }
                }
                if ($payload) {
                    $product->setContentFields($payload, $lang->iso_code);
                }
            }

            return $this->success();
        } catch (\Exception $e) {
            return $this->exception($e, $request);
        }
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        try {
            $product = $this->interface->find($id);
            $this->authorizeAccess($product);

            $hasOrders = OrderProduct::where('product_id', $id)->exists();
            if ($hasOrders) {
                return $this->error(['message' => 'Non è possibile eliminare il prodotto perché sono presenti prenotazioni associate.']);
            }

            \DB::transaction(function () use ($id, $product) {
                $linkIds = ProductLink::where('product_id', $id)->pluck('id');
                $faqIds = ProductFaq::where('product_id', $id)->pluck('id');
                $variantIds = ProductVariant::where('product_id', $id)->pluck('id');

                LanguageContent::where('entity_type', Product::class)->where('entity_id', $id)->delete();
                LanguageContent::where('entity_type', ProductLink::class)->whereIn('entity_id', $linkIds)->delete();
                LanguageContent::where('entity_type', ProductFaq::class)->whereIn('entity_id', $faqIds)->delete();
                LanguageContent::where('entity_type', ProductVariant::class)->whereIn('entity_id', $variantIds)->delete();

                Media::where('mediable_type', Product::class)->where('mediable_id', $id)->delete();

                ProductLink::where('product_id', $id)->delete();
                ProductFaq::where('product_id', $id)->delete();
                ProductRelated::where('product_id', $id)->orWhere('related_product_id', $id)->delete();
                ProductCustomerField::where('product_id', $id)->delete();

                $product->delete();
            });

            return $this->success(['redirect' => route($this->path.'.index')]);
        } catch (\Exception $e) {
            return $this->exception($e, $request);
        }
    }

    public function storeVariant(Request $request, int $id): JsonResponse
    {
        try {
            $product = $this->interface->find($id);
            $this->authorizeAccess($product);

            $data = $request->validate([
                'label' => 'required|string|max:255',
                'description' => 'nullable|string|max:500',
                'max_quantity' => 'nullable|integer|min:1',
                'prices' => 'required|array|min:1',
                'prices.*.label' => 'required|string|max:255',
                'prices.*.price' => 'required|numeric|min:0',
                'prices.*.vat_rate_id' => 'required|integer|exists:vat_rates,id',
            ]);

            $maxOrder = $product->variants()->max('sort_order') ?? 0;

            $variant = $product->variants()->create([
                'label' => $data['label'],
                'description' => $data['description'] ?? null,
                'max_quantity' => $data['max_quantity'] ?? null,
                'sort_order' => $maxOrder + 1,
            ]);

            foreach ($data['prices'] as $row) {
                $variant->prices()->create([
                    'label' => $row['label'],
                    'price' => $row['price'],
                    'vat_rate_id' => $row['vat_rate_id'],
                ]);
            }

            return $this->success();
        } catch (\Exception $e) {
            return $this->exception($e, $request);
        }
    }

    public function updateVariant(Request $request, int $id, int $variantId): JsonResponse
    {
        try {
            $product = $this->interface->find($id);
            $this->authorizeAccess($product);

            $data = $request->validate([
                'label' => 'required|string|max:255',
                'description' => 'nullable|string|max:500',
                'max_quantity' => 'nullable|integer|min:1',
                'prices' => 'required|array|min:1',
                'prices.*.id' => 'nullable|integer',
                'prices.*.label' => 'required|string|max:255',
                'prices.*.price' => 'required|numeric|min:0',
                'prices.*.vat_rate_id' => 'required|integer|exists:vat_rates,id',
            ]);

            $variant = ProductVariant::where('product_id', $id)->findOrFail($variantId);
            $variant->update([
                'label' => $data['label'],
                'description' => $data['description'] ?? null,
                'max_quantity' => $data['max_quantity'] ?? null,
            ]);

            $keptIds = collect($data['prices'])->pluck('id')->filter()->values();
            $variant->prices()->whereNotIn('id', $keptIds)->delete();

            $savedPrices = [];
            foreach ($data['prices'] as $row) {
                if (! empty($row['id'])) {
                    ProductVariantPrice::where('id', $row['id'])->update([
                        'label' => $row['label'],
                        'price' => $row['price'],
                        'vat_rate_id' => $row['vat_rate_id'],
                    ]);
                    $savedPrices[] = ['id' => (int) $row['id']];
                } else {
                    $newPrice = $variant->prices()->create([
                        'label' => $row['label'],
                        'price' => $row['price'],
                        'vat_rate_id' => $row['vat_rate_id'],
                    ]);
                    $savedPrices[] = ['id' => $newPrice->id];
                }
            }

            return $this->success(['response' => 'success', 'prices' => $savedPrices]);
        } catch (\Exception $e) {
            return $this->exception($e, $request);
        }
    }

    public function destroyVariant(int $id, int $variantId): JsonResponse
    {
        try {
            $product = $this->interface->find($id);
            $this->authorizeAccess($product);

            $variant = ProductVariant::where('product_id', $id)->findOrFail($variantId);
            $variant->prices()->delete();
            $variant->delete();

            return $this->success();
        } catch (\Exception $e) {
            return $this->exception($e);
        }
    }

    public function reorderVariants(Request $request, int $id): JsonResponse
    {
        try {
            $product = $this->interface->find($id);
            $this->authorizeAccess($product);

            $request->validate(['ordered_ids' => 'required|array']);

            foreach ($request->ordered_ids as $index => $variantId) {
                ProductVariant::where('id', $variantId)
                    ->where('product_id', $id)
                    ->update(['sort_order' => $index + 1]);
            }

            return $this->success();
        } catch (\Exception $e) {
            return $this->exception($e, $request);
        }
    }

    public function getVariantTranslations(int $id, int $variantId): JsonResponse
    {
        try {
            $variant = ProductVariant::where('product_id', $id)->findOrFail($variantId);
            $languages = Language::where('is_active', 1)->get();

            $data = $languages->map(fn ($lang) => [
                'language_id' => $lang->id,
                'language' => $lang->label,
                'iso_code' => $lang->iso_code,
                'label' => $lang->iso_code === 'it'
                    ? $variant->label
                    : ($variant->contentField('label', $lang->iso_code) ?? ''),
                'description' => $lang->iso_code === 'it'
                    ? $variant->description
                    : ($variant->contentField('description', $lang->iso_code) ?? ''),
            ]);

            return $this->success(['data' => $data]);
        } catch (\Exception $e) {
            return $this->exception($e);
        }
    }

    public function saveVariantTranslations(Request $request, int $id, int $variantId): JsonResponse
    {
        try {
            $variant = ProductVariant::where('product_id', $id)->findOrFail($variantId);

            foreach ($request->input('translations', []) as $translation) {
                $lang = Language::find($translation['language_id']);
                if (! $lang) {
                    continue;
                }

                if ($lang->iso_code === 'it') {
                    $variant->update([
                        'label' => $translation['label'] ?? $variant->label,
                        'description' => $translation['description'] ?? $variant->description,
                    ]);
                    $variant->refresh();
                } else {
                    $variant->setContentFields([
                        'label' => $translation['label'] ?? '',
                        'description' => $translation['description'] ?? '',
                    ], $lang->iso_code);
                }
            }

            return $this->success();
        } catch (\Exception $e) {
            return $this->exception($e, $request);
        }
    }

    public function syncWooCommerce(int $id): JsonResponse
    {
        try {
            $product = $this->interface->find($id);
            $this->authorizeAccess($product);

            $company = $product->partner?->company;

            if (! $company || ! $company->has_woocommerce) {
                return $this->error(['message' => 'L\'azienda non ha il plugin WooCommerce attivo']);
            }

            if (! $company->endpoint_woocommerce) {
                return $this->error(['message' => 'Endpoint WooCommerce non configurato per questa azienda']);
            }

            SyncProductToWooCommerce::dispatch($product, $company);

            return $this->success(['message' => 'Sincronizzazione avviata']);
        } catch (\Exception $e) {
            return $this->exception($e);
        }
    }

    private function authorizeAccess($product): void
    {
        $user = Auth::user();

        if (in_array($user->role, ['god', 'admin'])) {
            return;
        }

        if ($user->role === 'partner') {
            if ((int) $product->partner_id === (int) $user->partner_id) {
                return;
            }

            if ($product->resellerPartners()->where('partners.id', $user->partner_id)->exists()) {
                return;
            }

            abort(403);
        }
    }

    private function isResellerContext(Product $product): bool
    {
        $user = Auth::user();

        if (! $user || $user->role !== 'partner' || empty($user->partner_id)) {
            return false;
        }

        return (int) $product->partner_id !== (int) $user->partner_id;
    }

    private function assertOwnerOnly(Product $product): void
    {
        if ($this->isResellerContext($product)) {
            abort(403, 'Sezione modificabile solo dal proprietario del prodotto.');
        }
    }
}
