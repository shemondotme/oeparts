<?php

namespace Tests\Feature;

use App\Enums\InvoiceDocumentType;
use App\Enums\InvoiceVatTreatment;
use App\Filament\Resources\CustomInvoiceResource;
use App\Filament\Resources\CustomInvoiceResource\Pages\CreateCustomInvoice;
use App\Filament\Resources\CustomInvoiceResource\Pages\EditCustomInvoice;
use App\Models\Admin;
use App\Models\CustomInvoice;
use App\Models\InvoiceClient;
use App\Services\CustomInvoiceService;
use App\Services\InvoiceCalculator;
use App\Services\SequenceService;
use Database\Seeders\RolesSeeder;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The faster invoice form: live preview, a VAT treatment suggested from the client's country
 * (always overridable), quick-add lines and "start from a message".
 */
class CustomInvoiceBuilderUxTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesSeeder::class);
        $this->actingAs(Admin::factory()->create()->assignRole('super_admin'), 'admin');
    }

    // ---- the VAT suggestion ----------------------------------------------------------

    #[Test]
    public function vat_is_suggested_from_the_clients_country(): void
    {
        $this->assertSame(InvoiceVatTreatment::Standard, InvoiceVatTreatment::suggestFor('LT', null, 'LT'), 'home country: charge VAT');
        $this->assertSame(InvoiceVatTreatment::Export, InvoiceVatTreatment::suggestFor('IL', null, 'LT'));
        $this->assertSame(InvoiceVatTreatment::Export, InvoiceVatTreatment::suggestFor('JP', '123', 'LT'));
        $this->assertSame(InvoiceVatTreatment::Export, InvoiceVatTreatment::suggestFor('GB', null, 'LT'), 'the UK, Norway and Switzerland are outside the EU');
        $this->assertSame(InvoiceVatTreatment::IntraEu, InvoiceVatTreatment::suggestFor('DE', 'DE123456789', 'LT'));
        $this->assertSame(InvoiceVatTreatment::Standard, InvoiceVatTreatment::suggestFor('DE', '', 'LT'), 'an EU buyer without a VAT number is charged VAT');
        $this->assertSame(InvoiceVatTreatment::Standard, InvoiceVatTreatment::suggestFor(null), 'no country, no opinion');
    }

    #[Test]
    public function choosing_a_country_suggests_the_treatment_in_the_form(): void
    {
        Livewire::test(CreateCustomInvoice::class)
            ->fillForm(['client_country_code' => 'LT'])
            ->set('data.client_country_code', 'IL')
            ->assertSet('data.vat_treatment', 'export')
            ->set('data.client_country_code', 'LT')
            ->assertSet('data.vat_treatment', 'standard');
    }

    #[Test]
    public function a_treatment_picked_by_hand_is_never_overwritten_by_the_country(): void
    {
        Livewire::test(CreateCustomInvoice::class)
            ->set('data.client_country_code', 'IL')
            ->assertSet('data.vat_treatment', 'export')
            ->set('data.vat_treatment', 'standard')
            ->set('data.client_country_code', 'JP')
            ->assertSet('data.vat_treatment', 'standard', 'the admin chose Standard, so a new country does not undo it');
    }

    #[Test]
    public function vat_can_be_charged_to_an_export_client_at_any_rate_and_removed_again(): void
    {
        $base = [
            'client_name' => 'Avichai Pines', 'client_address_line1' => 'ALON 3', 'client_city' => 'MISMHAR AYALON',
            'client_country_code' => 'IL', 'issue_date' => now()->toDateString(), 'due_date' => now()->addDays(30)->toDateString(),
            'currency' => 'EUR', 'payment_method' => 'bank_transfer',
            'items' => [['description' => 'Window', 'quantity' => 1, 'unit_price' => 100]],
        ];

        Livewire::test(CreateCustomInvoice::class)
            ->fillForm($base + ['vat_treatment' => 'standard', 'vat_rate' => 21])
            ->call('create')->assertHasNoFormErrors();
        $charged = CustomInvoice::latest('id')->firstOrFail();
        $this->assertSame('21.00', (string) $charged->vat_amount);
        $this->assertSame('121.00', (string) $charged->total);

        Livewire::test(CreateCustomInvoice::class)
            ->fillForm($base + ['vat_treatment' => 'standard', 'vat_rate' => 0])
            ->call('create')->assertHasNoFormErrors();
        $zero = CustomInvoice::latest('id')->firstOrFail();
        $this->assertSame('0.00', (string) $zero->vat_amount);
        $this->assertSame('100.00', (string) $zero->total);
    }

    // ---- quick-add lines ---------------------------------------------------------------

    #[Test]
    public function the_quick_shipping_button_replaces_the_empty_first_line(): void
    {
        $c = Livewire::test(CreateCustomInvoice::class)
            ->callAction(TestAction::make('quickShipping')->schemaComponent('quickLines'));

        $items = array_values($c->get('data.items'));
        $this->assertCount(1, $items, 'the untouched starting line is not left behind');
        $this->assertSame('Shipping', $items[0]['description']);
        $this->assertSame(1, (int) $items[0]['quantity']);
        $this->assertArrayHasKey('product_id', $items[0], 'every repeater field is present, or the browser form errors');
        $this->assertArrayHasKey('vat_rate', $items[0]);
        $this->assertTrue(blank($items[0]['unit']), 'no unit unless typed');
    }

    #[Test]
    public function quick_lines_are_added_after_lines_already_filled_in(): void
    {
        $c = Livewire::test(CreateCustomInvoice::class)
            ->fillForm(['items' => [['description' => 'Window', 'quantity' => 1, 'unit_price' => 1040]]])
            ->callAction(TestAction::make('quickAdditionalShipping')->schemaComponent('quickLines'));

        $items = array_values($c->get('data.items'));
        $this->assertSame(['Window', 'Additional shipping cost'], array_column($items, 'description'));
    }

    // ---- start from a message ------------------------------------------------------------

    #[Test]
    public function a_pasted_message_fills_the_lines_and_the_matching_client(): void
    {
        InvoiceClient::create([
            'name' => 'Avichai Pines', 'company' => 'A.P Trade Cars LTD', 'vat_number' => '515438745',
            'address_line1' => 'ALON 3', 'city' => 'MISMHAR AYALON', 'postal_code' => '997820', 'country_code' => 'IL',
        ]);

        $c = Livewire::test(CreateCustomInvoice::class)
            ->set('data.paste_message', "Need one more invoice for same Israeli\n95B121065 120€\nShipping 125€\nTotal 245")
            ->callAction(TestAction::make('readMessage')->schemaComponent('messageActions'));

        $items = array_values($c->get('data.items'));
        $this->assertSame(['95B121065', 'Shipping'], array_column($items, 'description'));
        $this->assertSame(['120.00', '125.00'], array_column($items, 'unit_price'));
        $this->assertSame('A.P Trade Cars LTD', $c->get('data.client_company'));
        $this->assertSame('IL', $c->get('data.client_country_code'));
        $this->assertSame('export', $c->get('data.vat_treatment'));
    }

    // ---- the live preview ------------------------------------------------------------------

    #[Test]
    public function the_form_shows_a_live_preview_of_what_has_been_typed(): void
    {
        Livewire::test(CreateCustomInvoice::class)
            ->fillForm([
                'client_name' => 'Avichai Pines', 'client_company' => 'A.P Trade Cars LTD', 'client_address_line1' => 'ALON 3',
                'client_city' => 'MISMHAR AYALON', 'client_country_code' => 'IL', 'vat_treatment' => 'export',
                'items' => [['description' => 'Previewed window', 'quantity' => 1, 'unit_price' => 1040]],
            ])
            ->assertSeeHtml('srcdoc=')
            ->assertSeeHtml('Previewed window')
            ->assertSeeHtml('A.P Trade Cars LTD');

        $this->assertSame(0, CustomInvoice::count(), 'a preview never saves anything');
    }

    // ---- per-line condition and customs details ----------------------------------------------

    private function invoiceWithDetails(string $language = 'en'): CustomInvoice
    {
        return CustomInvoice::create([
            'invoice_number' => 'INV-DET-000001', 'status' => 'draft', 'language' => $language,
            'client_name' => 'Avichai Pines', 'client_address_line1' => 'ALON 3', 'client_city' => 'MISMHAR AYALON', 'client_country_code' => 'IL',
            'currency' => 'EUR', 'issue_date' => now()->toDateString(), 'due_date' => now()->addDays(30)->toDateString(),
            'vat_treatment' => 'export', 'vat_rate' => 0,
            'items' => [
                ['description' => 'Right side Bentley Window', 'quantity' => 1, 'unit_price' => 1040, 'condition' => 'used',
                    'hs_code' => '8708.29', 'origin_country' => 'DE', 'weight' => '12.50'],
                ['description' => 'Shipping', 'quantity' => 1, 'unit_price' => 151.43],
            ],
        ]);
    }

    #[Test]
    public function a_line_can_carry_condition_and_customs_details(): void
    {
        $lines = app(InvoiceCalculator::class)->calculate([
            ['description' => 'Window', 'quantity' => 1, 'unit_price' => 10, 'condition' => 'used', 'hs_code' => ' 8708.29 ', 'origin_country' => 'de', 'weight' => '12,5'],
            ['description' => 'Odd', 'quantity' => 1, 'unit_price' => 10, 'condition' => 'broken'],
        ], 'export', 0)['lines'];

        $this->assertSame(['used', '8708.29', 'DE', '12.50'], [$lines[0]['condition'], $lines[0]['hs_code'], $lines[0]['origin_country'], $lines[0]['weight']]);
        $this->assertSame(['', '', '', ''], [$lines[1]['condition'], $lines[1]['hs_code'], $lines[1]['origin_country'], $lines[1]['weight']], 'an unknown condition is ignored, nothing is invented');
    }

    #[Test]
    public function the_pdf_prints_those_details_under_the_description_in_the_documents_language(): void
    {
        $en = view('pdf.custom-invoice', app(CustomInvoiceService::class)->viewData($this->invoiceWithDetails('en')))->render();
        $this->assertStringContainsString('Condition: Used · HS code: 8708.29 · Origin: Germany · Weight: 12.5 kg', $en);
        $this->assertSame(1, substr_count($en, 'class="line-note"'), 'the plain shipping line has no note');

        CustomInvoice::query()->delete();
        $de = view('pdf.custom-invoice', app(CustomInvoiceService::class)->viewData($this->invoiceWithDetails('de')))->render();
        $this->assertStringContainsString('Zustand: Gebraucht', $de);
        $this->assertStringContainsString('HS-Code: 8708.29', $de);
    }

    // ---- reuse a line from an earlier document -------------------------------------------------

    #[Test]
    public function a_line_typed_once_can_be_reused_from_a_past_invoice(): void
    {
        $old = $this->invoiceWithDetails();

        $c = Livewire::test(CreateCustomInvoice::class)
            ->callAction(TestAction::make('reuseLine')->schemaComponent('quickLines'), ['source' => $old->id.':0']);

        $items = array_values($c->get('data.items'));
        $this->assertCount(1, $items, 'the empty starting line is replaced');
        $this->assertSame('Right side Bentley Window', $items[0]['description']);
        $this->assertEquals(1040, $items[0]['unit_price']);
        $this->assertSame('used', $items[0]['condition']);
        $this->assertSame('8708.29', $items[0]['hs_code']);
        $this->assertSame(1, (int) $items[0]['quantity'], 'a reused line starts at quantity 1');
    }

    #[Test]
    public function past_lines_are_searchable_and_listed_once(): void
    {
        $this->invoiceWithDetails();
        CustomInvoice::create([
            'invoice_number' => 'INV-DET-000002', 'status' => 'draft', 'client_name' => 'X', 'client_address_line1' => 'a', 'client_city' => 'b',
            'client_country_code' => 'IL', 'currency' => 'EUR', 'issue_date' => now()->toDateString(), 'due_date' => now()->toDateString(),
            'items' => [['description' => 'Shipping', 'quantity' => 1, 'unit_price' => 151.43], ['description' => 'Other', 'quantity' => 1, 'unit_price' => 5]],
        ]);

        $method = new \ReflectionMethod(CustomInvoiceResource::class, 'pastLineOptions');
        $all = $method->invoke(null);
        $this->assertCount(3, $all, 'Shipping at the same price appears once');
        $this->assertCount(1, $method->invoke(null, 'bentley'));
        $this->assertCount(0, $method->invoke(null, 'nothing like this'));
    }

    #[Test]
    public function the_form_shows_the_number_the_new_document_will_get_without_using_it_up(): void
    {
        $service = app(SequenceService::class);
        $first = $service->peekDocumentNumber(InvoiceDocumentType::Invoice);
        $this->assertSame($first, $service->peekDocumentNumber(InvoiceDocumentType::Invoice), 'peeking twice does not move the counter');

        Livewire::test(CreateCustomInvoice::class)->assertSee($first);

        $this->assertSame($first, $service->nextDocumentNumber(InvoiceDocumentType::Invoice), 'the number shown is the one then really issued');
        $this->assertNotSame($first, $service->peekDocumentNumber(InvoiceDocumentType::Invoice));
    }

    // ---- autosaved draft (kept in the browser) ------------------------------------------------------

    #[Test]
    public function a_new_document_offers_the_browser_draft_but_an_existing_one_does_not(): void
    {
        $key = CustomInvoiceResource::draftStorageKey();
        $this->assertStringStartsWith('oeparts.invoice-draft.v1.', $key);

        Livewire::test(CreateCustomInvoice::class)->assertSeeHtml($key);

        $invoice = $this->invoiceWithDetails();
        Livewire::test(EditCustomInvoice::class, ['record' => $invoice->getRouteKey()])
            ->assertDontSeeHtml('oeparts.invoice-draft');
    }

    #[Test]
    public function each_admin_has_their_own_draft_slot(): void
    {
        $mine = CustomInvoiceResource::draftStorageKey();
        $this->actingAs(Admin::factory()->create()->assignRole('super_admin'), 'admin');

        $this->assertNotSame($mine, CustomInvoiceResource::draftStorageKey());
    }

    #[Test]
    public function a_saved_browser_draft_can_be_restored_into_the_form(): void
    {
        $c = Livewire::test(CreateCustomInvoice::class)->call('restoreDraft', [
            'client_name' => 'Avichai Pines', 'client_company' => 'A.P Trade Cars LTD', 'client_country_code' => 'IL',
            'paste_message' => 'must be ignored',
            'items' => ['abc' => ['description' => 'Window', 'quantity' => 1, 'unit_price' => '1040.00']],
        ]);

        $c->assertSet('data.client_company', 'A.P Trade Cars LTD');
        $this->assertSame(['Window'], array_column(array_values($c->get('data.items')), 'description'));
        $this->assertNotSame('must be ignored', $c->get('data.paste_message'));
    }
}
