<?php

declare(strict_types=1);

namespace App\Shared\LinkedRecords;

/**
 * The link builders for the linked-records
 * graph (F5.10). A link the user may see
 * carries its URL and amount; a restricted
 * link carries neither — only its label,
 * number and the explicit `restricted`
 * status (E5.19: no leakage via props or
 * URLs).
 */
final class LinkedRecords
{
    /**
     * @return array{type: string, id: int|string, label: string, number: string|null, status: string, url: string|null, amount: string|null}
     */
    public static function link(string $type, int|string $id, string $label, ?string $number, string $status, ?string $url, ?string $amount = null): array
    {
        return [
            'type' => $type,
            'id' => $id,
            'label' => $label,
            'number' => $number,
            'status' => $status,
            'url' => $url,
            'amount' => $amount,
        ];
    }

    /**
     * A link the user may not see: no URL,
     * no amount — only the explicit status.
     *
     * @return array{type: string, id: int|string, label: string, number: string|null, status: string, url: null, amount: null}
     */
    public static function restricted(string $type, int|string $id, string $label, ?string $number): array
    {
        return [
            'type' => $type,
            'id' => $id,
            'label' => $label,
            'number' => $number,
            'status' => 'restricted',
            'url' => null,
            'amount' => null,
        ];
    }
}
