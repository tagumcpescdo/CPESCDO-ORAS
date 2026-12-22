<?php
declare(strict_types=1);

namespace App\DTO;

use App\Exceptions\ValidationException;

final class LoginRequest
{
    private function __construct(
        private readonly string $username,
        private readonly string $password
    ) {
    }

    /**
     * Validates the credential fields.
     * @param array<string, mixed> $input
     */
    public static function fromArray(array $input): self
    {
        if (array_diff(array_keys($input), ['username', 'password']) !== []) {
            throw new ValidationException('Invalid login request.');
        }
        $username = $input['username'] ?? null;
        $password = $input['password'] ?? null;
        if (!is_string($username) || !is_string($password)
            || strlen($username) < 1 || strlen($username) > 50
            || strlen($password) < 1 || strlen($password) > 72) {
            throw new ValidationException('Invalid login request.');
        }
        return new self($username, $password);
    }

    /** Returns the submitted username. */
    public function username(): string
    {
        return $this->username;
    }

    /** Returns the submitted password for verification. */
    public function password(): string
    {
        return $this->password;
    }
}
