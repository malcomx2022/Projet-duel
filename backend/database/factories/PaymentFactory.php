<?php

namespace Database\Factories;

use App\Models\Payment;
use App\Models\Player;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Payment> */
class PaymentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'player_id' => Player::factory(),
            'product' => 'test_item',
            'amount' => 100,
            'currency' => 'XOF',
            'country' => 'BJ',
            'provider' => 'fake',
            'idempotency_key' => (string) Str::uuid(),
        ];
    }
}
