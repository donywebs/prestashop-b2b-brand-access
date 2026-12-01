<?php
declare(strict_types=1);
namespace Trep\B2BBrandAccess;

final class GateResult
{
    private function __construct(public readonly int $status, public readonly ?string $location = null) {}
    public static function allow(): self { return new self(200); }
    public static function reject(int $status): self
    {
        if (!in_array($status, [400, 401, 403, 404, 405, 503], true)) {
            throw new \InvalidArgumentException('Invalid rejection');
        }
        return new self($status);
    }
    public static function login(string $location): self
    {
        // Fixed local path from trusted configuration. No back/return user parameter.
        if (!preg_match('~\A/(?!/)[a-zA-Z0-9/_\-.]*\z~D', $location)) {
            throw new \InvalidArgumentException('Login path must be a plain local path');
        }
        return new self(302, $location);
    }
    public function allowed(): bool { return $this->status === 200; }
}
