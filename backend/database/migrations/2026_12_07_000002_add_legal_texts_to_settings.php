<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

// Règlement du jeu et information sur les données personnelles (point bloquant 5 de docs/lancement.md).
// Les textes vivent dans Réglages : le juriste peut les faire changer sans redéploiement, même après le gel du
// 24 décembre. Ceux-ci sont des brouillons écrits d'après le code : à faire valider, et à compléter là où des
// crochets [ ] signalent une information que seul le projet peut donner. Un texte déjà posé n'est pas écrasé.
return new class extends Migration
{
    public function up(): void
    {
        $now = now();
        // Fins de ligne « \n » même si le dépôt est extrait sous Windows : c'est ce que renvoie le navigateur.
        $text = fn (string $body) => json_encode(['en' => '', 'fr' => str_replace("\r\n", "\n", $body)]);
        DB::table('settings')->insertOrIgnore([
            ['key' => 'legal.rules', 'value' => $text(self::RULES), 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'legal.privacy', 'value' => $text(self::PRIVACY), 'created_at' => $now, 'updated_at' => $now],
        ]);
        Cache::forget('settings'); // clé de App\Services\Settings
    }

    public function down(): void
    {
        DB::table('settings')->whereIn('key', ['legal.rules', 'legal.privacy'])->delete();
        Cache::forget('settings');
    }

    private const RULES = <<<'TXT'
## Le jeu
Duel Bénin est un jeu de questions sur la culture et le tourisme du Bénin, édité par [exploitant à préciser]. Il est gratuit : aucun achat, aucune mise et aucun droit d'entrée ne sont demandés pour jouer, se classer ou gagner un lot.

## Les duels
Chaque duel oppose deux joueurs sur les mêmes questions. Le nombre de questions et le temps de réponse sont affichés dans le jeu. Une bonne réponse rapporte des points, avec un bonus de rapidité ; en cas d'égalité, une question décisive départage les joueurs. Le temps et le score sont calculés par le serveur du jeu, qui fait foi.

## Classements et saisons
Le jeu se joue par saisons. Chaque duel compte pour le classement des joueurs et pour celui de leur ville. Le classement d'une saison est arrêté à sa clôture.

## Lots
Les lots sont offerts par les partenaires du jeu ; ils ne s'achètent pas et ne s'échangent pas contre de l'argent. Leur nature, leur nombre et la manière de les gagner sont annoncés dans le jeu avant le début de la saison concernée. Pour recevoir un lot, il faut avoir vérifié son numéro de téléphone dans le jeu. [Conditions de remise et d'âge à préciser par le juriste.]

## Loyauté
Un compte par personne. Les réponses trop rapides, les duels arrangés entre deux comptes et toute autre manœuvre déloyale sont détectés : le duel peut être annulé, le compte suspendu et le lot refusé.

## Questions
Chaque question est sourcée et relue avant d'entrer dans le jeu. Une question qui vous paraît fausse se signale depuis le duel.

## Contact
[Adresse ou numéro de contact à préciser.]
TXT;

    private const PRIVACY = <<<'TXT'
## Qui traite vos données
Les données du jeu Duel Bénin sont traitées par [exploitant à préciser], pour faire fonctionner le jeu et rien d'autre. Elles ne sont ni vendues ni louées.

## Ce que le jeu garde
Votre pseudo, votre ville et votre langue, choisis à l'inscription. Vos duels, vos réponses, vos scores, vos cartes et vos classements. Une empreinte de votre appareil, qui sert à limiter le nombre de duels et à repérer la triche. L'adresse de connexion, le temps de limiter les abus.

## Votre numéro de téléphone
Il est facultatif. Si vous le donnez, il sert à vérifier votre compte (un code par SMS), à retrouver votre compte sur un autre appareil, à recevoir un lot ou à utiliser un coupon. Il n'est jamais affiché en entier, ni aux autres joueurs ni aux partenaires. Les SMS passent par un prestataire d'envoi.

## Mesure de l'audience
Le jeu mesure son audience avec PostHog, hébergé en Europe. Les événements partent avec un identifiant technique, sans votre pseudo, votre numéro ni votre adresse de connexion. Si vous supprimez votre compte, cet identifiant ne renvoie plus ni à votre pseudo ni à votre numéro.

## Notifications
Si vous les acceptez, le jeu peut vous envoyer des notifications. Vous pouvez les refuser dans le navigateur, et vous désabonner des SMS par le lien qui les termine.

## Partenaires
Les partenaires du jeu reçoivent des chiffres d'ensemble (nombre de joueurs, de duels, d'affichages). Si vous gagnez un lot qu'un partenaire offre, il reçoit votre pseudo pour vous le remettre ; jamais votre numéro.

## Durée de conservation
[À préciser par le juriste.] Les journaux techniques sont effacés automatiquement après 90 jours.

## Vos droits
Vous pouvez supprimer votre compte vous-même, en bas de cet écran : votre pseudo, votre numéro et vos réglages sont effacés aussitôt. Vous pouvez aussi demander l'accès à vos données ou leur rectification : [adresse ou numéro de contact à préciser]. Vous pouvez aussi saisir l'Autorité de protection des données personnelles (APDP) du Bénin.
TXT;
};
