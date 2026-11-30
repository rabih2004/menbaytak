<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Which mode the single mobile app opens in: customer, kitchen or driver (set from the profile). */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('default_mode', 10)->default('customer')->after('locale');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('default_mode');
        });
    }
};
