<?php

namespace App\Auth;

use App\Services\WelfareRequestRecords;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\UserProvider;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;

class SqlsrvUserProvider implements UserProvider
{
    public function __construct(private WelfareRequestRecords $records) {}

    public function retrieveById($identifier): ?Authenticatable
    {
        $userId = (int) $identifier;
        if ($userId <= 0) {
            return null;
        }

        $row = Cache::remember(
            "sqlsrv_auth_user:{$userId}",
            now()->addMinutes(5),
            fn () => $this->records->findUserById($userId)
        );

        return is_array($row) ? SqlsrvUser::fromRow($row) : null;
    }

    public function retrieveByToken($identifier, #[\SensitiveParameter] $token): ?Authenticatable
    {
        $userId = (int) $identifier;
        if ($userId <= 0 || ! is_string($token) || $token === '') {
            return null;
        }

        $row = $this->records->findUserByToken($userId, $token);

        return is_array($row) ? SqlsrvUser::fromRow($row) : null;
    }

    public function updateRememberToken(Authenticatable $user, #[\SensitiveParameter] $token): void
    {
        $userId = (int) $user->getAuthIdentifier();
        if ($userId <= 0) {
            return;
        }

        $strToken = $token !== null ? (string) $token : null;
        $this->records->updateRememberToken($userId, $strToken);
        $user->setRememberToken($strToken);
    }

    public function retrieveByCredentials(#[\SensitiveParameter] array $credentials): ?Authenticatable
    {
        $email = isset($credentials['email']) ? strtolower(trim((string) $credentials['email'])) : '';
        if ($email === '') {
            return null;
        }

        $row = $this->records->findUserByEmail($email);

        return is_array($row) ? SqlsrvUser::fromRow($row) : null;
    }

    public function validateCredentials(Authenticatable $user, #[\SensitiveParameter] array $credentials): bool
    {
        $plain = (string) ($credentials['password'] ?? '');
        $hashed = $user->getAuthPassword();

        return $plain !== '' && $hashed !== '' && Hash::check($plain, $hashed);
    }

    public function rehashPasswordIfRequired(Authenticatable $user, #[\SensitiveParameter] array $credentials, bool $force = false): void
    {
        $plain = (string) ($credentials['password'] ?? '');
        $hashed = $user->getAuthPassword();
        if ($plain === '' || $hashed === '') {
            return;
        }

        if ($force || Hash::needsRehash($hashed)) {
            $newHash = Hash::make($plain);
            $this->records->updateUserPassword((int) $user->getAuthIdentifier(), $newHash);
            if ($user instanceof SqlsrvUser) {
                $user->password = $newHash;
            }
        }
    }
}
