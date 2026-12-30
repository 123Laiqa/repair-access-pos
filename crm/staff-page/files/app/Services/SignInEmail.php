<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/** A person can sign in with a second address. Everything else, reset links included, uses their main one. */
final class SignInEmail
{
    /** The main address of the person who typed this one, or what they typed. */
    public static function main(string $typed): string
    {
        $typed = trim($typed);
        return User::where('email', $typed)->exists() ? $typed
            : (string) (DB::table('user_sign_in_emails')->join('users', 'users.id', '=', 'user_sign_in_emails.user_id')->where('user_sign_in_emails.email', strtolower($typed))->value('users.email') ?? $typed);
    }

    public static function taken(string $email): bool
    {
        return User::whereRaw('lower(email) = ?', [strtolower(trim($email))])->exists() || DB::table('user_sign_in_emails')->where('email', strtolower(trim($email)))->exists();
    }

    /** @return array<int, string> */
    public static function others(User $u): array
    {
        return DB::table('user_sign_in_emails')->where('user_id', $u->id)->orderBy('id')->pluck('email', 'id')->all();
    }
}
