<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Season extends Model
{
    protected function casts(): array
    {
        return ['starts_on' => 'date:Y-m-d', 'ends_on' => 'date:Y-m-d'];
    }

    /** La saison active, sinon la prochaine programmée. */
    public static function current(): ?self
    {
        return self::query()
            ->whereIn('status', ['active', 'scheduled'])
            ->orderByRaw("status = 'active' desc")
            ->orderBy('starts_on')
            ->first();
    }
}
