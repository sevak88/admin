<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Roles for admin.roles. Permissions are a JSON list of names such as `posts.update`, because they come from resources, not rows.
     *
     * The user side of the pivot has no foreign key, so a swapped admin.user_model keeps its own table.
     */
    public function up(): void
    {
        Schema::create('admin_roles', function (Blueprint $table) {
            $table->id();
            $table->string('name', 191)->unique();
            $table->boolean('is_super')->default(false);
            $table->json('permissions')->nullable();
            $table->timestamps();
        });

        Schema::create('admin_role_user', function (Blueprint $table) {
            $table->foreignId('admin_role_id')->constrained('admin_roles')->cascadeOnDelete();
            $table->unsignedBigInteger('admin_user_id')->index();

            $table->primary(['admin_role_id', 'admin_user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_role_user');
        Schema::dropIfExists('admin_roles');
    }
};
