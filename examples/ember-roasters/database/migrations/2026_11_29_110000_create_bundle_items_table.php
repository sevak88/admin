<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Create the table of what is in each gift box.
     */
    public function up(): void
    {
        Schema::create('bundle_items', function (Blueprint $table) {
            $table->foreignId('bundle_id')->constrained('products')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('quantity')->default(1);
            $table->string('grind', 16)->nullable();
            $table->primary(['bundle_id', 'product_id']);
        });
    }

    /**
     * Drop it again.
     */
    public function down(): void
    {
        Schema::dropIfExists('bundle_items');
    }
};
