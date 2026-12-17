<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Order editing used to be one permission ("edit orders") for everything. It is now split so a role can be allowed to
 * fix an address or add a note but not to change money or status:
 *
 *   change order status  — any status, also going back
 *   edit order amounts   — items, totals, fees, payment status, placed date, invoice number
 *   delete orders        — delete and restore
 *
 * Nobody loses a right they had: every role that can "edit orders" today is given the three new ones. Roles created
 * from now on get them only when granted (Roles → Edit). Super admins always have everything.
 */
return new class extends Migration
{
    /** @var list<string> */
    private array $permissions = ['change order status', 'edit order amounts', 'delete orders'];

    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach ($this->permissions as $name) {
            Permission::updateOrCreate(['name' => $name, 'guard_name' => 'admin'], ['name' => $name, 'guard_name' => 'admin']);
        }

        Role::query()->where('guard_name', 'admin')->get()
            ->filter(fn (Role $role): bool => $role->hasPermissionTo('edit orders'))
            ->each(fn (Role $role) => $role->givePermissionTo($this->permissions));

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Permission::query()->where('guard_name', 'admin')->whereIn('name', $this->permissions)->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
