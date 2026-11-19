<?php

namespace App\Models\Concerns;

use App\Services\Audit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

/**
 * Trace au journal chaque création, modification et suppression du modèle.
 * Les attributs cachés (mot de passe, secret du second facteur) sont notés « *** », jamais leur valeur.
 *
 * @mixin Model
 */
trait Auditable
{
    public static function bootAuditable(): void
    {
        static::created(fn (Model $model) => Audit::record(
            $model->getMorphClass().'.created',
            $model,
            null,
            $model->auditValues($model->getAttributes()),
        ));

        static::updated(function (Model $model) {
            // L'événement arrive avant la remise à zéro des originaux : getDirty et getRawOriginal sont encore justes.
            $changed = Arr::except($model->getDirty(), $model->auditIgnored());

            if ($changed === []) {
                return;
            }

            Audit::record(
                $model->getMorphClass().'.updated',
                $model,
                $model->auditValues(Arr::only($model->getRawOriginal(), array_keys($changed))),
                $model->auditIdentity() + $model->auditValues($changed),
            );
        });

        static::deleted(fn (Model $model) => Audit::record(
            $model->getMorphClass().'.deleted',
            $model,
            $model->auditValues($model->getAttributes()),
        ));
    }

    /** Ce qui permet de reconnaître la ligne dans le journal (par exemple l'adresse ou la clé). */
    public function auditIdentity(): array
    {
        return [];
    }

    /** Colonnes qui ne disent rien de l'action : jamais écrites au journal. */
    public function auditIgnored(): array
    {
        return ['created_at', 'updated_at'];
    }

    public function auditValues(array $values): array
    {
        foreach ($values as $key => $value) {
            if (in_array($key, $this->getHidden(), true)) {
                $values[$key] = '***';
            } elseif (is_string($value) && $this->hasCast($key, ['json', 'array', 'object', 'collection'])) {
                $values[$key] = json_decode($value, true);
            }
        }

        return Arr::except($values, $this->auditIgnored());
    }
}
