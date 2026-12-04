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
 * Canal « team » (config/logging.php) : chaque Log::alert (et au-dessus) part aussi sur Telegram et Discord.
 * Une cible sans identifiants est ignorée. Une panne de Telegram ou de Discord ne casse jamais la requête.
 */
class TeamAlertHandler extends AbstractProcessingHandler
{
    public function __construct(
        private readonly string $telegramToken = '',
        private readonly string $telegramChatId = '',
        private readonly string $discordWebhookUrl = '',
        private readonly string $label = '',
        int|string|Level $level = Level::Alert,
    ) {
        parent::__construct($level);
    }

    protected function write(LogRecord $record): void
    {
        // Une même alerte une fois par 10 minutes : celle de QuestionDraw se répète à chaque tirage.
        // ponytail: verrou de cache par message, compteur des alertes tues si l'équipe veut le volume.
        if (! Cache::add('team-alert:'.sha1($record->message), true, now()->addMinutes(10))) {
            return;
        }

        $context = $record->context === [] ? '' : "\n".json_encode($record->context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        // Discord coupe à 2 000 caractères, Telegram à 4 096.
        $text = Str::limit("[{$this->label}] {$record->level->getName()} : {$record->message}{$context}", 1900);

        if ($this->telegramToken !== '' && $this->telegramChatId !== '') {
            $this->post("https://api.telegram.org/bot{$this->telegramToken}/sendMessage", ['chat_id' => $this->telegramChatId, 'text' => $text]);
        }
        if ($this->discordWebhookUrl !== '') {
            $this->post($this->discordWebhookUrl, ['content' => $text]);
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
