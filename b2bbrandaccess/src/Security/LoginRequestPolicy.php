<?php
declare(strict_types=1);
namespace Trep\B2BBrandAccess\Security;

/** Must run BEFORE native AuthController::initContent can call LoginForm::submit. */
final class LoginRequestPolicy
{
    public function __construct(private readonly LoginCsrfToken $tokens) {}

    public function validate(string $method,array $post,array $query,mixed $stored,mixed $issued,int $now): void
    {
        if (!in_array($method,['GET','HEAD','POST'],true)) { throw new \UnexpectedValueException('Login request denied'); }
        foreach ([$post,$query] as $input) {
            if (array_key_exists('create_account',$input) || array_key_exists('submitCreate',$input)
                || (array_key_exists('back',$input) && $input['back']!=='')) { throw new \UnexpectedValueException('Login request denied'); }
        }
        foreach (['email','password','submitLogin','b2b_login_csrf'] as $key) {
            if (array_key_exists($key,$query)) { throw new \UnexpectedValueException('Login request denied'); }
        }
        if ($method!=='POST') {
            if ($post!==[]) { throw new \UnexpectedValueException('Login request denied'); }
            return;
        }
        if (($post['submitLogin']??null)!=='1' || !is_string($post['email']??null) || !is_string($post['password']??null)
            || strlen($post['email'])>254 || strlen($post['password'])>4096
            || !$this->tokens->valid($post['b2b_login_csrf']??null,$stored,$issued,$now)) {
            throw new \UnexpectedValueException('Login request denied');
        }
    }
}
