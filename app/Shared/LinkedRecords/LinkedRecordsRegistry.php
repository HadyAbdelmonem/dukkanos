<?php

declare(strict_types=1);

namespace App\Shared\LinkedRecords;

use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;

/**
 * The linked-records seam (F5.10, E5.18):
 * one resolver per record type. A resolver
 * returns the record's own display info
 * plus its links — both directions: from a
 * payment you reach its journal, and from
 * the journal you reach its payment. A
 * resolver returns null when the record
 * does not exist (or belongs to another
 * business). A link whose target the user
 * may not see is returned with `url: null`
 * and `status: 'restricted'` — never with
 * its amounts (E5.19). New types (invoice,
 * stock, cheque, attachment) register
 * when F6/F7/F8 build them.
 *
 * Node shape:
 * `array{type: string, id: int|string, label: string, number: string|null, status: string, url: string|null, amount: string|null, links: list<array{type: string, id: int|string, label: string, number: string|null, status: string, url: string|null, amount: string|null}>}`
 */
final class LinkedRecordsRegistry
{
    /** @var array<string, callable(Business, User, int|string): ?array{type: string, id: int|string, label: string, number: string|null, status: string, url: string|null, amount: string|null, links: list<array{type: string, id: int|string, label: string, number: string|null, status: string, url: string|null, amount: string|null}>}> */
    private static array $resolvers = [];

    /** @param  callable(Business, User, int|string): ?array{type: string, id: int|string, label: string, number: string|null, status: string, url: string|null, amount: string|null, links: list<array{type: string, id: int|string, label: string, number: string|null, status: string, url: string|null, amount: string|null}>}  $resolver */
    public static function register(string $type, callable $resolver): void
    {
        self::$resolvers[$type] = $resolver;
    }

    public static function has(string $type): bool
    {
        return isset(self::$resolvers[$type]);
    }

    /** @return array{type: string, id: int|string, label: string, number: string|null, status: string, url: string|null, amount: string|null, links: list<array{type: string, id: int|string, label: string, number: string|null, status: string, url: string|null, amount: string|null}>}|null */
    public static function resolve(Business $business, User $user, string $type, int|string $id): ?array
    {
        $resolver = self::$resolvers[$type] ?? null;

        if ($resolver === null) {
            return null;
        }

        return $resolver($business, $user, $id);
    }
}
