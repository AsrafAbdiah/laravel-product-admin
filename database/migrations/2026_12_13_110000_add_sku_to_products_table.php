<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            // The shop's own product code or barcode. Optional, and unique within
            // a shop (two shops may use the same code). NULLs don't clash.
            $table->string('sku', 64)->nullable()->after('name');
            $table->unique(['team_id', 'sku']);
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropUnique(['team_id', 'sku']);
            $table->dropColumn('sku');
        });
    }
};
