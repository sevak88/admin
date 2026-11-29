<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add the demo's icon, Markdown and JSON.
     */
    public function up(): void
    {
        Schema::table('tags', function (Blueprint $table) {
            $table->string('icon', 64)->nullable();
        });

        Schema::table('products', function (Blueprint $table) {
            $table->text('story')->nullable();
            $table->json('shop_data')->nullable();
        });
    }

    /**
     * Remove them again.
     */
    public function down(): void
    {
        Schema::table('tags', function (Blueprint $table) {
            $table->dropColumn('icon');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['story', 'shop_data']);
        });
    }
};
