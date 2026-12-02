<?php

declare(strict_types=1);

namespace App\Modules\Business\Models;

use App\Shared\Tenancy\BelongsToBusiness;
use Database\Factories\BusinessSettingsFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Settings for one business (F2.3). One row per business; the single
 * source of truth for currency/timezone — `businesses.base_currency`
 * and `businesses.timezone` are denormalised copies kept in sync by
 * `UpdateBusinessSettingsAction` (plan §0.3).
 *
 * Defaults are the Phase 0 §6 confirmed values (plan §0.2).
 *
 * @property int $id
 * @property int $business_id
 * @property string $currency
 * @property string $timezone
 * @property string $fiscal_year_start
 * @property bool $negative_stock_allowed
 * @property string $return_policy
 * @property string $shortage_policy
 * @property string $rounding_mode
 * @property string|null $approval_threshold_amount
 * @property string|null $price_change_threshold_percent The F7.6 price-change threshold (%), at which a purchase-price change is flagged.
 * @property string|null $first_warehouse_name First-run wizard (F2.8):
 *                                             intended name of the first warehouse, seeded by F6 when the
 *                                             business has no warehouse yet.
 * @property string|null $first_cashbox_name First-run wizard (F2.8):
 *                                           intended name of the first cashbox, seeded by Phase 5 when the
 *                                           business has no cash account yet.
 * @property bool $vat_enabled
 * @property string $default_tax_class
 * @property bool $tax_inclusive
 * @property array<string, mixed>|null $scale_barcode_config
 */
#[Fillable(['business_id', 'currency', 'timezone', 'fiscal_year_start', 'negative_stock_allowed', 'return_policy', 'shortage_policy', 'rounding_mode', 'approval_threshold_amount', 'price_change_threshold_percent', 'first_warehouse_name', 'first_cashbox_name', 'vat_enabled', 'default_tax_class', 'tax_inclusive', 'scale_barcode_config', 'duplicate_reference_block'])]
final class BusinessSettings extends Model
{
    use BelongsToBusiness;

    /** @use HasFactory<BusinessSettingsFactory> */
    use HasFactory;

    public const RETURN_LINKED_ONLY = 'linked_only';

    public const RETURN_ALLOW_UNLINKED = 'allow_unlinked';

    public const RETURN_POLICIES = [self::RETURN_LINKED_ONLY, self::RETURN_ALLOW_UNLINKED];

    public const SHORTAGE_BUSINESS_LOSS = 'business_loss';

    public const SHORTAGE_EMPLOYEE_RECEIVABLE = 'employee_receivable';

    public const SHORTAGE_POLICIES = [self::SHORTAGE_BUSINESS_LOSS, self::SHORTAGE_EMPLOYEE_RECEIVABLE];

    public const ROUNDING_HALF_UP = 'half_up';

    public const ROUNDING_MODES = [self::ROUNDING_HALF_UP];

    /**
     * The factory for this model. Set explicitly because the model lives
     * in the Business module (see Business::newFactory()).
     */
    protected static function newFactory(): BusinessSettingsFactory
    {
        return BusinessSettingsFactory::new();
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'negative_stock_allowed' => 'boolean',
            'approval_threshold_amount' => 'decimal:4',
            'price_change_threshold_percent' => 'decimal:2',
            'vat_enabled' => 'boolean',
            'tax_inclusive' => 'boolean',
            'scale_barcode_config' => 'array',
            'duplicate_reference_block' => 'boolean',
        ];
    }

    /** @return BelongsTo<Business, $this> */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }
}
