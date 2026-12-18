<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Services\Migration\Groups\GroupRegistry;
use App\Services\Migration\Import\KeptOnSite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\DrivesRealImports;
use Tests\TestCase;

/**
 * Bringing local work back to the live shop: the parts of THIS site the person keeps are not emptied, not loaded from the
 * package and not seeded again, so what arrived on the live shop since the copy was made stays.
 */
class ImportKeepOnSiteTest extends TestCase
{
    use DrivesRealImports;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepareRealImport();
    }

    protected function tearDown(): void
    {
        $this->cleanUpRealImport();

        parent::tearDown();
    }

    #[Test]
    public function kept_parts_keep_the_rows_that_arrived_after_the_export_and_the_rest_is_replaced(): void
    {
        [$package, $picture] = $this->packageOfThisSite(3);

        // What the live shop received after the package was made.
        $this->plantRow('contact_messages', ['email' => 'buyer@live.test']);
        $this->plantRow('part_inquiries', ['email' => 'asker@live.test', 'oem_number' => 'OEM-1']);
        $this->plantRow('newsletter_subscribers', ['email' => 'reader@live.test']);
        // And something that is NOT kept: it must go, as before.
        $this->plantRow('redirects', ['from_url' => '/live-only', 'to_url' => '/x']);

        $id = $this->confirmedRun($package, ['keep' => ['customers', 'marketing']]);
        $progress = $this->advanceUntil($id, 'seed.done', 120.0);

        $this->assertNotContains($progress['status'], ['failed', 'rolled_back', 'rollback_failed'], json_encode($progress['error'] ?? null));
        $this->assertSame(1, DB::table('contact_messages')->where('email', 'buyer@live.test')->count());
        $this->assertSame(1, DB::table('part_inquiries')->where('email', 'asker@live.test')->count());
        $this->assertSame(1, DB::table('newsletter_subscribers')->where('email', 'reader@live.test')->count());
        $this->assertSame($picture['redirects'], $this->picture()['redirects'], 'content is replaced by the package');
        $this->assertSame($picture['products'], $this->picture()['products'], 'the catalog is replaced by the package');

        $kept = $this->store()->find($id)->package['kept'];
        $this->assertSame(['customers', 'marketing'], $kept['groups']);
        $this->assertContains('part_inquiries', $kept['tables']);
        $this->assertSame(1, $kept['rows']['contact_messages']);
        $this->assertArrayNotHasKey('contact_messages', $this->store()->find($id)->package['loaded']);
    }

    #[Test]
    public function without_keeping_the_same_rows_are_emptied_as_before(): void
    {
        [$package] = $this->packageOfThisSite(3);
        $this->plantRow('contact_messages', ['email' => 'buyer@live.test']);

        $id = $this->confirmedRun($package);
        $this->advanceUntil($id, 'audit.done', 120.0);

        $this->assertSame(0, DB::table('contact_messages')->count());
    }

    #[Test]
    public function a_kept_seed_backed_part_is_not_emptied_and_seeded_again(): void
    {
        [$package] = $this->packageOfThisSite(3);
        $carrier = $this->plantRow('carriers', ['name' => 'Live Courier']);

        $id = $this->confirmedRun($package, ['keep' => ['shipping_tax']]);
        $progress = $this->advanceUntil($id, 'seed.done', 120.0);

        $this->assertNotContains($progress['status'], ['failed', 'rolled_back', 'rollback_failed'], json_encode($progress['error'] ?? null));
        $this->assertSame('Live Courier', DB::table('carriers')->where('id', $carrier)->value('name'));
        $this->assertArrayNotHasKey('shipping_tax', (array) ($this->store()->find($id)->package['seeded'] ?? []));
    }

    #[Test]
    public function the_live_catalog_activity_stays_while_the_products_come_from_the_package(): void
    {
        [$package] = $this->packageOfThisSite(3);
        $products = Product::query()->orderBy('id')->pluck('id')->all();

        // Sold out on the live shop after the export, and a review left meanwhile (one even for a product the package lacks).
        DB::table('products')->where('id', $products[0])->update(['is_in_stock' => false]);
        // (Only a review whose product is not in the table is checked for survival: SQLite cannot switch foreign keys off inside
        // the test transaction, so emptying `products` cascades into the reviews of existing products. MySQL's TRUNCATE never does.)
        $review = $this->plantRow('product_reviews', ['product_id' => 987654]);

        $id = $this->confirmedRun($package, ['keep_catalog_activity' => true]);
        $progress = $this->advanceUntil($id, 'audit.done', 120.0);

        $this->assertNotContains($progress['status'], ['failed', 'rolled_back', 'rollback_failed'], json_encode($progress['error'] ?? null));
        $this->assertFalse((bool) DB::table('products')->where('id', $products[0])->value('is_in_stock'), 'sold out on the live shop: stays sold out');
        $this->assertTrue((bool) DB::table('products')->where('id', $products[2])->value('is_in_stock'));
        $this->assertSame(1, DB::table('product_reviews')->where('id', $review)->count(), 'the review table was not emptied');

        $state = $this->store()->find($id);
        $this->assertSame(1, $state->package['kept']['stock_restored']);
        $this->assertSame(1, $state->package['kept']['rows']['product_reviews']);
        $this->assertArrayNotHasKey('product_reviews', $state->package['loaded']);
        $this->assertContains(1, array_values($state->package['audit']['orphans']), 'a kept review pointing at a product the package lacks is reported');
    }

    #[Test]
    public function only_parts_that_can_be_kept_are_accepted_and_what_they_need_is_kept_too(): void
    {
        $registry = new GroupRegistry;

        $this->assertSame(['groups' => [], 'added' => []], KeptOnSite::resolve(['', ' '], $registry));

        foreach (['core', 'catalog', 'content', 'system', 'nonsense'] as $refused) {
            try {
                KeptOnSite::resolve([$refused], $registry);
                $this->fail("{$refused} must not be keepable");
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }

        $sales = KeptOnSite::resolve(['sales'], $registry);
        $this->assertContains('sales', $sales['groups']);
        $this->assertSame(array_values(array_diff($sales['groups'], ['sales'])), $sales['added']);
        $this->assertEmpty(array_diff($sales['groups'], array_map(static fn ($g): string => $g->value, KeptOnSite::keepable())));
    }
}
