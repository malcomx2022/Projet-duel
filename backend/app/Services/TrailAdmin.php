<?php

namespace App\Services;

use App\Models\Trail;
use App\Models\TrailPurchase;
use App\Models\TrailStep;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Gestion des parcours depuis l'administration : fiche, étapes, publication. Qui a le droit de faire quoi est
 * dans TrailPolicy. Chaque écriture passe par les modèles, donc par le journal ; les secrets y sont masqués.
 */
class TrailAdmin
{
    /**
     * Crée (en brouillon) ou modifie un parcours et ses textes.
     *
     * @throws DomainException La modification rendrait un parcours publié invendable ou injouable
     */
    public function save(?Trail $trail, array $data): Trail
    {
        return DB::transaction(function () use ($trail, $data) {
            $attributes = [
                'type' => $data['type'],
                'theme' => $data['theme'] ?? null,
                'icon' => $data['icon'] ?? 'chemin',
                'price_xof' => (int) $data['price_xof'],
                'price_eur' => filled($data['price_eur'] ?? null) ? (int) $data['price_eur'] : null,
                'creator_id' => $data['creator_id'] ?? null,
                'creator_share_percent' => (int) ($data['creator_share_percent'] ?? 0),
            ];

            if ($trail) {
                $trail->update($attributes);
            } else {
                $trail = Trail::create($attributes + ['country' => config('duel.country')]);
            }

            $this->saveTexts($trail, $data, 'name', ['name', 'summary']);

            // Modifier un parcours publié ne doit pas le rendre invendable ou injouable : tout est alors défait.
            if ($trail->status === Trail::PUBLISHED) {
                $this->assertPlayable($trail);
            }

            return $trail;
        });
    }

    /**
     * Brouillon → Publié. Ne se publie que ce qui peut se vendre et se jouer jusqu'au bout.
     *
     * @throws DomainException Type non vendu, prix nul, aucune étape, ou étape incomplète
     */
    public function publish(Trail $trail): void
    {
        DB::transaction(function () use ($trail) {
            $this->lock($trail, Trail::DRAFT);

            $this->assertPlayable($trail);

            $trail->update(['status' => Trail::PUBLISHED]);
        });
    }

    /**
     * Ce qui doit rester vrai d'un parcours publié : il se vend, et se joue jusqu'au bout.
     *
     * @throws DomainException Type non vendu, prix nul, aucune étape, ou étape incomplète
     */
    private function assertPlayable(Trail $trail): void
    {
        if (! in_array($trail->type, Trail::SELLABLE_TYPES, true)) {
            throw new DomainException(__('admin.trails.not_sellable'));
        }
        if ($trail->price_xof <= 0) {
            throw new DomainException(__('admin.trails.no_price'));
        }

        $steps = $trail->steps()->with('fr')->get();
        if ($steps->isEmpty()) {
            throw new DomainException(__('admin.trails.no_steps'));
        }
        foreach ($steps as $step) {
            // Sans son secret, une étape ne se valide jamais : le joueur resterait bloqué après avoir payé.
            if (blank($step->fr?->title) || blank($trail->onSite() ? $step->qr_code : $step->answer)) {
                throw new DomainException(__('admin.trails.step_incomplete', ['position' => $step->position]));
            }
        }
    }

    /** Publié → Brouillon : le parcours sort du catalogue. Ceux qui le possèdent le gardent. */
    public function unpublish(Trail $trail): void
    {
        DB::transaction(function () use ($trail) {
            $this->lock($trail, Trail::PUBLISHED);
            $trail->update(['status' => Trail::DRAFT]);
        });
    }

    /**
     * Enregistre les étapes dans l'ordre reçu. Une étape nouvelle reçoit un code QR ; « regenerate » le remplace.
     *
     * @param  list<array<string, mixed>>  $steps  Chaque étape : id (nul si nouvelle), fr, en, answer, card_id, regenerate
     *
     * @throws DomainException Des joueurs possèdent le parcours, et une étape existante est retirée ou déplacée
     */
    public function saveSteps(Trail $trail, array $steps): void
    {
        DB::transaction(function () use ($trail, $steps) {
            $steps = array_values($steps);
            $current = $trail->steps()->lockForUpdate()->get()->keyBy('id');
            $before = $current->keys()->all();
            $ids = array_map(fn (array $step) => isset($step['id']) && $current->has($step['id']) ? (int) $step['id'] : null, $steps);

            // Les achats comptent les étapes faites par leur position : une fois le parcours possédé,
            // on corrige ou on ajoute à la fin, on ne retire ni ne déplace.
            $owned = $trail->purchases()->whereIn('status', TrailPurchase::OWNED)->exists();
            if ($owned && array_slice($ids, 0, count($before)) !== $before) {
                throw new DomainException(__('admin.trails.steps_frozen'));
            }

            $current->except(array_filter($ids))->each->delete();
            // Les positions sont uniques par parcours : on les écarte avant de les reposer.
            TrailStep::where('trail_id', $trail->id)->update(['position' => DB::raw('position + 1000')]);

            foreach ($steps as $index => $data) {
                $position = $index + 1;
                $secrets = ['answer' => $data['answer'] ?? null, 'card_id' => $data['card_id'] ?? null];

                if ($ids[$index] === null) {
                    $step = TrailStep::create(['trail_id' => $trail->id, 'position' => $position, 'qr_code' => self::newCode()] + $secrets);
                } else {
                    $step = $current[$ids[$index]];
                    TrailStep::whereKey($step->id)->update(['position' => $position]);
                    $step->update($secrets + (($data['regenerate'] ?? false) ? ['qr_code' => self::newCode()] : []));
                }

                $this->saveTexts($step, $data, 'title', ['title', 'story', 'riddle']);
            }

            // Les positions sont posées sans passer par le modèle : l'ordre se trace d'un bloc.
            $after = array_values(array_filter($ids));
            if ($after !== $before) {
                Audit::record('trail.steps_reordered', $trail, ['steps' => $before], ['steps' => $after]);
            }

            if ($trail->status === Trail::PUBLISHED) {
                $this->assertPlayable($trail);
            }
        });
    }

    /**
     * L'adresse que porte le QR imprimé d'une étape : elle ouvre la PWA sur le parcours, le code déjà saisi
     * (frontend/src/router.ts, « /parcours/:id », et « ?code= » lu par l'écran des étapes). Nulle sans code.
     * Elle contient le secret de l'étape : elle ne va ni dans une réponse d'API ni au journal.
     */
    public function stepUrl(TrailStep $step): ?string
    {
        return blank($step->qr_code) ? null
            : rtrim(config('duel.frontend_url'), '/')."/#/parcours/{$step->trail_id}?code=".rawurlencode($step->qr_code);
    }

    /** Code d'un code QR : imprévisible, tiré par le serveur. */
    private static function newCode(): string
    {
        return Str::upper(Str::random(12));
    }

    /** Textes français et anglais. Seul l'anglais peut être vide : vidé, sa traduction disparaît. */
    private function saveTexts(Trail|TrailStep $model, array $data, string $required, array $fields): void
    {
        foreach (['fr', 'en'] as $locale) {
            $text = $data[$locale] ?? [];

            if (blank($text[$required] ?? null)) {
                $model->translations()->where('locale', $locale)->get()->each->delete();

                continue;
            }

            $model->translations()->updateOrCreate(
                ['locale' => $locale],
                collect($fields)->mapWithKeys(fn (string $field) => [$field => $text[$field] ?? null])->all(),
            );
        }
    }

    /** Relit le statut sous verrou : le bouton a pu être affiché avant qu'un autre membre n'agisse. */
    private function lock(Trail $trail, string $expected): void
    {
        if (Trail::whereKey($trail->id)->lockForUpdate()->value('status') !== $expected) {
            throw new DomainException(__('admin.trails.stale'));
        }
    }
}
