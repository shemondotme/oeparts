<?php

namespace App\Services;

/**
 * Reads a short chat message such as
 *
 *     Need one more invoice for same Israeli
 *     95B121065 120€
 *     Shipping 125€
 *     Total 245
 *
 * into invoice lines. A line is "<text> <price>" with the price last, written 120€, €120, 120 eur, 120,50 or
 * 1 200.50. A line whose text is just "Total" is not a charge: it is the figure the sender expects, so the
 * caller can compare it with what the lines add up to. Everything else (greetings, "need an invoice for…")
 * is ignored. Nothing is invented: an unreadable line is simply left out.
 */
class InvoiceMessageParser
{
    /**
     * @return array{lines: list<array{description: string, unit_price: string}>, stated_total: ?string, sum: string, matches: ?bool}
     */
    public function parse(string $message): array
    {
        $lines = [];
        $stated = null;

        foreach (preg_split('/\R+/u', $message) ?: [] as $raw) {
            $row = trim($raw);
            if ($row === '') {
                continue;
            }

            if (! preg_match('/^(?<text>.*?)[\s:=\-–]*(?:€\s*)?(?<![\p{L}\d])(?<price>\d{1,3}(?:[ ,.]\d{3})*(?:[.,]\d{1,2})?|\d+(?:[.,]\d{1,2})?)\s*(?:€|eur(?:o|os)?)?\s*$/iu', $row, $m)) {
                continue;
            }

            $price = $this->number($m['price']);
            $text = trim($m['text'], " \t:-–=€");

            if ($text === '') {
                // A bare "120€" has no description to put on the invoice.
                continue;
            }

            if (preg_match('/^(grand\s+)?total$/iu', $text)) {
                $stated = $price;

                continue;
            }

            $lines[] = ['description' => $text, 'unit_price' => $price];
        }

        $sum = '0.00';
        foreach ($lines as $line) {
            $sum = bcadd($sum, $line['unit_price'], 2);
        }

        return [
            'lines' => $lines,
            'stated_total' => $stated,
            'sum' => $sum,
            'matches' => $stated === null ? null : bccomp($stated, $sum, 2) === 0,
        ];
    }

    /** "1 200,50" / "1,200.50" / "120" → "1200.50" / "1200.50" / "120.00" */
    private function number(string $raw): string
    {
        $raw = str_replace(' ', '', trim($raw));

        $comma = strrpos($raw, ',');
        $dot = strrpos($raw, '.');

        if ($comma !== false && $dot !== false) {
            // The separator that comes last is the decimal point, the other one groups thousands.
            $decimal = $comma > $dot ? ',' : '.';
            $raw = str_replace($decimal === ',' ? '.' : ',', '', $raw);
            $raw = str_replace(',', '.', $raw);
        } elseif ($comma !== false || $dot !== false) {
            $sep = $comma !== false ? ',' : '.';
            $parts = explode($sep, $raw);
            // "1,200" / "1.200" with exactly three digits after a single separator is a thousands group.
            if (count($parts) > 2 || (strlen(end($parts)) === 3 && strlen($parts[0]) <= 3 && $parts[0] !== '0')) {
                $raw = implode('', $parts);
            } else {
                $raw = str_replace(',', '.', $raw);
            }
        }

        return number_format((float) $raw, 2, '.', '');
    }
}
