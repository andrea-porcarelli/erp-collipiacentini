<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('carts', function (Blueprint $table) {
            $table->string('customer_type', 16)->default('private')->after('email');
            $table->string('vat_number', 32)->nullable()->after('fiscal_code');
            $table->string('sdi_pec', 255)->nullable()->after('vat_number');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->string('customer_type', 16)->default('private')->after('email');
            $table->string('vat_number', 32)->nullable()->after('fiscal_code');
            $table->string('sdi_pec', 255)->nullable()->after('vat_number');
        });
    }

    public function down(): void
    {
        Schema::table('carts', function (Blueprint $table) {
            $table->dropColumn(['customer_type', 'vat_number', 'sdi_pec']);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['customer_type', 'vat_number', 'sdi_pec']);
        });
    }
};
