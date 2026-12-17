<?php

namespace App\Http\Controllers\Backoffice;

use App\Http\Controllers\Controller;
use App\Models\ProductVariantPrice;
use App\Models\VatRate;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class SettingsController extends Controller
{
    private const MANAGED_ROLES = [
        'miticko-admin' => 'Miticko Admin',
        'miticko-collaboratore' => 'Miticko Collaboratore',
        'partner-admin' => 'Partner Admin',
        'partner-collaboratore' => 'Partner Collaboratore',
    ];

    public function index(): View
    {
        $this->ensureGod();

        $vatRates = VatRate::orderBy('sort_order')->get();
        $inUseIds = ProductVariantPrice::whereNotNull('vat_rate_id')
            ->distinct()
            ->pluck('vat_rate_id')
            ->all();
        $miticko = config('fatturapa.miticko');

        return view('backoffice.settings.index', [
            'vatRates' => $vatRates,
            'inUseIds' => $inUseIds,
            'miticko' => $miticko,
            'permissionMatrix' => $this->permissionMatrix(),
        ]);
    }

    public function updateRolePermissions(Request $request): JsonResponse
    {
        // La matrice permessi è il meccanismo che potrebbe permettere a
        // un attore con `settings.manage` di concedersi `users.manage-miticko`
        // (privilege escalation). Richiede quindi ruolo miticko-admin hardcoded,
        // non il permesso `settings.manage`.
        abort_unless(Auth::user()?->hasRole('miticko-admin'), 403, 'Operazione riservata a Miticko Admin.');

        $data = $request->validate([
            'permissions' => ['required', 'array'],
            'permissions.*' => ['array'],
            'permissions.*.*' => ['string'],
        ]);

        $validPermissions = Permission::pluck('name')->all();

        foreach (self::MANAGED_ROLES as $roleName => $_) {
            $role = Role::where('name', $roleName)->first();
            if (! $role) {
                continue;
            }

            // Miticko Admin ha sempre tutti i permessi, non è modificabile.
            if ($roleName === 'miticko-admin') {
                $role->syncPermissions($validPermissions);

                continue;
            }

            $assigned = array_values(array_intersect($data['permissions'][$roleName] ?? [], $validPermissions));
            $role->syncPermissions($assigned);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return response()->json(['ok' => true, 'message' => 'Permessi aggiornati']);
    }

    public function storeVatRate(Request $request): JsonResponse
    {
        $this->ensureGod();

        $data = $this->validateVatRate($request);

        $vatRate = VatRate::create($data + [
            'sort_order' => (int) (VatRate::max('sort_order') ?? 0) + 1,
        ]);

        return response()->json(['ok' => true, 'id' => $vatRate->id]);
    }

    public function updateVatRate(Request $request, VatRate $vatRate): JsonResponse
    {
        $this->ensureGod();

        $data = $this->validateVatRate($request, $vatRate->id);
        $vatRate->update($data);

        return response()->json(['ok' => true]);
    }

    public function destroyVatRate(VatRate $vatRate): JsonResponse
    {
        $this->ensureGod();

        // Blocca la cancellazione se referenziata da varianti prezzo.
        $inUse = $vatRate->productVariantPrices()->exists();
        if ($inUse) {
            return response()->json([
                'ok' => false,
                'message' => 'Aliquota in uso da una o più varianti prezzo: non può essere eliminata. Disattivala invece.',
            ], 422);
        }

        $vatRate->delete();

        return response()->json(['ok' => true]);
    }

    public function reorderVatRates(Request $request): JsonResponse
    {
        $this->ensureGod();

        $ids = $request->input('ids', []);
        foreach ($ids as $index => $id) {
            VatRate::where('id', $id)->update(['sort_order' => $index]);
        }

        return response()->json(['ok' => true]);
    }

    private function validateVatRate(Request $request, ?int $ignoreId = null): array
    {
        $uniqueRule = 'unique:vat_rates,code';
        if ($ignoreId) {
            $uniqueRule .= ','.$ignoreId;
        }

        return $request->validate([
            'code' => ['required', 'string', 'max:20', $uniqueRule],
            'label' => ['required', 'string', 'max:255'],
            'rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'nature' => ['nullable', 'string', 'max:20'],
            'is_active' => ['required', 'boolean'],
        ]);
    }

    private function ensureGod(): void
    {
        if (! Auth::user()?->can('settings.manage')) {
            abort(403, 'Operazione riservata agli operatori Miticko.');
        }
    }

    /**
     * Matrice con tutti i permessi in riga e i 4 ruoli in colonna.
     *
     * @return array{roles: array<string, string>, permissions: list<string>, assignments: array<string, array<string, bool>>}
     */
    private function permissionMatrix(): array
    {
        $permissions = RolesAndPermissionsSeeder::PERMISSIONS;

        $assignments = [];
        foreach (self::MANAGED_ROLES as $roleName => $_) {
            $assigned = Role::where('name', $roleName)->first()?->permissions->pluck('name')->all() ?? [];
            $flags = [];
            foreach ($permissions as $perm) {
                $flags[$perm] = in_array($perm, $assigned, true);
            }
            $assignments[$roleName] = $flags;
        }

        return [
            'roles' => self::MANAGED_ROLES,
            'permissions' => $permissions,
            'assignments' => $assignments,
        ];
    }
}
