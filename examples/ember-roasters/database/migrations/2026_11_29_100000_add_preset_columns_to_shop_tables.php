<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add the demo's slider, month, year, language, timezone and rating.
     */
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->unsignedTinyInteger('intensity')->nullable();
            $table->string('best_before', 7)->nullable();
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->string('language', 2)->nullable();
            $table->string('timezone', 64)->nullable();
            $table->unsignedSmallInteger('partner_since')->nullable();
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->unsignedTinyInteger('review')->nullable();
        });
    }

    /**
     * Remove them again.
     */
    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['intensity', 'best_before']);
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn(['language', 'timezone', 'partner_since']);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn('review');
        });
    }
};
