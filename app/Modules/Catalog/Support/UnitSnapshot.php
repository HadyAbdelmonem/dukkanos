<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Support;

use App\Shared\Quantity\Quantity;

/**
 * An immutable snapshot of a quantity in a unit (F3.2, plan §0.8).
 * Created once by `UnitConversionService::snapshot()` — it freezes
 * the conversion factor and the unit's display name as they were
 * at that moment. Later factor edits, base changes, unit renames
 * or unit deletions never touch an already-created snapshot.
 *
 * Future posting features (F6–F8) embed these four columns on
 * their line/movement tables: `unit_id`, `unit_quantity`,
 * `conversion_factor_snapshot`, `base_quantity`.
 */
final readonly class UnitSnapshot
{
    public function __construct(
        public int $unitId,
        public Quantity $unitQuantity,
        public string $conversionFactor,
        public Quantity $baseQuantity,
        public string $unitDisplayName,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'unit_id' => $this->unitId,
            'unit_quantity' => $this->unitQuantity->toStorageString(),
            'conversion_factor_snapshot' => $this->conversionFactor,
            'base_quantity' => $this->baseQuantity->toStorageString(),
            'unit_display_name' => $this->unitDisplayName,
        ];
    }
}
