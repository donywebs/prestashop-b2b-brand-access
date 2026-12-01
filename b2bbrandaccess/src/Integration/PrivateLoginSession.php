<?php
declare(strict_types=1);
namespace Trep\B2BBrandAccess\Integration;

use Trep\B2BBrandAccess\Security\{LoginCsrfToken,LoginRequestPolicy};

/** Legacy-cookie adapter. Global FO lockdown is not relaxed by this class. */
final class PrivateLoginSession
{
    public function __construct(private readonly LoginCsrfToken $tokens) {}

    public function prepare(\Cookie $cookie,string $method,array $post,array $query,int $now): string
    {
        $stored=$cookie->b2b_login_csrf;
        $issued=$cookie->b2b_login_issued;
        (new LoginRequestPolicy($this->tokens))->validate($method,$post,$query,$stored,$issued,$now);
        if (!$this->tokens->valid($stored,$stored,$issued,$now)) {
            $state=$this->tokens->issue($now);
            $cookie->b2b_login_csrf=$state['token'];
            $cookie->b2b_login_issued=(string)$state['issued'];
            $stored=$state['token'];
        }
        // The native response writes its encrypted cookie. If the browser does not
        // receive/return it, POST validation denies; never recreate missing POST state.
        return $stored;
    }

    public function invalidate(\Cookie $cookie): void
    {
        unset($cookie->b2b_login_csrf,$cookie->b2b_login_issued);
    }
}
