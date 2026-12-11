<?php

namespace App\Actions\Fortify;

use App\Auth\SqlsrvUser;
use App\Concerns\PasswordValidationRules;
use App\Services\LoginAccounts;
use App\Services\WelfareRequestRecords;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules;

    /**
     * Validate and create a newly registered user in SQL Server dbo.User.
     *
     * @param  array<string, string>  $input
     */
    public function create(array $input): SqlsrvUser
    {
        if (! app(LoginAccounts::class)->ready()) {
            throw ValidationException::withMessages([
                'email' => 'Account registration is not available yet. Please contact your administrator.',
            ]);
        }

        $records = app(WelfareRequestRecords::class);

        Validator::make($input, [
            'name' => ['required', 'string', 'max:100'],
            'email' => [
                'required',
                'string',
                'email',
                'max:254',
                function (string $attribute, mixed $value, \Closure $fail) use ($records) {
                    $normalized = strtolower(trim((string) $value));
                    if ($normalized !== '' && $records->findUserByEmail($normalized)) {
                        $fail('The email has already been taken.');
                    }
                },
            ],
            'role' => ['nullable', 'string', 'in:admin,director,staff,volunteer'],
            'password' => $this->passwordRules(),
        ])->validate();

        $role = strtolower(trim((string) ($input['role'] ?? 'volunteer'))) ?: 'volunteer';
        $row = $records->upsertAuthUser(
            (string) $input['name'],
            ucfirst($role),
            strtolower(trim((string) $input['email'])),
            (string) $input['password']
        );

        return SqlsrvUser::fromRow($row);
    }
}
