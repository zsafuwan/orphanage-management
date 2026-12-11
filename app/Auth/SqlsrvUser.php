<?php

namespace App\Auth;

use Illuminate\Contracts\Auth\Authenticatable;

class SqlsrvUser implements Authenticatable
{
    public function __construct(
        public int $id,
        public string $name,
        public ?string $email,
        public string $role,
        public string $password,
        public ?string $remember_token = null,
        public ?string $phone = null,
    ) {}

    public static function fromRow(array $row): self
    {
        return new self(
            id: (int) ($row['User_Id'] ?? 0),
            name: (string) ($row['Username'] ?? ''),
            email: isset($row['Email']) && $row['Email'] !== '' ? (string) $row['Email'] : null,
            role: (string) ($row['Role'] ?? ''),
            password: (string) ($row['Password'] ?? ''),
            remember_token: isset($row['Remember_Token']) && $row['Remember_Token'] !== '' ? (string) $row['Remember_Token'] : null,
            phone: isset($row['Phone']) && $row['Phone'] !== '' ? (string) $row['Phone'] : null,
        );
    }

    public function getAuthIdentifierName(): string
    {
        return 'id';
    }

    public function getAuthIdentifier(): mixed
    {
        return $this->id;
    }

    public function getAuthPasswordName(): string
    {
        return 'password';
    }

    public function getAuthPassword(): string
    {
        return $this->password;
    }

    public function getRememberToken(): ?string
    {
        return $this->remember_token;
    }

    public function setRememberToken($value): void
    {
        $this->remember_token = $value !== null ? (string) $value : null;
    }

    public function getRememberTokenName(): string
    {
        return 'remember_token';
    }
}
