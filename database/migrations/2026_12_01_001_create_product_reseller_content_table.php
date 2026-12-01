<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_reseller_content', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')
                ->constrained('products')
                ->cascadeOnDelete();
            $table->foreignId('partner_id')
                ->constrained('partners')
                ->cascadeOnDelete();
            $table->foreignId('language_id')
                ->constrained('languages')
                ->cascadeOnDelete();
            $table->string('field');
            $table->text('value')->nullable();
            $table->timestamps();

            $table->unique(
                ['product_id', 'partner_id', 'language_id', 'field'],
                'prod_reseller_content_unique'
            );
            $table->index(['product_id', 'partner_id'], 'prod_reseller_content_product_partner_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_reseller_content');
    }
};
