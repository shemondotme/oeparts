<?php

namespace App\Services\Migration\Import;

use App\Services\Migration\MigrationErrorCode;
use App\Services\Migration\MigrationException;
use Illuminate\Support\Facades\DB;

/**
 * Whether each product is in stock, as the LIVE site says. Taken before the products table is emptied, put back over the
 * package's product rows once they are loaded: a product that sold out on the live shop after the package was made stays
 * sold out. Products that are only in the package keep the package's value; products that are only on the live site are gone
 * with the rest of the old catalog.
 *
 * The file sits in the run's folder, written once (a resumed run never takes it again from an already emptied table).
 */
final class KeptStock
{
    private const FILE = 'kept-stock.json';

    private const CHUNK = 1000;

    public function __construct(private readonly ImportStateStore $store) {}

    public function capture(string $runId): void
    {
        $path = $this->path($runId);

        if (is_file($path)) {
            return;
        }

        $flags = ['in' => [], 'out' => []];

        DB::table('products')->select(['id', 'is_in_stock'])->orderBy('id')->chunk(self::CHUNK, function ($rows) use (&$flags): void {
            foreach ($rows as $row) {
                $flags[(bool) $row->is_in_stock ? 'in' : 'out'][] = (int) $row->id;
            }
        });

        is_dir(dirname($path)) || mkdir(dirname($path), 0700, true);
        $temp = $path.'.tmp';

        if (file_put_contents($temp, json_encode($flags, JSON_THROW_ON_ERROR)) === false || ! rename($temp, $path)) {
            throw new MigrationException(MigrationErrorCode::ImportFailedStep, ['stage' => 'db_clear', 'why' => 'the live stock could not be put aside']);
        }
    }

    /** @return int how many products got the live value back */
    public function apply(string $runId): int
    {
        $path = $this->path($runId);

        if (! is_file($path)) {
            return 0;
        }

        $flags = json_decode((string) file_get_contents($path), true, 4, JSON_THROW_ON_ERROR);
        $changed = 0;

        foreach (['in' => true, 'out' => false] as $side => $value) {
            foreach (array_chunk(array_map('intval', (array) ($flags[$side] ?? [])), self::CHUNK) as $ids) {
                $changed += DB::table('products')->whereIn('id', $ids)->where('is_in_stock', '!=', $value)->update(['is_in_stock' => $value]);
            }
        }

        return $changed;
    }

    private function path(string $runId): string
    {
        return $this->store->directory($runId).DIRECTORY_SEPARATOR.self::FILE;
    }
}
