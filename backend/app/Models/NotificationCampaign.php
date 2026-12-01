<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

/**
 * Campagne de notifications : un message, une cible, un canal. Programmer et envoyer passent par
 * App\Services\Notifications. Le statut et les comptes ne se changent jamais ailleurs.
 */
class NotificationCampaign extends Model
{
    use Auditable;

    protected $fillable = ['title', 'message', 'locale', 'country', 'target', 'target_city', 'channel', 'scheduled_at', 'created_by'];

    protected function casts(): array
    {
        return [
            'scheduled_at' => 'datetime', 'sent_at' => 'datetime',
            'recipients_count' => 'integer', 'sent_count' => 'integer', 'skipped_count' => 'integer',
        ];
    }

    public function auditIdentity(): array
    {
        return ['title' => $this->title];
    }

    /** Les comptes bougent à chaque envoi : seuls les gestes de l'équipe vont au journal. */
    public function auditIgnored(): array
    {
        return ['created_at', 'updated_at', 'recipients_count', 'sent_count', 'skipped_count'];
    }
}
