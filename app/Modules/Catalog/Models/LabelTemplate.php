<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Models;

use App\Modules\Business\Models\Business;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A barcode-label template (F3.8): label size in
 * millimetres, how many labels per sheet row, and which
 * fields the label shows.
 *
 * @property int $id
 * @property int $business_id
 * @property string $name
 * @property string $width_mm
 * @property string $height_mm
 * @property int $columns
 * @property bool $show_name
 * @property bool $show_price
 * @property bool $show_sku
 * @property bool $is_default
 */
final class LabelTemplate extends Model
{
    /** @var list<string> */
    protected $fillable = [
        'business_id',
        'name',
        'width_mm',
        'height_mm',
        'columns',
        'show_name',
        'show_price',
        'show_sku',
        'is_default',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'width_mm' => 'decimal:1',
        'height_mm' => 'decimal:1',
        'show_name' => 'boolean',
        'show_price' => 'boolean',
        'show_sku' => 'boolean',
        'is_default' => 'boolean',
    ];

    /** @return BelongsTo<Business, $this> */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }
}
