<?php

namespace App\Http\Controllers\Backoffice;

use App\Http\Controllers\Backoffice\Requests\StorePartnerRequest;
use App\Interfaces\PartnerInterface;
use App\Models\Language;
use App\Models\Media;
use App\Models\Partner;
use App\Models\PartnerBilling;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Foundation\Validation\ValidatesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PartnerController extends CrudController
{
    use AuthorizesRequests, ValidatesRequests;

    public PartnerInterface $interface;

    public string $path;

    /**
     * Campi traducibili del Partner salvati nella tabella `language_contents`.
     * I 3 documenti legali richiedono ruolo `god`; `description_short` è aperto a tutti.
     */
    private const TRANSLATABLE_FIELDS = [
        'description_short' => ['restricted' => false],
        'hero_title' => ['restricted' => false],
        'hero_subtitle' => ['restricted' => false],
        'contacts_content' => ['restricted' => false],
        'privacy_policy' => ['restricted' => true],
        'cookie_policy' => ['restricted' => true],
        'terms_conditions' => ['restricted' => true],
    ];

    public function __construct(PartnerInterface $interface)
    {
        $this->interface = $interface;
        $this->path = 'partners';
    }

    public function index(): View
    {
        return view('backoffice.'.$this->path.'.index')
            ->with('path', $this->path);
    }

    public function show(int $id): View
    {
        $model = $this->interface->find($id);
        $this->ensurePartnerAccessible($model);
        $model->loadMissing('billing', 'logo');
        $hasOrders = $model->orders()->exists();
        $pluginVersion = $this->readPluginVersion();

        return view('backoffice.'.$this->path.'.show', compact('model', 'hasOrders', 'pluginVersion'))
            ->with('path', $this->path);
    }

    /**
     * Legge il campo `Version:` dall'header di `miticko/miticko.php` dentro
     * lo zip shipped. Cache per mtime del file: si invalida da sé quando
     * sostituisci lo zip (vedi `WpPluginService`).
     */
    private function readPluginVersion(): ?string
    {
        $path = storage_path('app/wp-plugin/miticko-latest.zip');
        if (! is_file($path)) {
            return null;
        }

        return Cache::remember(
            'wp-plugin:version:'.filemtime($path),
            now()->addDay(),
            function () use ($path) {
                $zip = new \ZipArchive;
                if ($zip->open($path) !== true) {
                    return null;
                }
                $header = $zip->getFromName('miticko/miticko.php') ?: '';
                $zip->close();

                return preg_match('/^\s*\*\s*Version:\s*(\S+)/mi', $header, $m) ? $m[1] : null;
            }
        );
    }

    public function settings(): View
    {
        $partnerId = Auth::user()->partner_id;

        if (! $partnerId) {
            abort(404);
        }

        return $this->show($partnerId);
    }

    public function uploadLogo(Request $request, Partner $partner): JsonResponse
    {
        $this->ensurePartnerAccessible($partner);
        $request->validate([
            'image' => 'required|image|mimes:jpg,jpeg,png,webp|max:2048',
        ]);

        if ($existing = $partner->logo()->first()) {
            Storage::disk('public')->delete($existing->file_path);
            $existing->delete();
        }

        $file = $request->file('image');
        $path = $file->store("partners/{$partner->id}", 'public');

        $media = Media::create([
            'mediable_type' => Partner::class,
            'mediable_id' => $partner->id,
            'media_type' => 'logo',
            'file_name' => $file->getClientOriginalName(),
            'file_path' => $path,
            'file_type' => $file->getMimeType(),
            'file_size' => $file->getSize(),
        ]);

        return response()->json([
            'id' => $media->id,
            'file_name' => $media->file_name,
            'url' => asset('storage/'.$media->file_path),
        ]);
    }

    public function deleteLogo(Partner $partner): JsonResponse
    {
        $this->ensurePartnerAccessible($partner);
        if ($logo = $partner->logo()->first()) {
            Storage::disk('public')->delete($logo->file_path);
            $logo->delete();
        }

        return response()->json(['ok' => true]);
    }

    public function store(StorePartnerRequest $request): JsonResponse
    {
        $partner = $this->interface->store([
            'partner_name' => $request->get('partner_name'),
            'partner_code' => Str::upper(Str::substr(Str::slug($request->get('partner_name')), 0, 5)),
            'has_notify' => 0,
            'email_notify' => '',
            'is_active' => 0,
        ]);

        return $this->success(['redirect' => route($this->path.'.show', $partner->id)]);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        try {
            $partner = $this->interface->find($id);
            $this->ensurePartnerAccessible($partner);

            match ($request->input('section')) {
                'info' => $this->updateInfo($partner, $request),
                'sale' => $this->updateSale($partner, $request),
                'contatti' => $this->updateContatti($partner, $request),
                'commissions' => $this->interface->edit($partner, [
                    'commission_presale_threshold_high' => $request->input('commission_presale_threshold_high'),
                    'commission_presale_high' => $request->input('commission_presale_high'),
                    'commission_presale_high_vat' => $request->input('commission_presale_high_vat'),
                    'commission_presale_threshold_low' => $request->input('commission_presale_threshold_low'),
                    'commission_presale_low' => $request->input('commission_presale_low'),
                    'commission_presale_low_vat' => $request->input('commission_presale_low_vat'),
                    'commission_miticko_fixed' => $request->input('commission_miticko_fixed'),
                    'commission_miticko_fixed_vat' => $request->input('commission_miticko_fixed_vat'),
                    'commission_miticko_variable' => $request->input('commission_miticko_variable'),
                    'commission_miticko_variable_vat' => $request->input('commission_miticko_variable_vat'),
                    'commission_payment' => $request->input('commission_payment'),
                    'commission_payment_vat' => $request->input('commission_payment_vat'),
                ]),
                'billing' => $this->updateBilling($partner, $request),
                'translatable' => $this->updateTranslatable($partner, $request),
                default => throw new \Exception('Sezione non valida'),
            };

            return $this->success();
        } catch (\Exception $e) {
            return $this->exception($e, $request);
        }
    }

    private function updateInfo(Partner $partner, Request $request): void
    {
        $hasOrders = $partner->orders()->exists();
        $newCode = $request->input('partner_code');

        if ($hasOrders && $request->has('partner_code') && $newCode !== $partner->partner_code) {
            throw new \Exception('Il codice partner non può essere modificato: esistono già ordini registrati.');
        }

        $this->interface->edit($partner, [
            'partner_name' => $request->input('partner_name'),
            'partner_code' => $hasOrders ? $partner->partner_code : $newCode,
            'is_active' => (int) $request->input('is_active'),
        ]);
    }

    /**
     * Salva i campi della tab Contatti: testo libero (contacts_content)
     * + i tre campi diretti (email_notify, phone_number, structure_address).
     */
    private function updateContatti(Partner $partner, Request $request): void
    {
        $this->interface->edit($partner, [
            'email_notify' => $request->input('email_notify'),
            'phone_number' => $request->input('phone_number'),
            'structure_address' => $request->input('structure_address'),
        ]);

        $this->updateTranslatable($partner, $request);
    }

    /**
     * Sezione Fatturazione: scelta "chi gestisce" + anagrafica fiscale/contatti del Partner.
     * I campi email_notify e phone_number vivono su Partner; il resto su PartnerBilling.
     */
    private function updateBilling(Partner $partner, Request $request): void
    {
        $managedBy = in_array($request->input('billing_managed_by'), [
            Partner::BILLING_MANAGED_BY_MITICKO,
            Partner::BILLING_MANAGED_BY_PARTNER,
        ], true) ? $request->input('billing_managed_by') : Partner::BILLING_MANAGED_BY_PARTNER;

        $this->interface->edit($partner, [
            'billing_managed_by' => $managedBy,
            'email_notify' => $request->input('email_notify'),
            'phone_number' => $request->input('phone_number'),
        ]);

        PartnerBilling::updateOrCreate(
            ['partner_id' => $partner->id],
            $request->only([
                'legal_name', 'vat_number', 'tax_code',
                'street_address', 'postal_code', 'city', 'province', 'country',
                'pec_email', 'sdi_code',
            ]),
        );
    }

    public function generateToken(int $id): JsonResponse
    {
        try {
            $partner = $this->interface->find($id);
            $this->ensurePartnerAccessible($partner);
            $token = Str::random(64);
            $this->interface->edit($partner, ['token' => $token]);

            return $this->success(['token' => $token]);
        } catch (\Exception $e) {
            return $this->exception($e);
        }
    }

    private function updateSale(Partner $partner, Request $request): void
    {
        $this->validate($request, [
            'domain_name' => [
                'nullable',
                'string',
                Rule::unique('partners', 'domain_name')->ignore($partner->id),
            ],
            'css_style' => ['nullable', Rule::in(array_keys(Partner::CSS_STYLES))],
            'default_layout_mode' => ['nullable', Rule::in(Partner::LAYOUT_MODES)],
            'wordpress_endpoint' => ['nullable', 'url', 'max:255'],
        ], [
            'domain_name.unique' => 'Il dominio inserito è già associato a un altro partner',
            'css_style.in' => 'Stile CSS non valido',
            'default_layout_mode.in' => 'Layout di default non valido',
            'wordpress_endpoint.url' => 'L\'URL del sito WordPress non è valido',
        ]);

        $this->interface->edit($partner, [
            'sale_method' => $request->input('sale_method'),
            'domain_name' => $request->input('domain_name') ?: null,
            'css_style' => $request->input('css_style') ?: 'Miticko',
            'default_layout_mode' => $request->input('default_layout_mode') ?: 'light',
            'wordpress_endpoint' => $request->input('wordpress_endpoint') ?: null,
        ]);
    }

    public function generateWebhookSecret(int $id): JsonResponse
    {
        try {
            $partner = $this->interface->find($id);
            $this->ensurePartnerAccessible($partner);
            $secret = Str::random(64);
            $this->interface->edit($partner, ['wordpress_webhook_secret' => $secret]);

            return $this->success(['wordpress_webhook_secret' => $secret]);
        } catch (\Exception $e) {
            return $this->exception($e);
        }
    }

    /**
     * Streama al partner lo zip del plugin WordPress gia' preconfigurato con
     * le sue credenziali: apre `storage/app/wp-plugin/miticko-latest.zip` (shipped
     * nel repo), inietta `miticko/includes/miticko-partner-config.php` con i
     * define MITICKO_PREINSTALLED_* (api_key, webhook_secret) + il default
     * MITICKO_API_BASE produzione, e serve lo zip risultante come download.
     *
     * Il partner installa su WordPress: all'attivazione il plugin popola le
     * wp_options vuote leggendo quelle costanti (vedi class-miticko-preconfig.php).
     */
    public function downloadPlugin(int $id)
    {
        $partner = $this->interface->find($id);
        $this->ensurePartnerAccessible($partner);

        if (empty($partner->token) || empty($partner->wordpress_webhook_secret)) {
            abort(422, 'Genera prima la chiave API e la chiave segreta webhook');
        }

        $sourcePath = storage_path('app/wp-plugin/miticko-latest.zip');
        if (! is_file($sourcePath)) {
            abort(500, 'Plugin WordPress non disponibile sul server');
        }

        $tmpDir = storage_path('app/tmp');
        if (! is_dir($tmpDir) && ! mkdir($tmpDir, 0755, true) && ! is_dir($tmpDir)) {
            abort(500, 'Impossibile creare la cartella temporanea');
        }

        $tmpPath = tempnam($tmpDir, 'miticko-plugin-').'.zip';
        if (! copy($sourcePath, $tmpPath)) {
            abort(500, 'Impossibile preparare il plugin');
        }

        $zip = new \ZipArchive;
        if ($zip->open($tmpPath) !== true) {
            @unlink($tmpPath);
            abort(500, 'Archivio plugin corrotto');
        }

        $config = $this->buildPartnerPluginConfig($partner);
        $zip->addFromString('miticko/includes/miticko-partner-config.php', $config);

        $pluginHeader = $zip->getFromName('miticko/miticko.php') ?: '';
        $version = preg_match('/^\s*\*\s*Version:\s*(\S+)/mi', $pluginHeader, $m) ? $m[1] : null;

        $zip->close();

        $partnerSlug = Str::slug($partner->partner_code ?? $partner->partner_name ?? ('partner-'.$partner->id));
        $downloadName = $version
            ? sprintf('miticko-v%s-%s.zip', $version, $partnerSlug)
            : sprintf('miticko-%s.zip', $partnerSlug);

        return response()->download($tmpPath, $downloadName, [
            'Content-Type' => 'application/zip',
        ])->deleteFileAfterSend(true);
    }

    private function buildPartnerPluginConfig(Partner $partner): string
    {
        // Esporto come var_export: nessun escaping manuale, gestisce in automatico
        // apici e caratteri speciali. Produce stringa PHP sintatticamente valida.
        $apiKey = var_export((string) $partner->token, true);
        $webhookSecret = var_export((string) $partner->wordpress_webhook_secret, true);
        $apiBase = var_export(rtrim(config('app.url'), '/').'/api/v1', true);
        $partnerName = var_export((string) $partner->partner_name, true);
        $generatedAt = now()->toIso8601String();

        return <<<PHP
<?php
/**
 * Preconfigurazione per: {$partner->partner_name}
 * Generato da Miticko ERP il {$generatedAt}
 *
 * Questo file viene iniettato nello zip del plugin al momento del download
 * dal backoffice. Il plugin lo carica all'avvio (vedi miticko.php) e lo usa
 * per impostare le credenziali del partner senza doverle inserire a mano.
 *
 * Non modificare: viene rigenerato ad ogni download.
 */

if (! defined('ABSPATH')) {
    exit;
}

// Default API base produzione. Il partner puo' sovrascrivere definendo
// MITICKO_API_BASE in wp-config.php prima dell'attivazione del plugin
// (first-wins): utile in ambienti dev/staging.
if (! defined('MITICKO_API_BASE')) {
    define('MITICKO_API_BASE', {$apiBase});
}

// Credenziali per-partner trasferite in wp_options da Miticko_Preconfig::apply_options()
// su register_activation_hook. Non sovrascrivono valori gia' presenti nelle options.
define('MITICKO_PREINSTALLED_API_KEY', {$apiKey});
define('MITICKO_PREINSTALLED_WEBHOOK_SECRET', {$webhookSecret});
define('MITICKO_PREINSTALLED_PARTNER_NAME', {$partnerName});
define('MITICKO_PREINSTALLED_AUTO_ENABLE', true);
PHP;
    }

    /**
     * Salva i contenuti italiani dei campi traducibili presenti nel request
     * (description_short, privacy_policy, cookie_policy, terms_conditions).
     * I 3 campi legali richiedono ruolo `god`.
     */
    private function updateTranslatable(Partner $partner, Request $request): void
    {
        $fields = [];
        foreach (self::TRANSLATABLE_FIELDS as $field => $meta) {
            if (! $request->exists($field)) {
                continue;
            }
            if ($meta['restricted']) {
                $this->ensureMiticko();
            }
            $fields[$field] = (string) ($request->input($field) ?? '');
        }

        if (! empty($fields)) {
            $partner->setContentFields($fields, 'it');
        }
    }

    public function getFieldTranslations(int $id, string $field): JsonResponse
    {
        try {
            $this->authorizeField($field);

            $partner = $this->interface->find($id);
            $this->ensurePartnerAccessible($partner);
            $languages = Language::where('is_active', 1)->get();

            $data = $languages->map(fn ($lang) => [
                'language_id' => $lang->id,
                'language' => $lang->label,
                'iso_code' => $lang->iso_code,
                'value' => $partner->contentField($field, $lang->iso_code) ?? '',
            ]);

            return $this->success(['data' => $data]);
        } catch (\Exception $e) {
            return $this->exception($e);
        }
    }

    public function saveFieldTranslations(Request $request, int $id, string $field): JsonResponse
    {
        try {
            $this->authorizeField($field);

            $partner = $this->interface->find($id);
            $this->ensurePartnerAccessible($partner);

            foreach ($request->input('translations', []) as $translation) {
                $lang = Language::find($translation['language_id'] ?? null);
                if (! $lang) {
                    continue;
                }

                $partner->setContentFields([
                    $field => (string) ($translation['value'] ?? ''),
                ], $lang->iso_code);
            }

            return $this->success();
        } catch (\Exception $e) {
            return $this->exception($e, $request);
        }
    }

    private function authorizeField(string $field): void
    {
        if (! array_key_exists($field, self::TRANSLATABLE_FIELDS)) {
            throw new \Exception('Campo traducibile non valido');
        }
        if (self::TRANSLATABLE_FIELDS[$field]['restricted']) {
            $this->ensureMiticko();
        }
    }

    private function ensureMiticko(): void
    {
        if (! Auth::user()?->isMiticko()) {
            abort(403, 'Operazione riservata agli operatori Miticko.');
        }
    }

    /**
     * Gate su ogni operazione partner-centrica: richiede il permesso
     * `partners.manage` e, per i partner-user, confina l'azione al proprio
     * partner_id.
     */
    private function ensurePartnerAccessible(Partner $partner): void
    {
        $user = Auth::user();
        abort_unless($user?->can('partners.manage'), 403);

        if ($user->isPartnerUser() && (int) $partner->id !== (int) $user->partner_id) {
            abort(403);
        }
    }

    public function data(Request $request): JsonResponse
    {
        try {
            $current = Auth::user();
            abort_unless($current?->can('partners.manage'), 403);

            $filters = $request->get('filters') ?? [];

            $elements = $this->interface->filters($filters)
                ->with('billing')
                ->when($current->isPartnerUser(), fn ($q) => $q->where('id', (int) $current->partner_id))
                ->orderByDesc('id');

            return $this->editColumns(datatables()->of($elements), $this->route_name(__CLASS__), ['edit', 'report', 'status'])
                ->addColumn('partner_code', function ($item) {
                    return (string) $item->partner_code;
                })
                ->addColumn('domain', function ($item) {
                    if (! $item->domain_name) {
                        return '—';
                    }
                    $url = preg_match('#^https?://#i', $item->domain_name)
                        ? $item->domain_name
                        : 'https://'.$item->domain_name;

                    return '<a href="'.e($url).'" target="_blank" rel="noopener noreferrer">'
                        .e($item->domain_name)
                        .' <i class="fa-regular fa-arrow-up-right-from-square ms-1 small"></i></a>';
                })
                ->addColumn('contacts', function ($item) {
                    $lines = [];
                    if ($item->email_notify) {
                        $lines[] = '<i class="fa-regular fa-envelope text-secondary me-1"></i>'.e($item->email_notify);
                    }
                    if ($item->billing?->pec_email) {
                        $lines[] = '<i class="fa-regular fa-shield-check text-secondary me-1"></i>'.e($item->billing->pec_email).' <span class="text-secondary small">(PEC)</span>';
                    }
                    $addressParts = array_filter([
                        $item->billing?->street_address,
                        trim(($item->billing?->postal_code ?? '').' '.($item->billing?->city ?? '')),
                        $item->billing?->province,
                    ]);
                    if (! empty($addressParts)) {
                        $lines[] = '<i class="fa-regular fa-location-dot text-secondary me-1"></i>'.e(implode(', ', $addressParts));
                    }

                    return empty($lines) ? '—' : implode('<br>', $lines);
                })
                ->addColumn('commissions', function ($item) {
                    $rows = [];
                    $thresholdHigh = $item->commission_presale_threshold_high;
                    $thresholdLow = $item->commission_presale_threshold_low;
                    if (! is_null($item->commission_presale_high) || ! is_null($thresholdHigh)) {
                        $rows[] = 'Prevendita > '.self::fmtEuro($thresholdHigh).': '.self::fmtEuro($item->commission_presale_high);
                    }
                    if (! is_null($item->commission_presale_low) || ! is_null($thresholdLow)) {
                        $rows[] = 'Prevendita < '.self::fmtEuro($thresholdLow).': '.self::fmtEuro($item->commission_presale_low);
                    }
                    if (! is_null($item->commission_miticko_fixed) || ! is_null($item->commission_miticko_variable)) {
                        $rows[] = 'Commissione: '
                            .self::fmtEuro($item->commission_miticko_fixed).' fissa + '
                            .self::fmtPercent($item->commission_miticko_variable).' %';
                    }
                    if (! is_null($item->commission_payment)) {
                        $rows[] = 'Pagamento: '.self::fmtPercent($item->commission_payment);
                    }

                    return empty($rows) ? '<span class="text-secondary">—</span>' : implode('<br>', $rows);
                })
                ->rawColumns(['status', 'domain', 'contacts', 'commissions'])
                ->toJson();
        } catch (\Exception $e) {
            return $this->exception($e);
        }
    }

    private static function fmtEuro($value): string
    {
        return is_null($value) ? '—' : number_format((float) $value, 2, ',', '.').' €';
    }

    private static function fmtPercent($value): string
    {
        return is_null($value) ? '—' : rtrim(rtrim(number_format((float) $value, 2, ',', '.'), '0'), ',').' %';
    }
}
