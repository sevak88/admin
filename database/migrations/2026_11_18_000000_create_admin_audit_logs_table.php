<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Changes admins make through resources with Resource::audit(). Keys are strings, so any primary key type fits.
     */
    public function up(): void
    {
        Schema::create('admin_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->string('resource', 191);
            $table->string('auditable_type');
            $table->string('auditable_id', 191);
            $table->string('event', 32);
            $table->string('action', 191)->nullable();
            $table->string('user_id', 191)->nullable();
            $table->string('user_name')->nullable();
            $table->json('changes');
            $table->json('meta')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at')->nullable()->index();

            $table->index(['auditable_type', 'auditable_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_audit_logs');
    }
};
