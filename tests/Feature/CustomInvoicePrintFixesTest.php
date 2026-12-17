<?php

namespace Tests\Feature;

use App\Enums\CustomInvoiceStatus;
use App\Filament\Resources\CustomInvoiceResource\Pages\CreateCustomInvoice;
use App\Models\Admin;
use App\Models\CustomInvoice;
use App\Services\CustomInvoiceService;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Gaps found while issuing real custom invoices to a client outside the EU:
 * the client's country (Israel) could not be picked, the PDF printed the bare
 * country code, the seller's Lithuanian address printed broken letters with the
 * PDF core fonts, and every free line (shipping) printed "1 pcs".
 */
class CustomInvoicePrintFixesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesSeeder::class);
        $this->actingAs(Admin::factory()->create()->assignRole('super_admin'), 'admin');
    }

    private function invoice(array $overrides = []): CustomInvoice
    {
        return CustomInvoice::create(array_merge([
            'invoice_number' => 'INV-FIX-000001',
            'status' => CustomInvoiceStatus::Draft,
            'client_name' => 'Avichai Pines', 'client_company' => 'A.P Trade Cars LTD',
            'client_address_line1' => 'ALON 3', 'client_city' => 'MISMHAR AYALON', 'client_postal_code' => '997820',
            'client_country_code' => 'IL',
            'currency' => 'EUR', 'issue_date' => now()->toDateString(), 'due_date' => now()->addDays(30)->toDateString(),
            'items' => [
                ['description' => 'Right side Bentley Continental Window 3Sd845022', 'quantity' => 1, 'unit_price' => 1040],
                ['description' => 'Shipping', 'quantity' => 1, 'unit_price' => 151.43],
            ],
            'vat_treatment' => 'export', 'vat_rate' => 0,
        ], $overrides));
    }

    private function html(CustomInvoice $invoice): string
    {
        return view('pdf.custom-invoice', app(CustomInvoiceService::class)->viewData($invoice))->render();
    }

    #[Test]
    public function every_country_can_be_picked_and_eu_names_are_unchanged(): void
    {
        $countries = config('countries');

        $this->assertSame('Israel', $countries['IL'] ?? null);
        $this->assertSame('Lithuania', $countries['LT'] ?? null);
        $this->assertSame('United Kingdom', $countries['GB'] ?? null);
        $this->assertGreaterThanOrEqual(245, count($countries), 'the whole ISO 3166-1 list, not only EU + a few extras');
        $this->assertSame(array_values($countries), collect($countries)->sort(fn ($a, $b) => strnatcasecmp($a, $b))->values()->all(), 'sorted by name');
    }

    #[Test]
    public function country_name_turns_a_code_into_its_english_name(): void
    {
        $this->assertSame('Israel', country_name('IL'));
        $this->assertSame('Israel', country_name(' il '));
        $this->assertSame('ZZ', country_name('ZZ'), 'unknown codes pass through');
        $this->assertNull(country_name(null));
        $this->assertSame('', country_name(''));
    }

    #[Test]
    public function the_pdf_prints_the_country_name_with_fonts_that_have_lithuanian_letters(): void
    {
        $html = $this->html($this->invoice());

        $this->assertStringContainsString('Israel', $html);
        $this->assertStringNotContainsString('>IL<', preg_replace('/\s+/', '', $html));
        preg_match_all('/font-family:\s*([^;]+);/', $html, $fonts);
        $this->assertNotEmpty($fonts[1]);
        foreach ($fonts[1] as $family) {
            $this->assertStringContainsString('DejaVu Sans', $family, 'every font is DejaVu (has Lithuanian letters)');
            $this->assertStringNotContainsStringIgnoringCase('helvetica', $family);
            $this->assertStringNotContainsStringIgnoringCase('courier', $family);
        }
    }

    #[Test]
    public function a_free_line_has_no_unit_unless_one_is_typed(): void
    {
        $component = Livewire::test(CreateCustomInvoice::class);
        $firstLine = collect($component->get('data.items'))->first();
        $this->assertIsArray($firstLine, 'the form starts with one empty line');
        $this->assertTrue(blank($firstLine['unit'] ?? null), 'the starting line has no unit prefilled');

        $component
            ->fillForm([
                'client_name' => 'Avichai Pines', 'client_address_line1' => 'ALON 3', 'client_city' => 'MISMHAR AYALON',
                'client_country_code' => 'IL', 'issue_date' => now()->toDateString(), 'due_date' => now()->addDays(30)->toDateString(),
                'currency' => 'EUR', 'vat_treatment' => 'export', 'payment_method' => 'bank_transfer',
                'items' => [
                    ['description' => 'Additional shipping cost', 'quantity' => 1, 'unit_price' => 250],
                ],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $invoice = CustomInvoice::firstOrFail();
        $this->assertSame('IL', $invoice->client_country_code);
        $this->assertSame('', (string) ($invoice->items[0]['unit'] ?? ''));
        $this->assertSame('250.00', (string) $invoice->total);
        $this->assertStringNotContainsString('pcs', $this->html($invoice));
    }
}
