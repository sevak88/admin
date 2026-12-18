<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use WebtopUs\Admin\Support\LegacyNamespace;

return new class extends Migration
{
    /**
     * The package moved from Sevak88\Admin to WebtopUs\Admin, so audit entries of its own models, such as admin users
     * and roles, name the old classes. Rename them, or those records' history looks empty.
     *
     * Types are compared in PHP, not with LIKE, because backslashes escape LIKE patterns on some databases.
     */
    public function up(): void
    {
        $this->rename(LegacyNamespace::OLD, LegacyNamespace::CURRENT);
    }

    public function down(): void
    {
        $this->rename(LegacyNamespace::CURRENT, LegacyNamespace::OLD);
    }

    private function rename(string $from, string $to): void
    {
        if (! Schema::hasTable('admin_audit_logs')) {
            return;
        }

        $types = DB::table('admin_audit_logs')->distinct()->pluck('auditable_type');

        foreach ($types as $type) {
            if (is_string($type) && str_starts_with($type, $from)) {
                DB::table('admin_audit_logs')
                    ->where('auditable_type', $type)
                    ->update(['auditable_type' => $to.substr($type, strlen($from))]);
            }
        }
    }
};
