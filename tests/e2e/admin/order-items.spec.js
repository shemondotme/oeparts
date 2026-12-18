import { test, expect } from '@playwright/test';
import { uniqueSuffix } from './helpers.js';
import { recordId } from '../helpers.js';

/**
 * OrderItemsRelationManager — the highest business-value relation manager
 * in the app: every Create/Edit/Delete recalculates the owning order's
 * totals via OrderService::recalculateTotals() (see recalculateOwnerTotals()
 * in the RelationManager itself). Lives only on the Edit Order page (Order
 * ->getRelationManagers() is overridden per-page; ViewOrder shows the same
 * data read-only in its infolist instead).
 */

test('order items: create, edit, and delete a line item recalculates order totals', async ({ page }) => {
    const u = uniqueSuffix();
    const oem = `E2E-ITEM-${u}`;

    const orderId = recordId("App\\Models\\Order::where('order_number','E2E-ORDER-2')->value('id')"); // database/seeders/E2eFixturesSeeder.php

    await page.goto(`/admin/orders/${orderId}/edit`, { waitUntil: 'domcontentloaded' });
    await page.waitForSelector('nav.fi-topbar');
    // The relation-manager tabs sit below a long edit form and load when they scroll into view (x-intersect): bring
    // the tab panel itself into view rather than scrolling a fixed distance.
    await page.getByRole('tabpanel').first().scrollIntoViewIfNeeded();
    await page.getByRole('button', { name: 'Add part', exact: true }).waitFor({ timeout: 20000 });

    // Create
    await page.getByRole('button', { name: 'Add part', exact: true }).click();
    await page.locator('[id="mountedActionSchema0.oem_number_snapshot"]').waitFor({ timeout: 10000 });
    await page.locator('[id="mountedActionSchema0.oem_number_snapshot"]').fill(oem);
    await page.locator('[id="mountedActionSchema0.manufacturer_snapshot"]').fill('E2E Test Manufacturer');
    await page.locator('[id="mountedActionSchema0.condition_snapshot"]').fill('New');
    await page.locator('[id="mountedActionSchema0.quantity"]').fill('2');
    await page.locator('[id="mountedActionSchema0.unit_price"]').fill('10.00');
    await page.getByRole('button', { name: 'Create', exact: true }).click();
    await page.waitForTimeout(1500);

    await expect(page.getByText('Order totals recalculated')).toBeVisible({ timeout: 10000 });
    const row = page.locator('table tbody tr', { hasText: oem });
    await expect(row).toBeVisible({ timeout: 10000 });
    await expect(row.getByText('20.00', { exact: false })).toBeVisible();

    // Edit — bump quantity, confirm the line total (and the recalculation
    // notification) reflect the new value.
    await row.getByRole('button', { name: 'Edit', exact: true }).click();
    await page.locator('[id="mountedActionSchema0.quantity"]').waitFor({ timeout: 10000 });
    await page.locator('[id="mountedActionSchema0.quantity"]').fill('3');
    await page.getByRole('dialog').getByRole('button', { name: 'Save changes', exact: true }).click();
    await page.waitForTimeout(1500);

    // .last(): Filament's notification toasts stack rather than replacing
    // each other, so by this point the CREATE step's own "Order totals
    // recalculated" toast may still be lingering alongside this one — a
    // bare getByText() is a strict-mode violation once there are 2 matches.
    // Same pattern already established elsewhere in this suite (see
    // bulk-update-products.spec.js's own comment on this exact issue).
    await expect(page.getByText('Order totals recalculated').last()).toBeVisible({ timeout: 10000 });
    await expect(row.getByText('30.00', { exact: false })).toBeVisible();

    // Delete — the confirmation modal is role="alertdialog", not "dialog"
    // (confirmed live via a Playwright trace on the sibling
    // product-cross-references.spec.js: Filament's schema-less DeleteAction
    // confirmation renders as an alertdialog, unlike the Create/Edit modals
    // above which really are role="dialog"). getByRole is an exact role
    // match, not ARIA-subclass-aware, so the previous getByRole('dialog')
    // scoping matched zero elements and timed out waiting for a button that
    // was genuinely on screen the whole time.
    await row.getByRole('button', { name: 'Delete', exact: true }).click();
    // The delete modal now carries a "put the part back in stock" switch, which makes it a form dialog rather than a
    // plain confirmation (alertdialog): accept either.
    await page.getByRole('alertdialog').or(page.getByRole('dialog')).getByRole('button', { name: 'Delete', exact: true }).click();
    await page.waitForTimeout(1500);

    // .last(): same notification-stacking reasoning as the EDIT step above.
    await expect(page.getByText('Order totals recalculated').last()).toBeVisible({ timeout: 10000 });
    await expect(page.locator('table tbody tr', { hasText: oem })).not.toBeVisible();
});
