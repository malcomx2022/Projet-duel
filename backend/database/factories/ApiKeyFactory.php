<?php

namespace Database\Factories;

use App\Models\ApiKey;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ApiKey> Clé fictive, sans portée. Une clé qui sert vraiment se crée par App\Services\ApiKeys. */
class ApiKeyFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => 'Clé de test',
            'client' => 'partner',
            'prefix' => 'db_live_'.fake()->unique()->regexify('[a-f0-9]{4}'),
            'key_hash' => hash('sha256', fake()->uuid()),
            'scopes' => [],
            'quota_per_minute' => 60,
        ];
    }
}
