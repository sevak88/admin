<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Menu items nested under each other and put in order by hand, for Reorder::nested().
 *
 * The parent key cascades on delete, so a test fails if a child is deleted with its parent.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('menu_items', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->foreignId('parent_id')->nullable()->constrained('menu_items')->cascadeOnDelete();
            $table->unsignedInteger('position')->nullable();
            $table->boolean('is_hidden')->default(false);
            $table->softDeletes();
            $table->timestamps();
        });
    }
};
