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
        // Une même alerte une fois par 10 minutes : celle de QuestionDraw se répète à chaque tirage. La clé ne prend
        // que le début du message : une base en panne donne une exception par requête, chacune avec sa propre requête SQL.
        // ponytail: verrou de cache par début de message, compteur des alertes tues si l'équipe veut le volume.
        if (! Cache::add('team-alert:'.sha1(mb_substr($record->message, 0, 100)), true, now()->addMinutes(10))) {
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
