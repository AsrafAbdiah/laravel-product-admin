<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The dashboard's "recent stock changes": one shop's, newest first.
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->index(['team_id', 'created_at']);
        });

        // One shop's active products, or those in its trash (counted on every page).
        Schema::table('products', function (Blueprint $table) {
            $table->index(['team_id', 'deleted_at']);
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropIndex(['team_id', 'deleted_at']);
        });

        Schema::table('stock_movements', function (Blueprint $table) {
            $table->dropIndex(['team_id', 'created_at']);
        });
    }
};
