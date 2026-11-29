<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('venues', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('country', 2)->nullable();
            $table->json('markets')->nullable();
            $table->string('timezone')->nullable();
            $table->string('language', 8)->nullable();
            $table->integer('opened')->nullable();
            $table->integer('rating')->nullable();
            $table->decimal('volume', 5, 1)->nullable();
            $table->string('season', 7)->nullable();
            $table->date('billed_from')->nullable();
            $table->timestamps();
        });
    }
};
