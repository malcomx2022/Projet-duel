<?php

namespace App\Services;

use App\Exceptions\CouponRefused;
use App\Models\Coupon;
use App\Models\CouponRedemption;
use App\Models\Merchant;
use App\Models\MerchantScan;
use App\Models\Player;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Coupons des commerçants (lot 8) : fiche de l'administration, coupons montrés au scan, utilisation par un joueur. */
class Coupons
{
    /** Le joueur doit avoir scanné le QR du commerce dans ce délai : il est sur place. */
    public const SCAN_MINUTES = 15;

    /** Code de contrôle : ni 0 ni O, ni 1 ni I, pour se lire à voix haute devant un comptoir. */
    private const CONTROL_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    /**
     * Suspend ou réactive un coupon après avoir relu son statut sous verrou : le bouton a pu être affiché
     * avant qu'un autre membre n'agisse.
     *
     * @throws \DomainException Le coupon a changé de statut entre-temps
     */
    public function move(Coupon $coupon, string $from, string $to): void
    {
        DB::transaction(function () use ($coupon, $from, $to) {
            if (Coupon::whereKey($coupon->id)->lockForUpdate()->value('status') !== $from) {
                throw new \DomainException(__('admin.coupons.stale'));
            }

            $coupon->update(['status' => $to]); // tracé par le trait Auditable
        });
    }

    /**
     * Crée ou modifie un coupon et le texte français de sa remise.
     *
     * @param  array{code?: string, merchant_id: int, max_uses: int, expires_on: string, discount: string}  $data
     */
    public function save(?Coupon $coupon, array $data): Coupon
    {
        return DB::transaction(function () use ($coupon, $data) {
            $coupon ??= new Coupon;
            $coupon->fill(Arr::only($data, ['code', 'merchant_id', 'max_uses', 'expires_on']))->save();
            $coupon->translations()->updateOrCreate(['locale' => 'fr'], ['discount' => $data['discount']]);

            return $coupon;
        });
    }

    /**
     * Les coupons en cours d'un commerce, tels que le joueur les voit après son scan.
     *
     * @return list<array{code: string, discount: ?string, expires_on: string, available: bool, used: bool}>
     */
    public function forScan(Merchant $merchant, Player $player, string $locale): array
    {
        // Un coupon déjà servi à son numéro sur un autre compte est « utilisé » aussi : sinon le jeu proposerait
        // « Utiliser », et la demande répondrait 409.
        $used = CouponRedemption::where('player_id', $player->id)
            ->when($player->phone !== null && $player->phone_verified_at !== null,
                fn ($query) => $query->orWhere('phone_hash', $this->phoneHash($player->phone)))
            ->pluck('coupon_id')->all();

        return Coupon::with('translations')
            ->where('merchant_id', $merchant->id)->where('status', 'active')
            ->where('expires_on', '>=', now(config('duel.timezone'))->toDateString())
            ->orderBy('expires_on')->orderBy('id')
            ->get()
            ->map(fn (Coupon $coupon): array => [
                'code' => $coupon->code,
                'discount' => $coupon->discountIn($locale),
                'expires_on' => $coupon->expires_on->toDateString(),
                'available' => $coupon->uses_count < $coupon->max_uses,
                'used' => in_array($coupon->id, $used, true),
            ])->all();
    }

    /**
     * Le joueur utilise un coupon devant le commerçant. Rejouer la même demande rend la même utilisation :
     * le réseau peut couper au comptoir.
     *
     * @return array{0: CouponRedemption, 1: bool} l'utilisation, et si elle vient d'être créée
     *
     * @throws ModelNotFoundException Coupon inconnu
     * @throws CouponRefused Téléphone non vérifié, pas de scan récent, coupon suspendu, expiré, épuisé, numéro déjà servi
     */
    public function redeem(Player $player, string $code): array
    {
        $coupon = Coupon::where('code', Str::upper($code))->first() ?? throw (new ModelNotFoundException)->setModel(Coupon::class);
        $mine = fn (): ?CouponRedemption => CouponRedemption::where('coupon_id', $coupon->id)->where('player_id', $player->id)->first();

        if ($done = $mine()) {
            return [$done, false];
        }

        // Un compte invité ne coûte rien : sans numéro vérifié, « un par joueur » ne retiendrait personne.
        if ($player->phone === null || $player->phone_verified_at === null) {
            throw new CouponRefused(403, 'phone_unverified');
        }

        $onSite = MerchantScan::where('merchant_id', $coupon->merchant_id)->where('player_id', $player->id)
            ->where('created_at', '>=', now()->subMinutes(self::SCAN_MINUTES))->exists();
        if (! $onSite) {
            throw new CouponRefused(403, 'scan_required');
        }

        return DB::transaction(function () use ($coupon, $player, $mine) {
            // Verrou sur le coupon : le dernier ne part pas deux fois, et un double appui ne compte qu'une fois.
            $coupon = Coupon::lockForUpdate()->findOrFail($coupon->id);

            if ($done = $mine()) {
                return [$done, false];
            }

            $phone = $this->phoneHash($player->phone);
            $reason = match (true) {
                $coupon->status !== 'active' => 'suspended',
                $coupon->isExpired() => 'expired',
                // Le même numéro sur un autre compte : un usage par numéro, quel que soit le compte.
                $coupon->redemptions()->where('phone_hash', $phone)->exists() => 'already_used',
                $coupon->uses_count >= $coupon->max_uses => 'exhausted',
                default => null,
            };
            if ($reason !== null) {
                throw new CouponRefused(409, $reason);
            }

            $redemption = $coupon->redemptions()->create([
                'player_id' => $player->id,
                'phone_hash' => $phone,
                'control_code' => implode('', array_map(fn (): string => self::CONTROL_ALPHABET[random_int(0, 31)], range(1, 4))),
            ]);
            // Sans événement de modèle : le compteur n'est pas un geste de l'équipe, il ne va pas au journal.
            Coupon::whereKey($coupon->id)->increment('uses_count');

            return [$redemption, true];
        });
    }

    /** Empreinte du numéro, liée à la clé de l'application : un SHA-256 nu se retrouve en essayant tous les numéros. */
    private function phoneHash(string $phone): string
    {
        return hash_hmac('sha256', $phone, (string) config('app.key'));
    }
}
