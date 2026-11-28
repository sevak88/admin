<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('posts', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('slug')->unique();
            $table->text('body')->nullable();
            $table->unsignedInteger('views')->default(0);
            $table->string('draft_token')->nullable();
            $table->string('internal_notes')->nullable();
            $table->boolean('is_archived')->default(false);
            $table->timestamps();
        });
    }
};
