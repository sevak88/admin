<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add the demo's tags, key and value rows and hidden value. Specifications are text, so MySQL keeps their order.
     */
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->text('specifications')->nullable();
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->json('interests')->nullable();
            $table->string('source', 16)->nullable();
        });
    }

    /**
     * Remove them again.
     */
    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('specifications');
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn(['interests', 'source']);
        });
    }
};
