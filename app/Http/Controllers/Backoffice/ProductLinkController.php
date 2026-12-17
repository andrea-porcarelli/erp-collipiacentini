<?php

namespace App\Http\Controllers\Backoffice;

use App\Interfaces\ProductLinkInterface;
use App\Models\Language;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ProductLinkController extends CrudController
{
    public ProductLinkInterface $interface;

    public string $path = 'product-links';

    public function __construct(ProductLinkInterface $interface)
    {
        $this->interface = $interface;
    }

    private function authorizeProduct(int $productId): Product
    {
        $product = Product::findOrFail($productId);
        $user = Auth::user();
        abort_unless($user?->can('products.manage'), 403);
        if ($user->isPartnerUser() && (int) $product->partner_id !== (int) $user->partner_id) {
            abort(403);
        }

        return $product;
    }

    public function index(int $productId): JsonResponse
    {
        try {
            $this->authorizeProduct($productId);
            $links = $this->interface->filters(['product_id' => $productId])
                ->get()
                ->map(fn ($link) => [
                    'id' => $link->id,
                    'label' => $link->label,
                    'link' => $link->link,
                ]);

            return $this->success(['data' => $links]);
        } catch (\Exception $e) {
            return $this->exception($e);
        }
    }

    public function store(Request $request, int $productId): JsonResponse
    {
        try {
            $this->authorizeProduct($productId);
            $request->validate([
                'label' => 'required|string|max:255',
                'link' => 'required|url|max:255',
            ], [
                'label.required' => 'Il nome del link è obbligatorio.',
                'label.max' => 'Il nome del link non può superare i :max caratteri.',
                'link.required' => "L'URL è obbligatorio.",
                'link.url' => "L'URL deve essere completo e iniziare con http:// o https:// (es. https://www.esempio.it).",
                'link.max' => "L'URL non può superare i :max caratteri.",
            ]);

            $link = $this->interface->store([
                'product_id' => $productId,
                'label' => $request->input('label'),
                'link' => $request->input('link'),
            ]);

            return $this->success([
                'id' => $link->id,
                'label' => $link->label,
                'link' => $link->link,
            ]);
        } catch (\Exception $e) {
            return $this->exception($e, $request);
        }
    }

    public function update(Request $request, int $productId, int $linkId): JsonResponse
    {
        try {
            $this->authorizeProduct($productId);
            $request->validate([
                'label' => 'required|string|max:255',
                'link' => 'required|url|max:255',
            ], [
                'label.required' => 'Il nome del link è obbligatorio.',
                'label.max' => 'Il nome del link non può superare i :max caratteri.',
                'link.required' => "L'URL è obbligatorio.",
                'link.url' => "L'URL deve essere completo e iniziare con http:// o https:// (es. https://www.esempio.it).",
                'link.max' => "L'URL non può superare i :max caratteri.",
            ]);

            $link = $this->interface->find($linkId);
            abort_if((int) $link->product_id !== $productId, 403);

            $this->interface->edit($link, [
                'label' => $request->input('label'),
                'link' => $request->input('link'),
            ]);

            $link->refresh();

            return $this->success([
                'id' => $link->id,
                'label' => $link->label,
                'link' => $link->link,
            ]);
        } catch (\Exception $e) {
            return $this->exception($e, $request);
        }
    }

    public function destroy(int $productId, int $linkId): JsonResponse
    {
        try {
            $this->authorizeProduct($productId);
            $link = $this->interface->find($linkId);
            abort_if((int) $link->product_id !== $productId, 403);
            $this->interface->remove($linkId);

            return $this->success();
        } catch (\Exception $e) {
            return $this->exception($e);
        }
    }

    public function getTranslations(int $productId, int $linkId): JsonResponse
    {
        try {
            $this->authorizeProduct($productId);
            $link = $this->interface->find($linkId);
            abort_if((int) $link->product_id !== $productId, 403);
            $languages = Language::where('is_active', 1)->get();

            $data = $languages->map(fn ($lang) => [
                'language_id' => $lang->id,
                'language' => $lang->label,
                'iso_code' => $lang->iso_code,
                'label' => $lang->iso_code === 'it'
                    ? $link->label
                    : ($link->contentField('label', $lang->iso_code) ?? ''),
                'link' => $lang->iso_code === 'it'
                    ? $link->link
                    : ($link->contentField('link', $lang->iso_code) ?? ''),
            ]);

            return $this->success(['data' => $data]);
        } catch (\Exception $e) {
            return $this->exception($e);
        }
    }

    public function saveTranslations(Request $request, int $productId, int $linkId): JsonResponse
    {
        try {
            $this->authorizeProduct($productId);
            $link = $this->interface->find($linkId);
            abort_if((int) $link->product_id !== $productId, 403);

            foreach ($request->input('translations', []) as $translation) {
                $lang = Language::find($translation['language_id']);
                if (! $lang) {
                    continue;
                }

                if ($lang->iso_code === 'it') {
                    $this->interface->edit($link, [
                        'label' => $translation['label'] ?? $link->label,
                        'link' => $translation['link'] ?? $link->link,
                    ]);
                    $link->refresh();
                } else {
                    $link->setContentFields([
                        'label' => $translation['label'] ?? '',
                        'link' => $translation['link'] ?? '',
                    ], $lang->iso_code);
                }
            }

            return $this->success();
        } catch (\Exception $e) {
            return $this->exception($e, $request);
        }
    }
}
