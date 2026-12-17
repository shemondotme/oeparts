<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Admin;

/**
 * Payment links are part of taking payments, so they follow the existing "payments" permissions: whoever may see
 * payments may see the links, and whoever may edit payments may create, send and cancel them. A link is never
 * deleted (it is the trail of what was asked for and when); it is cancelled instead.
 */
class PaymentLinkPolicy extends BasePolicy
{
    protected string $model = 'payments';

    public function create(Admin $admin): bool
    {
        return $admin->hasRole('super_admin') || $admin->can('edit payments');
    }

    public function delete(Admin $admin, $record): bool
    {
        return false;
    }

    public function deleteAny(Admin $admin): bool
    {
        return false;
    }
}
