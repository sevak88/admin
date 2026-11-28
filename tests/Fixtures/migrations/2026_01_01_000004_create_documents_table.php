<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('attachment')->nullable();
            $table->string('cover')->nullable();
            $table->string('archive')->nullable();
            $table->string('hero')->nullable();
            $table->string('brochure')->nullable();
            $table->json('photos')->nullable();
            $table->text('papers')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });
    }
};
