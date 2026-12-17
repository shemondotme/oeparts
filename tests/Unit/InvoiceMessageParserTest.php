<?php

namespace Tests\Unit;

use App\Services\InvoiceMessageParser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class InvoiceMessageParserTest extends TestCase
{
    #[Test]
    public function it_reads_the_real_whatsapp_message(): void
    {
        $r = (new InvoiceMessageParser)->parse("Ho\nHi\nNeed one more invoice for same Israeli\n95B121065 120€\nShipping 125€\nTotal 245");

        $this->assertSame([
            ['description' => '95B121065', 'unit_price' => '120.00'],
            ['description' => 'Shipping', 'unit_price' => '125.00'],
        ], $r['lines']);
        $this->assertSame('245.00', $r['stated_total']);
        $this->assertSame('245.00', $r['sum']);
        $this->assertTrue($r['matches']);
    }

    #[Test]
    public function a_part_number_that_ends_in_digits_is_not_split_into_a_price(): void
    {
        $r = (new InvoiceMessageParser)->parse('95B121065 120€');

        $this->assertSame('95B121065', $r['lines'][0]['description']);
        $this->assertSame('120.00', $r['lines'][0]['unit_price']);
    }

    #[Test]
    public function a_wrong_total_is_reported_not_added(): void
    {
        $r = (new InvoiceMessageParser)->parse("Window 1040\nShipping 151.43\nTotal 1200");

        $this->assertSame('1191.43', $r['sum']);
        $this->assertSame('1200.00', $r['stated_total']);
        $this->assertFalse($r['matches']);
        $this->assertCount(2, $r['lines'], 'the total line is not an invoice line');
    }

    #[Test]
    public function without_a_total_line_nothing_is_compared(): void
    {
        $r = (new InvoiceMessageParser)->parse('Shipping 125€');

        $this->assertNull($r['stated_total']);
        $this->assertNull($r['matches']);
    }

    #[Test]
    public function greetings_and_lines_without_a_price_are_ignored(): void
    {
        $r = (new InvoiceMessageParser)->parse("Hi\n\nNeed an invoice please\n120€\n");

        $this->assertSame([], $r['lines'], 'a bare price has no description to print');
        $this->assertSame('0.00', $r['sum']);
    }

    /** @return array<string, array{string, string}> */
    public static function priceFormats(): array
    {
        return [
            'euro sign after' => ['Shipping 125€', '125.00'],
            'euro sign before' => ['Shipping €125', '125.00'],
            'eur word' => ['Shipping 125 eur', '125.00'],
            'comma decimals' => ['Shipping 125,50€', '125.50'],
            'dot decimals' => ['Shipping 125.5', '125.50'],
            'colon' => ['Shipping: 125', '125.00'],
            'thousands comma' => ['Engine 1,200€', '1200.00'],
            'thousands space' => ['Engine 1 200 eur', '1200.00'],
            'european thousands and decimals' => ['Engine 1.200,50', '1200.50'],
            'english thousands and decimals' => ['Engine 1,200.50', '1200.50'],
        ];
    }

    #[Test]
    #[DataProvider('priceFormats')]
    public function it_understands_common_ways_of_writing_a_price(string $line, string $expected): void
    {
        $r = (new InvoiceMessageParser)->parse($line);

        $this->assertCount(1, $r['lines']);
        $this->assertSame($expected, $r['lines'][0]['unit_price']);
    }
}
