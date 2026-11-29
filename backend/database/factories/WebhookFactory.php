<?php

namespace Database\Factories;

use App\Models\Webhook;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Webhook> Webhook fictif de l'équipe, activé, abonné à la fin des duels. */
class WebhookFactory extends Factory
{
    public function definition(): array
    {
        return [
            'url' => 'https://partenaire.example/duelbenin/evenements',
            'events' => ['duel.completed'],
            'secret' => 'whsec_secret_de_test',
        ];
    }
}
