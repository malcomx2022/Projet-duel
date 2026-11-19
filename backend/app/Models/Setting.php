<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

/** Un réglage du jeu. À lire et à écrire par le service Settings, qui tient le cache. */
class Setting extends Model
{
    use Auditable;

    protected $fillable = ['key', 'value', 'updated_by'];

    protected function casts(): array
    {
        return ['value' => 'json'];
    }

    // updated_by répète l'auteur déjà porté par la ligne du journal
    public function auditIgnored(): array
    {
        return ['created_at', 'updated_at', 'updated_by'];
    }

    public function auditIdentity(): array
    {
        return ['key' => $this->key];
    }
}
