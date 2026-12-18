<?php

declare(strict_types=1);

namespace App\Modules\Business\Models;

use App\Shared\Tenancy\BelongsToBusiness;
use Database\Factories\BusinessSettingsFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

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
 * @property string $sales_return_policy
 * @property string $shortage_policy
 * @property bool $cash_session_blind_close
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
 * @property int|null $collection_block_overdue_days The F9.6 days
 *                                                   dimension of the credit block: when set, a credit
 *                                                   sale is refused (or needs a manager override) when
 *                                                   the customer's oldest overdue invoice is older
 *                                                   than this many days. Null disables the rule.
 * @property string|null $employee_custody_limit The F9.7
 *                                               per-employee custody issue limit. Null = no limit.
 * @property string|null $employee_advance_limit The F9.7
 *                                               per-employee advance issue limit. Null = no limit.
 * @property string $default_customer_credit_limit The default
 *                                                 credit limit (EGP) for a new customer created
 *                                                 without an explicit limit (default 50000).
 * @property int $old_custody_alert_days The F9.7 age in days
 *                                       after which an open custody counts as old (default 30).
 * @property int $default_payment_terms_days The F9.6 patch default
 *                                           credit terms (days) for a new customer created
 *                                           without explicit terms (default 7).
 * @property int $fraud_high_discount_percent The F10.6 discount
 *                                            percent at or above which a posted invoice line
 *                                            counts as a high discount in the anti-fraud
 *                                            reports (default 20).
 * @property string $fraud_cash_variance_amount The F10.6 absolute
 *                                              cash-session variance at or above which a
 *                                              locked session is listed in the anti-fraud
 *                                              reports (default 50.0000).
 * @property string $fraud_after_hours_start The F10.6 start of the
 *                                           business day ('HH:MM', default '08:00'); money
 *                                           documents created before it are after-hours.
 * @property string $fraud_after_hours_end The F10.6 end of the
 *                                         business day ('HH:MM', default '22:00'); money
 *                                         documents created at or after it are after-hours.
 * @property string|null $print_footer_text The F12.2 footer text
 *                                          printed at the bottom of invoices and receipts.
 * @property string|null $print_logo_path The F12.2 logo file path
 *                                        (public disk) shown in the A4 invoice header.
 * @property int $data_retention_years The F12.10 retention period
 *                                     (years) for accounting records
 *                                     and the personal data inside
 *                                     them (default 5).
 * @property bool $backups_enabled The F12.11 hourly-backup switch
 *                                 (default true).
 * @property Carbon|null $backups_paused_at The
 *                                          moment
 *                                          backups
 *                                          were
 *                                          paused.
 * @property int $backup_retention_hourly The F12.11 hourly retention
 *                                        (default 24).
 * @property int $backup_retention_daily The F12.11 daily retention
 *                                       (default 30).
 * @property int $backup_retention_monthly The F12.11 monthly retention
 *                                         (default 12).
 * @property string|null $drive_approval_ref The F12.12 Drive
 *                                           release-gate approval
 *                                           reference (Google's
 *                                           written approval).
 * @property Carbon|null $drive_approval_recorded_at When the
 *                                                   approval
 *                                                   reference was
 *                                                   recorded.
 * @property string|null $support_contact_name The F12.14 support
 *                                             contact name shown on
 *                                             the support center.
 * @property string|null $support_contact_phone The F12.14 support
 *                                              contact phone.
 * @property string|null $accountant_reviewer The F12.14 accountant
 *                                            reviewer named for the
 *                                            Phase 4/11/12 sign-offs.
 * @property string $late_fee_percent The F15.1 installment late-fee percent (0 by default).
 * @property int $late_fee_grace_days The F15.1 installment late-fee grace days (0 by default).
 * @property array<string, array{attested_at: string, user_id: int}>|null $pilot_attestations The F12.14 pilot
 *                                                                                            checklist attestations
 *                                                                                            by item id.
 */
#[Fillable(['business_id', 'currency', 'timezone', 'fiscal_year_start', 'negative_stock_allowed', 'return_policy', 'sales_return_policy', 'below_cost_policy', 'discount_limits', 'credit_policy', 'overdue_block_threshold', 'default_customer_credit_limit', 'collection_block_overdue_days', 'late_fee_percent', 'late_fee_grace_days', 'employee_custody_limit', 'employee_advance_limit', 'old_custody_alert_days', 'default_payment_terms_days', 'fraud_high_discount_percent', 'fraud_cash_variance_amount', 'fraud_after_hours_start', 'fraud_after_hours_end', 'deposit_policy', 'deposit_fee_percent', 'shortage_policy', 'cash_session_blind_close', 'rounding_mode', 'approval_threshold_amount', 'price_change_threshold_percent', 'first_warehouse_name', 'first_cashbox_name', 'vat_enabled', 'default_tax_class', 'tax_inclusive', 'scale_barcode_config', 'duplicate_reference_block', 'print_footer_text', 'print_logo_path', 'data_retention_years', 'backups_enabled', 'backups_paused_at', 'backup_retention_hourly', 'backup_retention_daily', 'backup_retention_monthly', 'drive_approval_ref', 'drive_approval_recorded_at', 'support_contact_name', 'support_contact_phone', 'address', 'commercial_register', 'accountant_reviewer', 'pilot_attestations'])]
final class BusinessSettings extends Model
{
    use BelongsToBusiness;

    /** @use HasFactory<BusinessSettingsFactory> */
    use HasFactory;

    public const RETURN_LINKED_ONLY = 'linked_only';

    public const RETURN_ALLOW_UNLINKED = 'allow_unlinked';

    public const RETURN_POLICIES = [self::RETURN_LINKED_ONLY, self::RETURN_ALLOW_UNLINKED];

    public const BELOW_COST_ALLOW = 'allow';

    public const BELOW_COST_WARN = 'warn';

    public const BELOW_COST_BLOCK = 'block';

    public const BELOW_COST_APPROVAL = 'approval';

    public const BELOW_COST_POLICIES = [
        self::BELOW_COST_ALLOW,
        self::BELOW_COST_WARN,
        self::BELOW_COST_BLOCK,
        self::BELOW_COST_APPROVAL,
    ];

    /** The default discount limits per role template (F8.5). */
    public const DEFAULT_DISCOUNT_LIMITS = ['cashier' => '5', 'manager' => '20'];

    public const CREDIT_ALLOW = 'allow';

    public const CREDIT_WARN = 'warn';

    public const CREDIT_BLOCK = 'block';

    public const CREDIT_APPROVAL = 'approval';

    public const CREDIT_POLICIES = [
        self::CREDIT_ALLOW,
        self::CREDIT_WARN,
        self::CREDIT_BLOCK,
        self::CREDIT_APPROVAL,
    ];

    public const DEPOSIT_REFUND = 'refund';

    public const DEPOSIT_FORFEIT = 'forfeit';

    public const DEPOSIT_FEE = 'fee';

    public const DEPOSIT_POLICIES = [
        self::DEPOSIT_REFUND,
        self::DEPOSIT_FORFEIT,
        self::DEPOSIT_FEE,
    ];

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
            'cash_session_blind_close' => 'boolean',
            'approval_threshold_amount' => 'decimal:4',
            'price_change_threshold_percent' => 'decimal:2',
            'vat_enabled' => 'boolean',
            'tax_inclusive' => 'boolean',
            'scale_barcode_config' => 'array',
            'duplicate_reference_block' => 'boolean',
            'discount_limits' => 'array',
            'overdue_block_threshold' => 'decimal:4',
            'default_customer_credit_limit' => 'decimal:4',
            'collection_block_overdue_days' => 'integer',
            'late_fee_percent' => 'decimal:2',
            'late_fee_grace_days' => 'integer',
            'employee_custody_limit' => 'decimal:4',
            'employee_advance_limit' => 'decimal:4',
            'old_custody_alert_days' => 'integer',
            'default_payment_terms_days' => 'integer',
            'fraud_high_discount_percent' => 'integer',
            'fraud_cash_variance_amount' => 'decimal:4',
            'fraud_after_hours_start' => 'string',
            'fraud_after_hours_end' => 'string',
            'print_footer_text' => 'string',
            'print_logo_path' => 'string',
            'data_retention_years' => 'integer',
            'backups_enabled' => 'boolean',
            'backups_paused_at' => 'datetime',
            'backup_retention_hourly' => 'integer',
            'backup_retention_daily' => 'integer',
            'backup_retention_monthly' => 'integer',
            'drive_approval_recorded_at' => 'datetime',
            'pilot_attestations' => 'array',
            'deposit_fee_percent' => 'decimal:2',
        ];
    }

    /** @return BelongsTo<Business, $this> */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }
}
