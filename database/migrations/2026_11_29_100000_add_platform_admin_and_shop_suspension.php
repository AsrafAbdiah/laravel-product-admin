<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // BandarOS staff who can open the /admin area. Never mass-assignable.
            $table->boolean('is_platform_admin')->default(false)->after('password');
        });

        Schema::table('teams', function (Blueprint $table) {
            // Set by a platform admin; members of a suspended shop can't use it.
            $table->timestamp('suspended_at')->nullable()->after('onboarding_dismissed_at');
            $table->string('suspended_reason')->nullable()->after('suspended_at');
        });
    }

    public function down(): void
    {
        Schema::table('teams', function (Blueprint $table) {
            $table->dropColumn(['suspended_at', 'suspended_reason']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('is_platform_admin');
        });
    }
};
