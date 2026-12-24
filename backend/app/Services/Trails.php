<?php

namespace App\Services;

use App\Models\Duel;
use App\Models\Payment;
use App\Models\Player;
use App\Models\Trail;
use App\Models\TrailPurchase;
use App\Payments\GatewayUnavailable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/** Les parcours : catalogue, achat pour soi ou pour un proche, livraison et retrait d'après le paiement. */
class Trails
{
    public function __construct(private Payments $payments, private Cards $cards) {}

    /**
     * Parcours publiés de l'édition, chacun avec l'achat que ce joueur possède (relation « ownedPurchase »).
     *
     * @return Collection<int, Trail>
     */
    public function catalogue(Player $player): Collection
    {
        $owned = TrailPurchase::where('beneficiary_id', $player->id)->whereIn('status', TrailPurchase::OWNED)
            ->with('buyer:id,nickname')->get()->keyBy('trail_id');

        // Un parcours dépublié sort du catalogue, sauf pour ceux qui l'ont payé ou reçu.
        $trails = Trail::where(fn (Builder $query) => $query
            ->where(fn (Builder $published) => $published->where('status', Trail::PUBLISHED)->where('country', config('duel.country')))
            ->orWhereIn('id', $owned->keys()))
            ->with('translations')->withCount('steps')->orderBy('id')->get();

        return $trails->each(fn (Trail $trail) => $trail->setRelation('ownedPurchase', $owned->get($trail->id)));
    }

    /** Le parcours, ses étapes et l'achat que ce joueur possède. */
    public function detail(Trail $trail, Player $player): Trail
    {
        return $trail->load(['translations', 'steps.translations'])->loadCount('steps')
            ->setRelation('ownedPurchase', $this->owned($trail, $player)->with('buyer:id,nickname')->first());
    }

    /**
     * Ouvre l'achat et son paiement, ou rend ceux que la même clé d'idempotence a déjà ouverts.
     *
     * @param  string|null  $beneficiary  Numéro ou pseudo du proche ; nul : pour soi
     * @return array{0: TrailPurchase, 1: bool} L'achat, et vrai s'il vient d'être créé
     *
     * @throws ValidationException Bénéficiaire introuvable, suspendu ou ambigu : une seule et même réponse
     * @throws ConflictHttpException Parcours déjà possédé, ou clé déjà employée pour un autre achat
     * @throws GatewayUnavailable Rien n'est alors enregistré
     */
    public function purchase(Player $buyer, Trail $trail, string $idempotencyKey, ?string $beneficiary): array
    {
        try {
            $to = $beneficiary === null ? $buyer : $this->beneficiary($buyer, $beneficiary);
        } catch (ValidationException $e) {
            // Rejeu de la clé : l'achat déjà ouvert fait foi, même si le proche a été suspendu depuis.
            $to = TrailPurchase::whereHas('payment', fn (Builder $payment) => $payment
                ->where('player_id', $buyer->id)->where('idempotency_key', $idempotencyKey))->first()?->beneficiary ?? throw $e;
        }

        $this->recheckUnpaid($buyer, $trail, $to, $idempotencyKey);

        // Une seule transaction : pas de paiement sans achat. Le verrou de Payments::start() tient jusqu'à la fin.
        return DB::transaction(function () use ($buyer, $trail, $idempotencyKey, $to) {
            // Deux onglets, deux clés : le second attend, puis reçoit l'achat ouvert par le premier au lieu d'en payer un autre.
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ["trail:{$trail->id}:{$buyer->id}:{$to->id}"]);

            $replayed = Payment::where('player_id', $buyer->id)->where('idempotency_key', $idempotencyKey)->exists();
            if (! $replayed) {
                // Le même achat attend encore son paiement (MoMo lent) : il est rendu, avec son adresse de paiement,
                // plutôt qu'un second que le joueur réglerait aussi. Relu d'abord chez l'agrégateur : abandonné, il
                // ne bloque pas un nouvel essai ; réglé, il est livré et la vérification suivante répond 409.
                $open = TrailPurchase::where('trail_id', $trail->id)->where('buyer_id', $buyer->id)->where('beneficiary_id', $to->id)
                    ->where('status', TrailPurchase::PENDING)->whereHas('payment', fn (Builder $payment) => $payment->where('status', Payment::PENDING))
                    ->latest('id')->first();
                if ($open && $this->payments->refresh($open->payment)->status === Payment::PENDING) {
                    return [$open->setRelation('payment', $open->payment->refresh()), false];
                }

                if ($this->owned($trail, $to)->exists()) {
                    throw new ConflictHttpException;
                }
            }

            [$payment, $created] = $this->payments->start($buyer, "trail:{$trail->id}", $idempotencyKey);

            $purchase = TrailPurchase::firstOrCreate(
                ['payment_id' => $payment->id],
                ['trail_id' => $trail->id, 'buyer_id' => $buyer->id, 'beneficiary_id' => $to->id],
            );
            if ($purchase->beneficiary_id !== $to->id) {
                throw new ConflictHttpException; // même clé, autre bénéficiaire
            }

            return [$purchase->refresh()->setRelation('payment', $payment), $created];
        });
    }

    /**
     * Avant d'ouvrir un nouvel achat, relit chez l'agrégateur ceux que ce joueur a laissés sans paiement, abandonnés
     * compris : réglé entre-temps, le premier est livré, et le joueur n'en paie pas un second. Hors de la transaction
     * de l'achat : le refus qui suit (409, déjà possédé) la défait, et déferait aussi la livraison.
     */
    private function recheckUnpaid(Player $buyer, Trail $trail, Player $to, string $idempotencyKey): void
    {
        if (Payment::where('player_id', $buyer->id)->where('idempotency_key', $idempotencyKey)->exists()) {
            return; // rejeu : l'achat déjà ouvert est rendu tel quel
        }

        TrailPurchase::where('trail_id', $trail->id)->where('buyer_id', $buyer->id)->where('beneficiary_id', $to->id)
            ->where('status', TrailPurchase::PENDING)
            ->whereHas('payment', fn (Builder $payment) => $payment->whereIn('status', [Payment::PENDING, Payment::FAILED]))
            ->with('payment')->latest('id')->limit(3)->get()
            ->each(fn (TrailPurchase $purchase) => $this->payments->refresh($purchase->payment));
    }

    /**
     * L'offre de parcours à montrer sur l'écran de résultat de ce duel, ou nul. C'est le serveur qui décide :
     * après une victoire seulement, pour un parcours en vente dont le thème a été joué dans ce duel et que le
     * joueur ne possède pas, une fois par jour. Relire le même duel rend la même offre.
     *
     * @return array{trail_id: int, name: string, theme: string, mastery: int|null}|null
     */
    public function offerAfter(Duel $duel, Player $player): ?array
    {
        $features = app(Settings::class)->get('features', []);
        if ($duel->state !== 'finished' || $duel->winner_id !== $player->id || ! ($features['trails'] ?? false) || ! ($features['purchases'] ?? false)) {
            return null;
        }

        $day = now(config('duel.timezone'))->toDateString();
        // Une victoire contre quelqu'un, et du jour même : relire un ancien duel ne consomme pas l'offre du jour.
        if ($duel->mode === 'daily' || $duel->player_b_id === null || $duel->finished_at?->timezone(config('duel.timezone'))->toDateString() !== $day) {
            return null;
        }
        $shown = "trail_offer:{$player->id}:{$day}"; // le duel dont l'offre a été montrée ce jour
        if (Cache::get($shown) !== $duel->id && $player->trail_offer_shown_on?->toDateString() === $day) {
            return null;
        }

        $played = DB::table('duel_questions')->join('questions', 'questions.id', '=', 'duel_questions.question_id')
            ->where('duel_questions.duel_id', $duel->id)->distinct()->pluck('questions.theme');

        $trail = Trail::where('status', Trail::PUBLISHED)->whereIn('type', Trail::SELLABLE_TYPES)
            ->where('country', config('duel.country'))->whereIn('theme', $played)
            ->whereNotIn('id', TrailPurchase::where('beneficiary_id', $player->id)->whereIn('status', TrailPurchase::OWNED)->select('trail_id'))
            ->with('translations')->orderBy('id')->first();
        if ($trail === null) {
            return null;
        }

        // La date sur le joueur fait foi (une offre par jour, même si le cache se vide) ; le cache dit pour quel duel.
        $first = Player::whereKey($player->id)
            ->where(fn (Builder $query) => $query->whereNull('trail_offer_shown_on')->orWhere('trail_offer_shown_on', '<', $day))
            ->update(['trail_offer_shown_on' => $day]) === 1;
        if ($first) {
            Cache::put($shown, $duel->id, now()->addDay());
            app(Analytics::class)->track('trail_offer_seen', $player->id, ['trail_id' => $trail->id, 'type' => $trail->type]);
        } elseif (Cache::get($shown) !== $duel->id) {
            return null; // un autre duel du joueur vient de prendre l'offre du jour
        }

        return [
            'trail_id' => $trail->id,
            'name' => (string) $trail->text($player->locale)?->name,
            'theme' => $trail->theme,
            'mastery' => $this->mastery($player, $trail->theme),
        ];
    }

    /** Part de bonnes réponses du joueur sur ce thème, en pourcentage ; nul en dessous de cinq réponses. */
    private function mastery(Player $player, string $theme): ?int
    {
        $answers = DB::table('duel_answers')
            ->join('duel_questions', fn ($join) => $join
                ->on('duel_questions.duel_id', '=', 'duel_answers.duel_id')
                ->on('duel_questions.position', '=', 'duel_answers.position'))
            ->join('questions', 'questions.id', '=', 'duel_questions.question_id')
            ->where('duel_answers.player_id', $player->id)->whereNotNull('duel_answers.answered_at')
            ->where('questions.theme', $theme)
            ->selectRaw('count(*) as total, sum(case when duel_answers.is_correct then 1 else 0 end) as correct')
            ->first();

        return $answers->total >= 5 ? (int) round(100 * $answers->correct / $answers->total) : null;
    }

    /** Propriétés de mesure d'un achat : rien de personnel. */
    private function measured(TrailPurchase $purchase, Trail $trail): array
    {
        return ['trail_id' => $trail->id, 'type' => $trail->type, 'gift' => $purchase->isGift()];
    }

    /**
     * Valide l'étape n de cet achat : par le code QR sur place, par la réponse à l'énigme à distance.
     * L'ordre est imposé ; la dernière étape termine le parcours.
     *
     * @return array{step: int, steps_done: int, completed: bool, card: array<string, string>|null, final_duel: bool}
     *
     * @throws ConflictHttpException Achat non payé, retiré ou terminé ; étape hors d'ordre ou déjà validée
     * @throws ValidationException Mauvais code ou mauvaise réponse : rien n'avance
     */
    public function completeStep(TrailPurchase $purchase, int $n, ?string $code, ?string $answer): array
    {
        return DB::transaction(function () use ($purchase, $n, $code, $answer) {
            // Verrou sur la ligne : deux validations simultanées ne comptent qu'une fois.
            $purchase = TrailPurchase::lockForUpdate()->findOrFail($purchase->id);
            $trail = $purchase->trail;
            $step = $trail->steps()->where('position', $n)->first();

            if ($purchase->status !== TrailPurchase::ACTIVE || $n !== $purchase->steps_done + 1 || $step === null) {
                throw new ConflictHttpException;
            }

            // Le code QR se compare tel quel ; la réponse sans casse, sans accents, sans espaces superflus.
            [$field, $expected, $given] = $trail->onSite()
                ? ['code', trim((string) $step->qr_code), trim((string) $code)]
                : ['answer', self::plain((string) $step->answer), self::plain((string) $answer)];

            // Une étape sans secret saisi ne se valide jamais. Comparaison à temps constant.
            if ($expected === '' || ! hash_equals($expected, $given)) {
                throw ValidationException::withMessages([$field => __('errors.step_wrong')]);
            }

            $last = $n === $trail->steps()->count();
            $purchase->forceFill(['steps_done' => $n] + ($last ? ['status' => TrailPurchase::COMPLETED, 'completed_at' => now()] : []))->save();
            if ($last) {
                app(Analytics::class)->track('trail_completed', $purchase->beneficiary_id, $this->measured($purchase, $trail));
                app(Webhooks::class)->dispatch('trail.completed', ['trail_id' => $trail->id, 'type' => $trail->type]);
            }

            return [
                'step' => $n,
                'steps_done' => $n,
                'completed' => $last,
                // Carte désignée par l'étape, jamais tirée au sort ; nul si le joueur l'avait.
                'card' => $step->card_id ? $this->cards->grant($purchase->beneficiary, $step->card_id) : null,
                // ponytail: la PWA propose alors un duel ordinaire ; pas de mode « visiteurs du jour » (constat 7).
                'final_duel' => $last,
            ];
        });
    }

    private static function plain(string $text): string
    {
        return Str::lower(Str::squish(Str::ascii($text)));
    }

    /**
     * Le paiement vient de réussir : l'achat lié devient actif et la part du créateur est figée.
     * Appelé par Payments::sync(), dans sa transaction.
     *
     * @return bool Faux quand rien n'a pu être livré : le paiement est alors à rembourser
     */
    public function deliver(Payment $payment): bool
    {
        $purchase = $this->purchaseOf($payment);
        if ($purchase === null) {
            return ! str_starts_with($payment->product, 'trail:');
        }
        if ($purchase->status !== TrailPurchase::PENDING) {
            return in_array($purchase->status, TrailPurchase::OWNED, true);
        }

        $trail = $purchase->trail;

        try {
            // Transaction imbriquée : si l'index unique refuse, seule cette écriture est défaite.
            DB::transaction(fn () => $purchase->forceFill([
                'status' => TrailPurchase::ACTIVE,
                'activated_at' => now(),
                'creator_id' => $trail->creator_id,
                'creator_share_percent' => $trail->creator_share_percent,
                // Arrondi à l'entier inférieur ; rien sans créateur désigné.
                'creator_amount' => $trail->creator_id ? intdiv($payment->amount * $trail->creator_share_percent, 100) : 0,
            ])->save());
        } catch (UniqueConstraintViolationException) {
            // Deux paiements réglés pour le même parcours et le même joueur : le second ne livre rien.
            // Payments::sync() prévient l'équipe.
            return false;
        }

        app(Analytics::class)->track('trail_purchased', $purchase->buyer_id, $this->measured($purchase, $trail));
        app(Webhooks::class)->dispatch('trail.purchased', [
            'trail_id' => $trail->id, 'type' => $trail->type, 'gift' => $purchase->buyer_id !== $purchase->beneficiary_id,
        ]);

        return true;
    }

    /** Le paiement vient d'être remboursé : le parcours est retiré et la part du créateur annulée. */
    public function revoke(Payment $payment): void
    {
        $this->purchaseOf($payment)?->forceFill(['status' => TrailPurchase::REVOKED, 'creator_amount' => 0])->save();
    }

    private function purchaseOf(Payment $payment): ?TrailPurchase
    {
        return TrailPurchase::where('payment_id', $payment->id)->lockForUpdate()->first();
    }

    /** @return Builder<TrailPurchase> */
    private function owned(Trail $trail, Player $player): Builder
    {
        return TrailPurchase::where('trail_id', $trail->id)->where('beneficiary_id', $player->id)
            ->whereIn('status', TrailPurchase::OWNED);
    }

    /** Le proche, par son numéro vérifié, ou par son pseudo si un seul joueur actif le porte. */
    private function beneficiary(Player $buyer, string $raw): Player
    {
        $phone = PhoneNumber::normalize($raw, $buyer->country);

        $found = $phone === null ? null
            : Player::where('status', 'active')->where('phone', $phone)->whereNotNull('phone_verified_at')->first();

        if ($found === null) {
            $namesakes = Player::where('status', 'active')->where('nickname', trim($raw))->limit(2)->get();
            $found = $namesakes->count() === 1 ? $namesakes->first() : null;
        }

        // Introuvable, suspendu ou pseudo partagé : la même réponse, pour ne pas dire qui a un compte.
        return $found ?? throw ValidationException::withMessages(['beneficiary' => __('errors.beneficiary_invalid')]);
    }
}
