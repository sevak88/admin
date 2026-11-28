<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('articles', function (Blueprint $table) {
            $table->id();
            $table->json('title');
            $table->json('summary')->nullable();
            $table->timestamps();
        });

        Schema::create('spatie_articles', function (Blueprint $table) {
            $table->id();
            $table->json('title');
            $table->timestamps();
        });
    }
};
