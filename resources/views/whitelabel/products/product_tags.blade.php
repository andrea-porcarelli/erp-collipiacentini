<div class="d-flex gap-3 product-tags">
    <x-supporting-text icon="fa-regular fa-ticket-perforated" :message="Utils::price($product->lowest_price_with_commission)" />
    <x-supporting-text icon="fa-regular fa-clock-three" :message="$product->duration .' min'" />
    @if($product->category)
        <x-supporting-text :icon="$product->category->icon ?: 'fa-regular fa-flag-swallowtail'" :message="$product->category->label" />
    @endif
</div>
