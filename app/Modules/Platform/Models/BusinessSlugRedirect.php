<?php

declare(strict_types=1);

namespace App\Modules\Platform\Models;

use App\Modules\Business\Models\Business;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A retired shop slug (Phase 18, F18.7). When the platform owner
 * renames a shop's address, the old slug keeps redirecting to the
 * new one for 30 days, then 404s like any unknown slug. While a
 * redirect is live the old slug cannot be taken by another shop.
 *
 * @property int $id
 * @property string $old_slug
 * @property int $business_id
 * @property Carbon $expires_at
 */
#[Fillable(['old_slug', 'business_id', 'expires_at'])]
final class BusinessSlugRedirect extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['expires_at' => 'datetime'];
    }

    /** @return BelongsTo<Business, $this> */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function isLive(): bool
    {
        return $this->expires_at->isFuture();
    }
}
