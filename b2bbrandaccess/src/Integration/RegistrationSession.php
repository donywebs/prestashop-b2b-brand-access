<?php
declare(strict_types=1);
namespace Trep\B2BBrandAccess\Integration;

use Trep\B2BBrandAccess\Security\{CartAuthorizationDenied,LoginCsrfToken};

/** CSRF state for public account creation; a POST can never mint its own token. */
final class RegistrationSession
{
    public function __construct(private readonly LoginCsrfToken $tokens) {}

    public function prepare(\Cookie $cookie,string $method,array $post,array $query,int $now): string
    {
        if (!in_array($method,['GET','HEAD','POST'],true) || isset($query['b2b_register_csrf'])
            || ($method!=='POST' && $post!==[])) {
            throw new CartAuthorizationDenied('Registration request denied');
        }
        $stored=$cookie->b2b_register_csrf;
        $issued=$cookie->b2b_register_issued;
        if ($method==='POST') {
            if (!$this->tokens->valid($post['b2b_register_csrf']??null,$stored,$issued,$now)) {
                throw new CartAuthorizationDenied('Registration request denied');
            }
            return $stored;
        }
        if (!$this->tokens->valid($stored,$stored,$issued,$now)) {
            $state=$this->tokens->issue($now);
            $cookie->b2b_register_csrf=$state['token'];
            $cookie->b2b_register_issued=(string)$state['issued'];
            $stored=$state['token'];
        }
        return $stored;
    }

    public function invalidate(\Cookie $cookie): void
    {
        unset($cookie->b2b_register_csrf,$cookie->b2b_register_issued);
    }
}
