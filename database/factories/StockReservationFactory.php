<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Modules\Inventory\Models\StockReservation;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<StockReservation> */
final class StockReservationFactory extends Factory
{
    protected $model = StockReservation::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'reservation_number' => 'RSV-0001',
            'source_type' => 'manual',
            'quantity' => '4.000',
            'released_quantity' => '0.000',
            'consumed_quantity' => '0.000',
            'status' => StockReservation::STATUS_ACTIVE,
        ];
    }
}
