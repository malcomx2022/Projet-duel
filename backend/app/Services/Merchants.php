<?php

namespace App\Services;

use App\Models\Merchant;
use App\Models\MerchantScan;
use App\Models\Player;
use chillerlan\QRCode\QRCode;
use DomainException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Str;

/** Commerçants et QR (lot 8) : création, activation, jeton du QR, scan par un joueur. */
class Merchants
{
    /**
     * Un commerce naît « En attente », au prix de sa formule, avec un jeton de QR tiré au hasard.
     *
     * @param  array{name: string, city: string, tier: string, qr_code: string}  $data
     */
    public function create(array $data): Merchant
    {
        $merchant = new Merchant($data + ['price' => Merchant::TIERS[$data['tier']]]);
        $merchant->qr_token = Str::random(32);
        $merchant->save();

        return $merchant;
    }

    /**
     * En attente → Actif : l'équipe constate un règlement reçu hors du jeu. Rien n'est encaissé ici.
     *
     * @throws DomainException Le commerce n'est plus en attente
     */
    public function activate(Merchant $merchant): void
    {
        if ($merchant->status !== 'pending') {
            throw new DomainException(__('admin.merchants.not_pending'));
        }

        $merchant->forceFill(['status' => 'active', 'activated_at' => now()])->save();
    }

    /** Remplace le jeton du QR : l'affiche déjà imprimée cesse de marcher, il faut la réimprimer. */
    public function rotateToken(Merchant $merchant): void
    {
        $merchant->forceFill(['qr_token' => Str::random(32)])->save();
    }

    /** L'adresse que porte le QR : elle ouvre la PWA sur le commerce. */
    public function url(Merchant $merchant): string
    {
        return rtrim(config('duel.frontend_url'), '/')."/#/qr/{$merchant->qr_code}?t={$merchant->qr_token}";
    }

    /** L'image du QR, en SVG, prête pour un attribut src (data:image/svg+xml;base64,…). */
    public function qrImage(Merchant $merchant): string
    {
        return (new QRCode)->render($this->url($merchant));
    }

    /**
     * Un joueur scanne le QR d'un commerce : son passage est noté, une fois par jour. Le scan ne donne rien
     * (ni points, ni carte) : une récompense ferait circuler la photo du QR.
     *
     * @throws ModelNotFoundException Commerce inconnu, en attente, ou jeton faux : sans distinction
     */
    public function scan(Player $player, string $code, string $token): Merchant
    {
        $merchant = Merchant::where('qr_code', Str::upper($code))->where('status', 'active')->first();

        // Comparaison à temps constant : le temps de réponse ne dit rien du jeton.
        if ($merchant === null || ! hash_equals($merchant->qr_token, $token)) {
            throw (new ModelNotFoundException)->setModel(Merchant::class);
        }

        // L'index unique fait foi : un passage par jour (celui de Cotonou), même pour deux scans au même instant.
        // Un nouveau scan du jour rafraîchit l'heure : c'est elle qui dit, pour un coupon, que le joueur est sur place.
        MerchantScan::upsert([[
            'merchant_id' => $merchant->id,
            'player_id' => $player->id,
            'scanned_on' => now(config('duel.timezone'))->toDateString(),
            'created_at' => now(),
        ]], ['merchant_id', 'player_id', 'scanned_on'], ['created_at']);

        return $merchant;
    }
}
