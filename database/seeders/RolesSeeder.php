<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolesSeeder extends Seeder
{
    public function run(): void
    {
        // Reset cached roles and permissions
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        // All permissions, scoped to 'admin' guard
        $permissions = [
            // Orders
            'view orders',
            'edit orders',
            'cancel orders',
            'export orders',
            'change order status',
            'edit order amounts',
            'delete orders',

            // Refunds
            'view refunds',
            'process refunds',

            // Payments
            'view payments',
            'edit payments',
            'delete payments',

            // Products / Catalog
            'view products',
            'create products',
            'edit products',
            'delete products',
            'import products',
            'bulk update products',
            'bulk update product prices',
            'bulk update product stock',
            'bulk update product details',
            'view manufacturers',
            'create manufacturers',
            'edit manufacturers',
            'delete manufacturers',
            'view car models',
            'create car models',
            'edit car models',
            'delete car models',
            'view conditions',
            'create conditions',
            'edit conditions',
            'delete conditions',
            'view categories',
            'create categories',
            'edit categories',
            'delete categories',

            // Customers
            'view customers',
            'edit customers',
            'delete customers',
            'export customers',

            // Custom (stand-alone) invoices
            'view custom invoices',
            'create custom invoices',
            'edit custom invoices',
            'manage bank accounts',

            // Coupons
            'view coupons',
            'create coupons',
            'edit coupons',
            'delete coupons',

            // Inquiries
            'view inquiries',
            'edit inquiries',

            // Content / CMS
            'view sections',
            'edit sections',
            'view blog',
            'create blog',
            'edit blog',
            'delete blog',
            'view pages',
            'create pages',
            'edit pages',
            'delete pages',
            'view media',
            'upload media',
            'delete media',
            'view menus',
            'edit menus',
            'view redirects',
            'edit redirects',
            'view testimonials',
            'create testimonials',
            'edit testimonials',
            'delete testimonials',
            'view reviews',
            'edit reviews',
            'delete reviews',
            'view faqs',
            'create faqs',
            'edit faqs',
            'delete faqs',

            // Marketing
            'view newsletters',
            'create newsletters',
            'edit newsletters',
            'delete newsletters',
            'export newsletter',
            'view abandoned carts',
            'view contact messages',
            'edit contact messages',
            'view email logs',

            // Reports
            'view reports',
            'export reports',

            // Settings
            'view settings',
            'edit settings',

            // System
            'view activity logs',
            'view login logs',
            'view cron logs',
            'view search logs',
            'view failed search logs',
            'view not found logs',
            'view failed jobs',
            'retry failed jobs',
            'view ip blocklist',
            'create ip blocklist',
            'edit ip blocklist',
            'delete ip blocklist',
            'view translations',
            'edit translations',
            'view health',
            'view languages',
            'create languages',
            'edit languages',
            'delete languages',
            'view seo meta',
            'create seo meta',
            'edit seo meta',
            'delete seo meta',
            'view admins',
            'create admins',
            'edit admins',
            'delete admins',
            'view roles',
            'create roles',
            'edit roles',
            'delete roles',
            'view shipping methods',
            'create shipping methods',
            'edit shipping methods',
            'delete shipping methods',
            'view shipping zones',
            'create shipping zones',
            'edit shipping zones',
            'delete shipping zones',
            'view carriers',
            'create carriers',
            'edit carriers',
            'delete carriers',
            'view tax rates',
            'create tax rates',
            'edit tax rates',
            'delete tax rates',
            'view system information',

            // Update & Recovery System (Module 21) — super_admin only (via Gate::before)
            'view updates',
            'apply updates',
            'manage backups',
            'restore backups',
            'run recovery',
            'manage cleanup',

            // Site migration (.oeparts packages) — super_admin only (via Gate::before)
            'export migration',
            'import migration',
        ];

        foreach ($permissions as $permission) {
            Permission::updateOrCreate(
                ['name' => $permission, 'guard_name' => 'admin'],
                ['name' => $permission, 'guard_name' => 'admin']
            );
        }

        // ── SUPER ADMIN ───────────────────────────────────────────────────────
        // Gets all permissions via Gate::before() hook — no explicit assignment needed.
        $superAdmin = Role::updateOrCreate(
            ['name' => 'super_admin', 'guard_name' => 'admin'],
            ['name' => 'super_admin', 'guard_name' => 'admin']
        );

        // ── MANAGER ──────────────────────────────────────────────────────────
        $manager = Role::updateOrCreate(
            ['name' => 'manager', 'guard_name' => 'admin'],
            ['name' => 'manager', 'guard_name' => 'admin']
        );
        // givePermissionTo (not syncPermissions): additive only, never revokes a
        // permission an admin granted this role by hand through Roles → Edit —
        // safe to run unattended on every future update (see config/updates.php's
        // post_swap.seeders comment for why that distinction matters here).
        $manager->givePermissionTo([
            'view orders', 'edit orders', 'cancel orders', 'export orders', 'change order status', 'edit order amounts', 'delete orders',
            'view refunds', 'process refunds',
            'view payments',
            'view custom invoices', 'create custom invoices', 'edit custom invoices',
            'view tax rates',
            'view products', 'create products', 'edit products', 'delete products',
            'import products', 'bulk update products',
            'bulk update product prices', 'bulk update product stock', 'bulk update product details',
            'view manufacturers', 'create manufacturers', 'edit manufacturers',
            'view car models', 'create car models', 'edit car models',
            'view conditions', 'create conditions', 'edit conditions',
            'view categories', 'create categories', 'edit categories',
            'view customers', 'edit customers', 'export customers',
            'view coupons', 'create coupons', 'edit coupons', 'delete coupons',
            'view inquiries', 'edit inquiries',
            'view contact messages', 'edit contact messages',
            'view abandoned carts',
            'view reports', 'export reports',
            'view activity logs',
            'view health',
        ]);

        // ── CATALOG ADMIN ────────────────────────────────────────────────────
        $catalogAdmin = Role::updateOrCreate(
            ['name' => 'catalog_admin', 'guard_name' => 'admin'],
            ['name' => 'catalog_admin', 'guard_name' => 'admin']
        );
        $catalogAdmin->givePermissionTo([
            'view products', 'create products', 'edit products', 'delete products',
            'import products', 'bulk update products',
            'bulk update product prices', 'bulk update product stock', 'bulk update product details',
            'view manufacturers', 'create manufacturers', 'edit manufacturers', 'delete manufacturers',
            'view car models', 'create car models', 'edit car models', 'delete car models',
            'view conditions', 'create conditions', 'edit conditions', 'delete conditions',
            'view categories', 'create categories', 'edit categories', 'delete categories',
            'view media', 'upload media',
        ]);

        // ── ADMIN ─────────────────────────────────────────────────────────────
        $adminRole = Role::updateOrCreate(
            ['name' => 'admin', 'guard_name' => 'admin'],
            ['name' => 'admin', 'guard_name' => 'admin']
        );
        $adminRole->givePermissionTo([
            // Everything manager has
            'view orders', 'edit orders', 'cancel orders', 'export orders', 'change order status', 'edit order amounts', 'delete orders',
            'view refunds', 'process refunds',
            'view payments',
            'view custom invoices', 'create custom invoices', 'edit custom invoices',
            'view products', 'create products', 'edit products', 'delete products',
            'import products', 'bulk update products',
            'bulk update product prices', 'bulk update product stock', 'bulk update product details',
            'view manufacturers', 'create manufacturers', 'edit manufacturers',
            'view car models', 'create car models', 'edit car models',
            'view conditions', 'create conditions', 'edit conditions',
            'view categories', 'create categories', 'edit categories',
            'view customers', 'edit customers', 'export customers',
            'view coupons', 'create coupons', 'edit coupons', 'delete coupons',
            'view inquiries', 'edit inquiries',
            'view contact messages', 'edit contact messages',
            'view abandoned carts',
            'view reports', 'export reports',
            'view activity logs',
            'view health',
            'view tax rates', 'create tax rates', 'edit tax rates', 'delete tax rates',
            // Plus settings
            'view settings',
            'view system information',
        ]);

        // ── SUPPORT ──────────────────────────────────────────────────────────
        $support = Role::updateOrCreate(
            ['name' => 'support', 'guard_name' => 'admin'],
            ['name' => 'support', 'guard_name' => 'admin']
        );
        $support->givePermissionTo([
            'view orders', 'edit orders',
            'view refunds',
            'view customers', 'edit customers',
            'view inquiries', 'edit inquiries',
            'view contact messages', 'edit contact messages',
            'view products',
        ]);
    }
}
