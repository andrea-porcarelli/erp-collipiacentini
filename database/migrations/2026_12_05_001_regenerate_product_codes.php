<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("UPDATE products SET product_code = CONCAT('MTK-', LPAD(id, 5, '0'))");
    }

    public function down(): void
    {
        DB::table('products')->update(['product_code' => null]);
    }
};
