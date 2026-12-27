<?php

namespace Database\Factories;

use App\Models\Order;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Order>
 */
class OrderFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array{buyer_email: string, status: string, subtotal_cents: int, shipping_cents: int, total_cents: int, currency: string, shipping_address: array<string, string>}
     */
    public function definition(): array
    {
        $subtotalCents = fake()->numberBetween(1000, 100000);
        $shippingCents = 1500;

        return [
            'buyer_email' => fake()->safeEmail(),
            'status' => 'pending',
            'subtotal_cents' => $subtotalCents,
            'shipping_cents' => $shippingCents,
            'total_cents' => $subtotalCents + $shippingCents,
            'currency' => 'USD',
            'shipping_address' => [
                'name' => fake()->name(),
                'line1' => fake()->streetAddress(),
                'city' => fake()->city(),
                'state' => collect(['CA', 'NY', 'TX', 'WA'])->random(),
                'postal_code' => fake()->postcode(),
                'country' => 'US',
            ],
        ];
    }
}
