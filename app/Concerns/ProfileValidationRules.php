<?php

declare(strict_types=1);

namespace App\Concerns;

use App\Models\User;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

trait ProfileValidationRules
{
    /**
     * Get the validation rules used to validate user profiles.
     *
     * @return array<string, array<int, Unique|string>>
     */
    protected function profileRules(User $user): array
    {
        return [
            'name' => $this->nameRules(),
            'email' => $this->emailRules($user),
        ];
    }

    /**
     * Get the validation rules used to validate user names.
     *
     * @return array<int, string>
     */
    protected function nameRules(): array
    {
        return ['required', 'string', 'max:255'];
    }

    /**
     * Get the validation rules used to validate user emails: unique, except
     * for the user's own address.
     *
     * @return array<int, Unique|string>
     */
    protected function emailRules(User $user): array
    {
        return [
            'required',
            'string',
            'email',
            'max:255',
            Rule::unique(User::class)->ignore($user->id),
        ];
    }
}
