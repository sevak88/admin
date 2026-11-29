<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('devices', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->decimal('weight')->nullable();
            $table->string('support_phone')->nullable();
            $table->string('source')->nullable();
            $table->json('labels')->nullable();
            $table->text('notes')->nullable();
            $table->json('settings')->nullable();
            $table->text('headers')->nullable();
            $table->foreignId('category_id')->nullable();
            $table->timestamps();
        });
    }
};
