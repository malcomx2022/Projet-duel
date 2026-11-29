<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Adresse de réception d'un webhook : https, et un hôte qui ne mène qu'à des adresses publiques.
 * Le serveur n'appelle jamais une adresse locale ou privée sur la demande d'un tiers (lot 7, constat 8).
 * allows() se rejoue avant chaque envoi : un nom peut changer d'adresse après la déclaration.
 */
class PublicHttpsUrl implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! self::allows($value)) {
            $fail(__('errors.webhook_url_invalid'));
        }
    }

    public static function allows(string $url): bool
    {
        return self::addresses($url) !== [];
    }

    /** @return list<string> Les adresses de l'hôte, toutes publiques ; vide quand l'adresse est refusée */
    public static function addresses(string $url): array
    {
        $parts = parse_url($url);

        if (! is_array($parts) || strtolower($parts['scheme'] ?? '') !== 'https' || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
            return [];
        }

        $host = trim($parts['host'], '[]');
        $addresses = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : self::resolve($host);

        // Toutes les adresses du nom doivent être publiques : une seule adresse interne suffit à refuser.
        return array_filter($addresses, fn (string $ip) => ! self::isPublic($ip)) === [] ? $addresses : [];
    }

    private static function isPublic(string $ip): bool
    {
        // Une adresse IPv4 présentée en IPv6 (::ffff:10.0.0.1) se juge sur sa forme IPv4.
        if (preg_match('/^::ffff:(\d+\.\d+\.\d+\.\d+)$/i', $ip, $mapped)) {
            $ip = $mapped[1];
        }

        // NAT64 (64:ff9b::/96 et 64:ff9b:1::/48), 6to4 (2002::/16), IPv4 compatible (::/96) ou traduite
        // (::ffff:0:0:0/96) : ces adresses « publiques » portent une IPv4 qui peut être interne.
        $hex = bin2hex((string) @inet_pton($ip));
        if (strlen($hex) === 32 && preg_match('/^(0064ff9b|2002|0{24}|0{16}ffff0000)/', $hex)) {
            return false;
        }

        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE) !== false;
    }

    /** @return list<string> Adresses IPv4 et IPv6 du nom ; vide s'il ne se résout pas */
    private static function resolve(string $host): array
    {
        return [
            ...(gethostbynamel($host) ?: []),
            ...array_column(@dns_get_record($host, DNS_AAAA) ?: [], 'ipv6'),
        ];
    }
}
