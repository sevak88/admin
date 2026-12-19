<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shops', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('address')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->string('city')->nullable();
            $table->string('zip')->nullable();
            $table->string('country', 2)->nullable();
            $table->string('billing_address')->nullable();
            $table->decimal('pin_lat', 10, 7)->nullable();
            $table->decimal('pin_lng', 10, 7)->nullable();
            $table->json('depot')->nullable();
            $table->text('dock')->nullable();
            $table->timestamps();
        });
    }
};
