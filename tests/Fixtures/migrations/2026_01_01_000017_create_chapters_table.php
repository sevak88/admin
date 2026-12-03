<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Chapters put in order by hand, for Resource::reorder().
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chapters', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->unsignedInteger('position')->nullable();
            $table->boolean('is_hidden')->default(false);
            $table->timestamps();
        });
    }
};
