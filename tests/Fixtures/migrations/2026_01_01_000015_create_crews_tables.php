<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('crews', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('category_crew', function (Blueprint $table) {
            $table->foreignId('category_id');
            $table->foreignId('crew_id');
            $table->integer('quantity')->default(1);
            $table->string('role')->nullable();
            $table->text('days')->nullable();
            $table->date('since')->nullable();
            $table->boolean('is_lead')->default(false);
            $table->string('secret_note')->nullable();
            $table->timestamps();
            $table->primary(['category_id', 'crew_id']);
        });

        Schema::create('labelables', function (Blueprint $table) {
            $table->foreignId('category_id');
            $table->morphs('labelable');
            $table->integer('position')->default(0);
        });

        Schema::create('depots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('crew_id');
            $table->string('name');
        });

        Schema::create('crates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('depot_id');
            $table->string('name');
            $table->boolean('is_hidden')->default(false);
            $table->timestamps();
        });
    }
};
