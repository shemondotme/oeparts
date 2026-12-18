import { execSync } from 'node:child_process';

// Matches database/seeders/AdminSeeder.php's super_admin row exactly —
// confirmed live against this dev DB. The previous hardcoded credentials
// here (admin@oeparts.test / Admin@123456) matched neither that email's
// real password nor a super_admin role (that email seeds as plain
// 'admin', a lower-privilege role) — login was silently broken.
const ADMIN_EMAIL = 'superadmin@oeparts.test';
const ADMIN_PASSWORD = 'superadmin@oeparts';

/**
 * Runs an `artisan` command against the app this suite's baseURL actually
 * serves. This dev environment runs entirely under Docker Sail (no host
 * PHP on PATH — confirmed: a bare `php artisan ...` fails immediately
 * with "'php' is not recognized" in both Git Bash and PowerShell) — every
 * e2e fixture command must go through the laravel.test container, not a
 * host-side `php` binary.
 */
/**
 * How artisan is reached. Default: the Docker Sail container. OE_E2E_ARTISAN points it elsewhere, e.g. a local PHP
 * without Docker: OE_E2E_ARTISAN="C:/php/php.exe C:/sites/oeparts-e2e/artisan" (with OE_E2E_BASE_URL for the address).
 */
export const ARTISAN = process.env.OE_E2E_ARTISAN || 'docker compose exec -T laravel.test php artisan';

export function artisan(command) {
    execSync(`${ARTISAN} ${shellSafe(command)}`, { stdio: 'inherit' });
}

/**
 * Tinker snippets use PHP variables ("$order = ...") inside a double-quoted --execute="...". On Windows cmd a `$`
 * is plain text, but bash (CI, Linux, macOS) expands it to an empty string and PHP sees "= App\Models\..." — a
 * parse error. Escape it for POSIX shells only.
 */
function shellSafe(command) {
    return process.platform === 'win32' ? command : command.replace(/\$/g, '\\$');
}

/**
 * Same as artisan(), but returns stdout instead of inheriting it — for
 * commands a test needs a value back from (e.g. resolving a currently-real
 * record id), not just a fire-and-forget side effect.
 */
export function artisanOutput(command) {
    return execSync(`${ARTISAN} ${shellSafe(command)}`, { encoding: 'utf8' });
}

/**
 * The storefront forms carry a honeypot time trap (config/honeypot.php: a form sent less than a second after the page
 * was rendered is treated as a bot). A real visitor never types that fast; a browser driven by a test does.
 */
export async function pauseLikeAPerson(page) {
    await page.waitForTimeout(1200);
}

/**
 * Empties the application cache, and with it the rate-limit counters (register: 3 a minute, reviews: 5 an hour per
 * address). The whole suite comes from one address, so a spec that submits these forms starts from zero. The e2e stack
 * keeps sessions in another Redis database, so nobody is signed out.
 */
export function resetRateLimits() {
    artisan('cache:clear');
}

/**
 * The id a PHP expression gives (e.g. "App\\Models\\Order::where('order_number','E2E-ORDER-1')->value('id')"), read
 * from tinker's output. The fixtures come from database/seeders/E2eFixturesSeeder.php; fails loudly when one is missing
 * instead of letting the spec time out on a 404 page.
 */
export function recordId(phpExpression) {
    const out = artisanOutput(`tinker --execute="echo ${phpExpression};"`).trim().split(/\s+/).pop();
    if (!/^\d+$/.test(out ?? '')) {
        throw new Error(`No record for ${phpExpression} (got "${out}"). Run: php artisan db:seed --class=E2eFixturesSeeder`);
    }

    return out;
}

/**
 * Logs in via the real login UI on the given page and waits for the
 * dashboard to render. Shared by auth.setup.js (the one-time shared
 * session) and any test that needs its own isolated, freshly-authenticated
 * session (e.g. the logout test — see topbar.spec.js for why).
 *
 * Waits on `nav.fi-topbar`, not a `#dashboard-canvas` id — that id doesn't
 * exist anywhere in the current codebase (confirmed via grep), so every
 * test relying on it was failing outright before this fix. The topbar
 * also renders immediately as part of the page shell, unlike the
 * dashboard's widgets (each runs its own DB queries on load), so this is
 * both correct and faster.
 */
export async function loginAsSuperAdmin(page) {
    await page.goto('/admin/login', { waitUntil: 'domcontentloaded' });
    await page.waitForSelector('input[type="email"]');

    await page.locator('input[type="email"]').fill(ADMIN_EMAIL);
    await page.locator('input[type="password"]').fill(ADMIN_PASSWORD);
    await page.waitForTimeout(300);
    await page.locator('button[type="submit"]').click();

    await page.waitForURL(/\/admin$/, { waitUntil: 'domcontentloaded', timeout: 45000 });
    await page.waitForSelector('nav.fi-topbar', { timeout: 45000 });
}
