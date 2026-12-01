<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('company_product');

        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'company_id')) {
                $table->dropColumn('company_id');
            }
        });

        Schema::dropIfExists('companies');
    }

    public function down(): void
    {
        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->string('company_name');
            $table->string('company_code');
            $table->string('phone')->nullable();
            $table->string('email')->nullable();
            $table->string('email_notify')->nullable();
            $table->string('vat_number');
            $table->boolean('is_active')->default(1);
            $table->text('token')->nullable();
            $table->boolean('has_whitelabel')->default(0);
            $table->boolean('has_woocommerce')->default(0);
            $table->string('endpoint_woocommerce')->nullable();
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->unsignedBigInteger('company_id')->nullable()->after('role');
        });

        Schema::create('company_product', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->index();
            $table->unsignedBigInteger('product_id')->index();
            $table->timestamps();
            $table->unique(['company_id', 'product_id']);
        });
    }
};
