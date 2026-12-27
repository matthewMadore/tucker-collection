<?php

namespace Database\Factories;

use App\Models\Order;
use App\Models\Shipment;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Shipment>
 */
class ShipmentFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array{order_id: OrderFactory, carrier: string, status: string}
     */
    public function definition(): array
    {
        return [
            'order_id' => Order::factory(),
            'carrier' => 'ups',
            'status' => 'pending',
        ];
    }
}
