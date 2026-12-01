<?php

use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // La migration è auto-sufficiente: se il seeder dei ruoli/permessi non
        // è ancora stato eseguito, lo invoca ora. Idempotente.
        (new RolesAndPermissionsSeeder)->run();

        $roles = DB::table('roles')->whereIn('name', [
            'miticko-admin',
            'miticko-collaboratore',
            'partner-admin',
            'partner-collaboratore',
        ])->pluck('id', 'name');

        $required = ['miticko-admin', 'miticko-collaboratore', 'partner-admin', 'partner-collaboratore'];
        foreach ($required as $name) {
            if (! isset($roles[$name])) {
                throw new \RuntimeException("Spatie role '{$name}' non creato dal seeder: verificare RolesAndPermissionsSeeder.");
            }
        }

        $mapping = function (object $user) use ($roles): ?int {
            $role = $user->role;
            $hasPartner = ! is_null($user->partner_id);

            return match (true) {
                $role === 'god' => $roles['miticko-admin'],
                $role === 'admin' && ! $hasPartner => $roles['miticko-collaboratore'],
                $role === 'admin' && $hasPartner => $roles['partner-admin'],
                $role === 'partner' => $roles['partner-collaboratore'],
                $role === 'operator' => $roles['miticko-collaboratore'],
                $role === 'company' => $roles['miticko-collaboratore'],
                default => null,
            };
        };

        DB::table('users')
            ->whereNotIn('role', ['customer'])
            ->orderBy('id')
            ->get(['id', 'role', 'partner_id'])
            ->chunk(500)
            ->each(function ($chunk) use ($mapping) {
                $rows = [];
                $now = now();

                foreach ($chunk as $user) {
                    $roleId = $mapping($user);
                    if ($roleId === null) {
                        continue;
                    }

                    $rows[] = [
                        'role_id' => $roleId,
                        'model_type' => \App\Models\User::class,
                        'model_id' => $user->id,
                    ];
                }

                if (! empty($rows)) {
                    DB::table('model_has_roles')->upsert(
                        $rows,
                        ['role_id', 'model_id', 'model_type'],
                        []
                    );
                }
            });
    }

    public function down(): void
    {
        DB::table('model_has_roles')
            ->where('model_type', \App\Models\User::class)
            ->whereIn('role_id', function ($q) {
                $q->select('id')->from('roles')->whereIn('name', [
                    'miticko-admin',
                    'miticko-collaboratore',
                    'partner-admin',
                    'partner-collaboratore',
                ]);
            })
            ->delete();
    }
};
