<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AccountInput
{
    public static function normalize(Request $request): void
    {
        $data = [];
        foreach (['username', 'login'] as $key) {
            if (is_string($request->input($key))) {
                $data[$key] = mb_strtolower(trim($request->input($key)), 'UTF-8');
            }
        }
        if (is_string($request->input('email'))) {
            $email = mb_strtolower(trim($request->input('email')), 'UTF-8');
            $data['email'] = $email === '' ? null : $email;
        }
        foreach (['first_name', 'last_name'] as $key) {
            if (is_string($request->input($key))) {
                $data[$key] = trim($request->input($key));
            }
        }
        $request->merge($data);
    }

    public static function rules(?int $ignore = null): array
    {
        return [
            'first_name' => ['required', 'string', 'max:80'],
            'last_name' => ['required', 'string', 'max:80'],
            'username' => ['required', 'string', 'min:3', 'max:30', 'regex:/^[a-z][a-z0-9_.]*$/', Rule::unique('users', 'username')->ignore($ignore)],
            'email' => [
                'nullable', 'string', 'email', 'max:255',
                Rule::unique('users', 'email')->ignore($ignore),
            ],
        ];
    }

    public static function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
