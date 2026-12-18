<?php

declare(strict_types=1);

namespace App\Modules\Bridge\Support;

use App\Modules\Business\Models\Business;

/**
 * Which business a bridge request belongs to.
 *
 * DukkanOS is sold to many shops and each shop's website gets its own key, so
 * the tenant is decided by the key and by nothing else: no parameter, header
 * or body field a caller sends can move a request to another business.
 */
final class BridgeTenant
{
    /** @var array<int, string>|null */
    private static ?array $map = null;

    private static ?int $current = null;

    /**
     * business_id => key, from BRIDGE_TENANTS plus the legacy single key.
     *
     * @return array<int, string>
     */
    public static function map(): array
    {
        if (self::$map !== null) {
            return self::$map;
        }

        $decoded = json_decode((string) config('bridge.tenants_json', '[]'), true);
        $map = [];
        if (is_array($decoded)) {
            foreach ($decoded as $businessId => $key) {
                $id = (int) $businessId;
                $key = trim((string) $key);
                if ($id > 0 && $key !== '') {
                    $map[$id] = $key;
                }
            }
        }

        $legacyKey = trim((string) config('bridge.key', ''));
        $legacyBusiness = (int) config('bridge.business_id', 0);
        if ($legacyKey !== '' && $legacyBusiness > 0 && ! isset($map[$legacyBusiness])) {
            $map[$legacyBusiness] = $legacyKey;
        }

        return self::$map = $map;
    }

    /** The business this key belongs to, or null when the key is unknown. */
    public static function resolve(string $given): ?int
    {
        if ($given === '') {
            return null;
        }

        $match = null;
        foreach (self::map() as $businessId => $key) {
            if (hash_equals($key, $given)) {
                $match = $businessId;
            }
        }

        return $match;
    }

    public static function set(?int $businessId): void
    {
        self::$current = $businessId;
    }

    public static function forget(): void
    {
        self::$current = null;
        self::$map = null;
    }

    /**
     * The tenant for this request. Falls back to the configured business only
     * outside a bridge request (console commands, the internal notifier).
     */
    public static function current(): ?int
    {
        if (self::$current !== null) {
            return self::$current;
        }

        $configured = (int) config('bridge.business_id', 0);

        return $configured > 0 ? $configured : null;
    }

    public static function business(): ?Business
    {
        $id = self::current();

        return $id !== null ? Business::query()->find($id) : null;
    }
}
