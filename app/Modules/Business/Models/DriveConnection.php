<?php

declare(strict_types=1);

namespace App\Modules\Business\Models;

use App\Shared\Tenancy\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One business's Google Drive connection (F12.12). The tokens are
 * stored ENCRYPTED (the `encrypted` cast, APP_KEY) — the plaintext
 * never sits in the database, is never rendered to the browser, and
 * is never written to a log. Disconnect revokes the token at Google
 * and deletes this row; the Drive files are left alone (they are
 * the customer's files).
 *
 * @property int $id
 * @property int $business_id
 * @property string $access_token
 * @property string|null $refresh_token
 * @property Carbon|null $token_expires_at
 * @property string|null $drive_folder_id
 * @property string|null $drive_folder_name
 * @property string $status
 * @property Carbon|null $last_health_at
 * @property string|null $last_error
 */
final class DriveConnection extends Model
{
    use BelongsToBusiness;

    public const STATUS_CONNECTED = 'connected';

    public const STATUS_DISCONNECTED = 'disconnected';

    public const STATUS_ERROR = 'error';

    /** @var list<string> */
    protected $fillable = [
        'business_id',
        'access_token',
        'refresh_token',
        'token_expires_at',
        'drive_folder_id',
        'drive_folder_name',
        'status',
        'last_health_at',
        'last_error',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'access_token' => 'encrypted',
            'refresh_token' => 'encrypted',
            'token_expires_at' => 'datetime',
            'last_health_at' => 'datetime',
        ];
    }

    public function isConnected(): bool
    {
        return $this->status === self::STATUS_CONNECTED;
    }

    public function tokenExpired(): bool
    {
        return $this->token_expires_at === null
            || $this->token_expires_at->isPast();
    }
}
