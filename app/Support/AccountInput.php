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
        if (is_string($request->input('phone'))) {
            $phone = trim($request->input('phone'));
            $data['phone'] = $phone === '' ? null : (self::phone($phone) ?? $phone);
        }
        foreach (['first_name', 'last_name'] as $key) {
            if (is_string($request->input($key))) {
                $data[$key] = trim($request->input($key));
            }
        }
        $request->merge($data);
    }

    public static function phone(string $phone): ?string
    {
        $digits = preg_replace('/[\s()\-]/', '', $phone);
        if (preg_match('/^(?:\+90|0090|90|0)?(5\d{9})$/', $digits, $m)) {
            return '+90'.$m[1];
        }

        return null;
    }

    public static function rules(?int $ignore = null, bool $withPhone = true): array
    {
        $rules = [
            'first_name' => ['required', 'string', 'max:80'],
            'last_name' => ['required', 'string', 'max:80'],
            'username' => ['required', 'string', 'min:3', 'max:30', 'regex:/^[a-z][a-z0-9_.]*$/', Rule::unique('users', 'username')->ignore($ignore)],
        ];
        if ($withPhone) {
            $rules['phone'] = [
                'nullable', 'string', 'regex:/^\+905\d{9}$/',
                Rule::unique('users', 'phone')->ignore($ignore),
            ];
        }

        return $rules;
    }

    public static function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
