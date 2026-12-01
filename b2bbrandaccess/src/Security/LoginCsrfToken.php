<?php
declare(strict_types=1);
namespace Trep\B2BBrandAccess\Security;

/** State belongs in PrestaShop's encrypted session cookie, never in a URL. */
final class LoginCsrfToken
{
    public const LIFETIME=1800;

    public function issue(int $now): array
    {
        if ($now<1) { throw new \InvalidArgumentException('Invalid clock'); }
        return ['token'=>bin2hex(random_bytes(32)),'issued'=>$now];
    }

    public function valid(mixed $submitted,mixed $stored,mixed $issued,int $now): bool
    {
        if (!is_string($submitted) || !is_string($stored)
            || !preg_match('/\A[a-f0-9]{64}\z/',$submitted) || !preg_match('/\A[a-f0-9]{64}\z/',$stored)) { return false; }
        if (!is_int($issued) && !(is_string($issued) && preg_match('/\A[1-9][0-9]*\z/',$issued))) { return false; }
        $time=filter_var($issued,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        return $time!==false && $now>0 && $time<=$now && $now-$time<self::LIFETIME && hash_equals($stored,$submitted);
    }
}
