<?php

declare(strict_types=1);

namespace App\Modules\Parties\Models;

use Database\Factories\SupplierAddressFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One address of a supplier (F5.2). One
 * default address per supplier, enforced by
 * the create/update Actions.
 *
 * @property int $id
 * @property int $supplier_id
 * @property string $label
 * @property string|null $governorate
 * @property string|null $city
 * @property string|null $address
 * @property bool $is_default
 */
#[Fillable(['supplier_id', 'label', 'governorate', 'city', 'address', 'is_default'])]
final class SupplierAddress extends Model
{
    /** @use HasFactory<SupplierAddressFactory> */
    use HasFactory;

    protected static function newFactory(): SupplierAddressFactory
    {
        return SupplierAddressFactory::new();
    }

    /** @return BelongsTo<Supplier, $this> */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['is_default' => 'boolean'];
    }
}
