<?php

declare(strict_types=1);

namespace App\Modules\Tax\Models;

use App\Modules\Business\Models\Business;
use App\Shared\Tenancy\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One business's ETA e-invoicing connection (F13.4). The
 * client credentials and the webhook secret are stored
 * ENCRYPTED (the `encrypted` cast, APP_KEY) — the plaintext
 * never sits in the database, is never rendered to the
 * browser, and is never written to a log. Disconnect deletes
 * this row; the submissions are left alone (they are the
 * business's tax record).
 *
 * @property int $id
 * @property int $business_id
 * @property string $environment
 * @property string $client_id
 * @property string $client_secret
 * @property string $seller_tin
 * @property string $branch_id
 * @property string|null $webhook_secret
 * @property string $status
 * @property Carbon|null $last_health_at
 * @property string|null $last_error
 */
final class EinvoiceConnection extends Model
{
    use BelongsToBusiness;

    public const ENVIRONMENT_SANDBOX = 'sandbox';

    public const ENVIRONMENT_PRODUCTION = 'production';

    public const ENVIRONMENTS = [
        self::ENVIRONMENT_SANDBOX,
        self::ENVIRONMENT_PRODUCTION,
    ];

    public const STATUS_CONNECTED = 'connected';

    public const STATUS_DISCONNECTED = 'disconnected';

    public const STATUS_ERROR = 'error';

    /** @var list<string> */
    protected $fillable = [
        'business_id',
        'environment',
        'client_id',
        'client_secret',
        'seller_tin',
        'branch_id',
        'webhook_secret',
        'status',
        'last_health_at',
        'last_error',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'client_id' => 'encrypted',
            'client_secret' => 'encrypted',
            'webhook_secret' => 'encrypted',
            'last_health_at' => 'datetime',
        ];
    }

    public function isConnected(): bool
    {
        return $this->status === self::STATUS_CONNECTED;
    }

    public function isProduction(): bool
    {
        return $this->environment === self::ENVIRONMENT_PRODUCTION;
    }

    /** @return BelongsTo<Business, $this> */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }
}
