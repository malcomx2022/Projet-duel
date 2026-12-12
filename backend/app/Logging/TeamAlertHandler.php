<?php

namespace App\Logging;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Monolog\Handler\AbstractProcessingHandler;
use Monolog\Level;
use Monolog\LogRecord;
use Throwable;

/**
 * Canal « team » (config/logging.php) : chaque Log::error (et au-dessus), donc chaque exception non rattrapée,
 * part aussi sur Telegram et Discord. Une cible sans identifiants est ignorée. Une panne de Telegram ou de Discord
 * ne casse jamais la requête.
 */
class TeamAlertHandler extends AbstractProcessingHandler
{
    public function __construct(
        private readonly string $telegramToken = '',
        private readonly string $telegramChatId = '',
        private readonly string $discordWebhookUrl = '',
        private readonly string $label = '',
        int|string|Level $level = Level::Error,
    ) {
        parent::__construct($level);
    }

    protected function write(LogRecord $record): void
    {
        $message = self::withoutData($record->message);

        // Une même alerte une fois par 10 minutes : celle de QuestionDraw se répète à chaque tirage. La clé ne prend
        // que le début du message, sans ses chiffres : une base en panne donne une exception par requête, un service
        // trop lent dit ses millisecondes (« timed out after 5001 milliseconds »).
        // ponytail: verrou de cache par début de message, compteur des alertes tues si l'équipe veut le volume.
        if (! $this->firstInWindow('team-alert:'.sha1(preg_replace('/\d+/', '#', mb_substr($message, 0, 100))))) {
            return;
        }

        // L'identifiant du joueur reste dans le journal du serveur ; une exception (qui s'encode en {}) devient sa
        // classe et sa ligne.
        $context = array_map(
            fn ($value) => $value instanceof Throwable ? $value::class.' · '.basename($value->getFile()).':'.$value->getLine() : $value,
            array_diff_key($record->context, ['userId' => true]),
        );
        $context = $context === [] ? '' : "\n".json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        // Discord coupe à 2 000 caractères, Telegram à 4 096.
        $text = Str::limit("[{$this->label}] {$record->level->getName()} : {$message}{$context}", 1900);

        if ($this->telegramToken !== '' && $this->telegramChatId !== '') {
            $this->post("https://api.telegram.org/bot{$this->telegramToken}/sendMessage", ['chat_id' => $this->telegramChatId, 'text' => $text]);
        }
        if ($this->discordWebhookUrl !== '') {
            $this->post($this->discordWebhookUrl, ['content' => $text]);
        }
    }

    /**
     * Une erreur SQL porte la requête avec ses valeurs, et PostgreSQL redit la valeur fautive (DETAIL) : numéros de
     * téléphone, identifiants. Rien de cela ne part chez Telegram ni Discord ; le message complet reste dans le journal du serveur.
     */
    private static function withoutData(string $message): string
    {
        return preg_replace(['/\s*DETAIL:.*?(?=\s*\(Connection:|$)/s', '/, SQL: .*\)$/s'], ['', ', SQL masquée)'], $message);
    }

    /**
     * Redis en panne ne doit ni faire taire l'alerte ni faire échouer la journalisation (l'exception remonterait jusqu'à
     * la requête) : on retombe sur la mémoire du processus.
     */
    private function firstInWindow(string $key): bool
    {
        static $sentAt = [];

        try {
            return Cache::add($key, true, now()->addMinutes(10));
        } catch (Throwable) {
            if (($sentAt[$key] ?? 0) > time() - 600) {
                return false;
            }
            $sentAt[$key] = time();

            return true;
        }
    }

    private function post(string $url, array $body): void
    {
        try {
            Http::timeout(5)->connectTimeout(3)->post($url, $body);
        } catch (Throwable) {
            // Rien à journaliser ici : ce serait une boucle. L'alerte reste dans les autres canaux de la pile.
        }
    }
}
