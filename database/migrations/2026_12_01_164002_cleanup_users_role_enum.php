<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Normalizza eventuali valori residui (operator/company/admin/partner/god)
        // a null per gli utenti backoffice; i customer mantengono 'customer'.
        DB::statement("UPDATE users SET role = NULL WHERE role != 'customer'");

        // Riduce l'enum ai soli valori attuali (customer) + un placeholder NULL.
        DB::statement("ALTER TABLE users MODIFY COLUMN role ENUM('customer') NULL DEFAULT NULL");
    }

    public function down(): void
    {
        DB::statement("ALTER TABLE users MODIFY COLUMN role ENUM('god', 'admin', 'operator', 'partner', 'customer') NULL DEFAULT 'admin'");
    }
};
