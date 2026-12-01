<?php

namespace App\Http\Controllers\Backoffice;

use App\Facades\Utils;
use App\Http\Controllers\Backoffice\Requests\StoreUserRequest;
use App\Interfaces\UserInterface;
use App\Models\Partner;
use App\Models\User;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Foundation\Validation\ValidatesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

class UserController extends CrudController
{
    use AuthorizesRequests, ValidatesRequests;

    private const ROLE_LABELS = [
        'miticko-admin' => 'Miticko Admin',
        'miticko-collaboratore' => 'Miticko Collaboratore',
        'partner-admin' => 'Partner Admin',
        'partner-collaboratore' => 'Partner Collaboratore',
    ];

    public UserInterface $interface;

    public string $path;

    public function __construct(UserInterface $interface)
    {
        $this->interface = $interface;
        $this->path = 'users';
    }

    public function index(): View|RedirectResponse
    {
        $current = Auth::user();
        abort_unless($current?->can('users.manage'), 403);

        $partners = Utils::map_collection(Partner::active());
        $roles = $this->rolesForSelect($current);

        return view('backoffice.'.$this->path.'.index', compact('partners', 'roles'))
            ->with('path', $this->path);
    }

    public function store(StoreUserRequest $request): JsonResponse
    {
        $current = Auth::user();
        abort_unless($current?->can('users.manage'), 403);

        $role = $request->get('role');

        $data = [
            'name' => $request->get('name'),
            'email' => $request->get('email'),
            'password' => $request->get('password'),
        ];

        if (in_array($role, ['partner-admin', 'partner-collaboratore'], true)) {
            $data['partner_id'] = $current->isPartnerUser()
                ? $current->partner_id
                : $request->get('partner_id');
        }

        /** @var User $user */
        $user = $this->interface->store($data);
        $user->syncRoles([$role]);

        return $this->success(['redirect' => route($this->path.'.show', $user->id)]);
    }

    public function show(int $id): View|RedirectResponse
    {
        $current = Auth::user();
        abort_unless($current?->can('users.manage'), 403);

        /** @var User $model */
        $model = $this->interface->find($id);
        $this->authorizeTarget($current, $model);

        $partners = $current->isMiticko()
            ? Utils::map_collection(Partner::active())
            : null;

        $roles = $this->rolesForSelect($current);

        $model->setAttribute('role', optional($model->roles->first())->name);

        return view('backoffice.'.$this->path.'.show', compact('model', 'partners', 'roles'))
            ->with('path', $this->path);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        try {
            $current = Auth::user();
            abort_unless($current?->can('users.manage'), 403);

            /** @var User $user */
            $user = $this->interface->find($id);
            $this->authorizeTarget($current, $user);

            match ($request->input('section')) {
                'info' => $this->updateInfo($user, $request),
                'partner_role' => $this->updatePartnerRole($user, $request, $current),
                'password' => $this->updatePassword($user, $request, $current),
                default => throw new \Exception('Sezione non valida'),
            };

            return $this->success();
        } catch (\Exception $e) {
            return $this->exception($e, $request);
        }
    }

    private function updateInfo(User $user, Request $request): void
    {
        $this->validate($request, [
            'name' => ['required', 'string'],
            'email' => ['required', 'email', 'unique:users,email,'.$user->id],
        ]);

        $this->interface->edit($user, [
            'name' => $request->input('name'),
            'email' => $request->input('email'),
        ]);
    }

    private function updatePartnerRole(User $user, Request $request, User $current): void
    {
        $allowed = array_keys($this->rolesFor($current));

        $role = $request->input('role');
        if (! in_array($role, $allowed, true)) {
            abort(403, 'Ruolo non permesso');
        }

        $partnerId = $current->isMiticko()
            ? ($request->input('partner_id') ?: null)
            : $current->partner_id;

        if (in_array($role, ['miticko-admin', 'miticko-collaboratore'], true)) {
            $partnerId = null;
        }

        $this->interface->edit($user, [
            'partner_id' => $partnerId,
        ]);
        $user->syncRoles([$role]);
    }

    private function updatePassword(User $user, Request $request, User $current): void
    {
        if (! $current->isMiticko() && ! $current->hasRole('partner-admin')) {
            abort(403);
        }

        $this->validate($request, [
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $this->interface->edit($user, [
            'password' => Hash::make($request->input('password')),
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        try {
            $current = Auth::user();
            abort_unless($current?->can('users.manage'), 403);

            $filters = $request->get('filters') ?? [];

            $elements = $this->interface->filters($filters)
                ->with('roles')
                ->when($current->isPartnerUser(), function ($q) use ($current) {
                    $q->where('partner_id', $current->partner_id);
                })
                ->when($current->isMiticko() && ! $current->can('users.manage-miticko'), function ($q) {
                    $q->whereDoesntHave('roles', fn ($r) => $r->where('name', 'miticko-admin'));
                });

            return $this->editColumns(datatables()->of($elements), $this->route_name(__CLASS__), ['impersonate', 'edit'])
                ->addColumn('role', function ($item) {
                    $name = optional($item->roles->first())->name;

                    return self::ROLE_LABELS[$name] ?? ($name ?: ' - ');
                })
                ->addColumn('association', function ($item) {
                    $name = optional($item->roles->first())->name;
                    if (in_array($name, ['partner-admin', 'partner-collaboratore'], true) && $item->partner) {
                        return $item->partner->partner_name;
                    }

                    return ' - ';
                })
                ->toJson();
        } catch (\Exception $e) {
            return $this->exception($e);
        }
    }

    /**
     * Ruoli selezionabili pronti per x-select ([['id'=>..,'label'=>..]]).
     *
     * @return list<array{id: string, label: string}>
     */
    private function rolesForSelect(User $current): array
    {
        $out = [];
        foreach ($this->rolesFor($current) as $id => $label) {
            $out[] = ['id' => $id, 'label' => $label];
        }

        return $out;
    }

    /**
     * Ruoli selezionabili da chi sta operando.
     *
     * @return array<string, string>
     */
    private function rolesFor(User $current): array
    {
        $labels = self::ROLE_LABELS;

        if ($current->can('users.manage-miticko')) {
            return $labels;
        }

        if ($current->isMiticko()) {
            unset($labels['miticko-admin']);

            return $labels;
        }

        if ($current->isPartnerUser()) {
            return [
                'partner-admin' => $labels['partner-admin'],
                'partner-collaboratore' => $labels['partner-collaboratore'],
            ];
        }

        return [];
    }

    private function authorizeTarget(User $current, User $target): void
    {
        if ($target->hasRole('miticko-admin') && ! $current->can('users.manage-miticko')) {
            abort(403, 'Non puoi modificare un utente Miticko Admin');
        }

        if ($current->isPartnerUser() && (int) $target->partner_id !== (int) $current->partner_id) {
            abort(403);
        }
    }
}
