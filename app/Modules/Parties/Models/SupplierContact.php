<?php

declare(strict_types=1);

namespace App\Modules\Parties\Models;

use Database\Factories\SupplierContactFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A contact person of a supplier (F5.2).
 * One primary contact per supplier, enforced
 * by the create/update Actions.
 *
 * @property int $id
 * @property int $supplier_id
 * @property string $name
 * @property string|null $role
 * @property string $phone
 * @property string|null $email
 * @property bool $is_primary
 */
#[Fillable(['supplier_id', 'name', 'role', 'phone', 'email', 'is_primary'])]
final class SupplierContact extends Model
{
    /** @use HasFactory<SupplierContactFactory> */
    use HasFactory;

    protected static function newFactory(): SupplierContactFactory
    {
        return SupplierContactFactory::new();
    }

    /** @return BelongsTo<Supplier, $this> */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['is_primary' => 'boolean'];
    }
}
