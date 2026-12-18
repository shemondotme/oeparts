<?php

namespace App\Services\Migration\Import;

use App\Services\Migration\Export\DependencyResolver;
use App\Services\Migration\Export\FkGraph;
use App\Services\Migration\Groups\GroupKey;
use App\Services\Migration\Groups\GroupRegistry;

/**
 * The parts of THIS site an import leaves exactly as they are: their tables are not emptied and nothing of the package is
 * loaded into them, their files are not touched and their defaults are not put back. Made for the round trip "copy the live
 * shop, work on the copy, bring the work back": the orders, customers, inquiries and invoices that arrived on the live shop
 * meanwhile stay.
 *
 * A kept part wins over a chosen one. Core and the system tables can never be kept, nor a part that shares a table with
 * another (catalog, content). Besides whole parts, the catalog's own live activity can be kept: the product reviews, the
 * stock history and whether each product is in stock (the product rows themselves still come from the package).
 *
 * The choice is frozen into the run when it is confirmed (`options.keep`, `options.keep_catalog_activity`).
 */
final class KeptOnSite
{
    /** The parts that hold what customers do on the shop: the usual choice when the work is brought back to the live site. */
    public const ACTIVITY = [GroupKey::Customers, GroupKey::Sales, GroupKey::SalesFiles, GroupKey::Invoicing, GroupKey::Marketing, GroupKey::Carts];

    /** The catalog tables that only the live shop writes to. */
    public const CATALOG_ACTIVITY_TABLES = ['product_reviews', 'inventory_logs'];

    /** @return list<GroupKey> the parts that can be kept */
    public static function keepable(): array
    {
        return [
            GroupKey::Customers, GroupKey::Sales, GroupKey::SalesFiles, GroupKey::Invoicing, GroupKey::Marketing, GroupKey::Carts,
            GroupKey::Logs, GroupKey::AdminPrefs, GroupKey::Media, GroupKey::ShippingTax, GroupKey::CatalogFiles,
        ];
    }

    /**
     * Checks a requested list and adds the keepable parts the kept ones cannot do without (a kept table pointing, by a key
     * that may not be empty, at a part that would otherwise be replaced).
     *
     * @param  array<int, string>  $requested
     * @return array{groups: list<string>, added: list<string>}
     *
     * @throws \InvalidArgumentException a name that is not a part, or a part that cannot be kept
     */
    public static function resolve(array $requested, GroupRegistry $registry): array
    {
        $keys = [];

        foreach ($requested as $name) {
            $name = trim((string) $name);

            if ($name === '') {
                continue;
            }

            $key = GroupKey::tryFrom($name);

            if ($key === null || ! in_array($key, self::keepable(), true)) {
                throw new \InvalidArgumentException("The part \"{$name}\" cannot be kept. Parts that can be kept: ".implode(', ', array_map(static fn (GroupKey $k): string => $k->value, self::keepable())).'.');
            }

            in_array($key, $keys, true) || $keys[] = $key;
        }

        if ($keys === []) {
            return ['groups' => [], 'added' => []];
        }

        $needed = (new DependencyResolver($registry, new FkGraph))->resolve($keys)->groups;
        $added = [];

        foreach ($needed as $key) {
            if (in_array($key, self::keepable(), true) && ! in_array($key, $keys, true)) {
                $keys[] = $key;
                $added[] = $key->value;
            }
        }

        return ['groups' => array_values(array_map(static fn (GroupKey $k): string => $k->value, $keys)), 'added' => $added];
    }

    /** @return list<GroupKey> the parts this run keeps */
    public static function groups(ImportState $state): array
    {
        $groups = [];

        foreach ((array) ($state->options['keep'] ?? []) as $value) {
            $key = GroupKey::tryFrom((string) $value);

            if ($key !== null && in_array($key, self::keepable(), true) && ! in_array($key, $groups, true)) {
                $groups[] = $key;
            }
        }

        return $groups;
    }

    public static function keepsGroup(ImportState $state, GroupKey $group): bool
    {
        return in_array($group, self::groups($state), true);
    }

    /** Whether the catalog's live activity (reviews, stock history, in-stock flags) stays. */
    public static function keepsCatalogActivity(ImportState $state): bool
    {
        return ($state->options['keep_catalog_activity'] ?? false) === true;
    }

    /** @return list<string> every table this run leaves alone */
    public static function tables(ImportState $state, GroupRegistry $registry): array
    {
        $groups = self::groups($state);
        $tables = $groups === [] ? [] : $registry->tablesOf($groups);

        if (self::keepsCatalogActivity($state)) {
            $tables = [...$tables, ...self::CATALOG_ACTIVITY_TABLES];
        }

        $tables = array_values(array_unique($tables));
        sort($tables);

        return $tables;
    }

    public static function any(ImportState $state): bool
    {
        return self::groups($state) !== [] || self::keepsCatalogActivity($state);
    }
}
