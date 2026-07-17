<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_variants', function (Blueprint $table) {
            $table->string('barcode_type', 30)->default('code128')->after('barcode');
            $table->unique(['business_id', 'barcode'], 'product_variants_business_barcode_unique');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->unique(['business_id', 'barcode'], 'products_business_barcode_unique');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->string('client_reference', 80)->nullable()->after('order_number');
            $table->unique(['business_id', 'client_reference'], 'orders_business_client_reference_unique');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropUnique('orders_business_client_reference_unique');
            $table->dropColumn('client_reference');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->dropUnique('products_business_barcode_unique');
        });

        Schema::table('product_variants', function (Blueprint $table) {
            $table->dropUnique('product_variants_business_barcode_unique');
            $table->dropColumn('barcode_type');
        });
    }
};
