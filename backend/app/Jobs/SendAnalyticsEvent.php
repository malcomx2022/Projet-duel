<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;

/**
 * Envoie un événement de mesure à PostHog (API « capture », un événement par requête).
 * En file d'attente : une panne de PostHog fait échouer la tâche, jamais la requête d'un joueur.
 */
class SendAnalyticsEvent implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> Secondes d'attente avant chaque nouvel essai */
    public array $backoff = [30, 300];

    /** @param array<string, mixed> $properties */
    public function __construct(
        public string $event,
        public string $distinctId,
        public array $properties,
        public string $timestamp,
    ) {}

    public function handle(): void
    {
        $key = config('services.posthog.key');

        if (blank($key)) {
            return; // clé retirée depuis la mise en file : rien à envoyer
        }

        Http::timeout(5)
            ->post(rtrim(config('services.posthog.host'), '/').'/i/v0/e/', [
                'api_key' => $key,
                'event' => $this->event,
                'distinct_id' => $this->distinctId,
                'timestamp' => $this->timestamp,
                'properties' => $this->properties + [
                    // Aucun profil de personne chez PostHog : l'événement reste anonyme.
                    '$process_person_profile' => false,
                    // L'adresse vue par PostHog est celle du serveur ; on demande en plus de ne pas la localiser.
                    '$geoip_disable' => true,
                ],
            ])
            ->throw();
    }
}
