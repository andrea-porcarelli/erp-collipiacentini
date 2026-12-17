<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->text('two_factor_secret')->nullable()->after('must_change_password');
            $table->text('two_factor_recovery_codes')->nullable()->after('two_factor_secret');
            $table->timestamp('two_factor_confirmed_at')->nullable()->after('two_factor_recovery_codes');
            $table->boolean('two_factor_enforced')->default(false)->after('two_factor_confirmed_at');
        });

        // Tutti gli utenti con ruolo miticko-admin devono attivare 2FA obbligatoriamente.
        $mitickoAdminRoleId = DB::table('roles')->where('name', 'miticko-admin')->value('id');
        if ($mitickoAdminRoleId) {
            $enforcedUserIds = DB::table('model_has_roles')
                ->where('role_id', $mitickoAdminRoleId)
                ->where('model_type', User::class)
                ->pluck('model_id');

            DB::table('users')
                ->whereIn('id', $enforcedUserIds)
                ->update(['two_factor_enforced' => true]);
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'two_factor_secret',
                'two_factor_recovery_codes',
                'two_factor_confirmed_at',
                'two_factor_enforced',
            ]);
        });
    }
};
