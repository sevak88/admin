<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('guides', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->json('faq')->nullable();
            $table->text('steps')->nullable();
            $table->json('tips')->nullable();
            $table->timestamps();
        });
    }
};
