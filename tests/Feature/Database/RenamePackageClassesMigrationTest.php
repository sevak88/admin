<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

function renamePackageClassesMigration(): object
{
    return require dirname(__DIR__, 3).'/database/migrations/2026_12_18_000000_rename_package_classes_in_admin_audit_logs_table.php';
}

function insertAuditEntry(string $type): void
{
    DB::table('admin_audit_logs')->insert([
        'resource' => 'admin-users',
        'auditable_type' => $type,
        'auditable_id' => '1',
        'event' => 'updated',
        'changes' => '{}',
        'created_at' => now(),
    ]);
}

it('renames the old class names of the package\'s own models in the audit log', function () {
    insertAuditEntry('Sevak88\Admin\Models\AdminUser');
    insertAuditEntry('Sevak88\Admin\Roles\AdminRole');
    insertAuditEntry('App\Models\Post');

    renamePackageClassesMigration()->up();

    expect(DB::table('admin_audit_logs')->orderBy('id')->pluck('auditable_type')->all())->toBe([
        'WebtopUs\Admin\Models\AdminUser',
        'WebtopUs\Admin\Roles\AdminRole',
        'App\Models\Post',
    ]);
});

it('puts the old names back when rolled back', function () {
    insertAuditEntry('WebtopUs\Admin\Models\AdminUser');
    insertAuditEntry('App\Models\Post');

    renamePackageClassesMigration()->down();

    expect(DB::table('admin_audit_logs')->orderBy('id')->pluck('auditable_type')->all())->toBe([
        'Sevak88\Admin\Models\AdminUser',
        'App\Models\Post',
    ]);
});

it('does nothing without the audit log table', function () {
    Schema::drop('admin_audit_logs');

    renamePackageClassesMigration()->up();

    expect(Schema::hasTable('admin_audit_logs'))->toBeFalse();
});
