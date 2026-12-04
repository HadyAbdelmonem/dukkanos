<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Modules\Sales\Models\QuotationRevision;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<QuotationRevision>
 */
final class QuotationRevisionFactory extends Factory
{
    protected $model = QuotationRevision::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'quotation_id' => 1,
            'version' => 1,
            'snapshot' => [],
            'created_by' => null,
        ];
    }
}
