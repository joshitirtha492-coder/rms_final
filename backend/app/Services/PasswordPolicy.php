<?php

namespace App\Services;

use Illuminate\Validation\Rules\Password;

class PasswordPolicy
{
    /** Same strength rule as the original system: 9+ chars with upper, lower, number and symbol. */
    public static function rule(): Password
    {
        return Password::min(9)->max(128)->mixedCase()->numbers()->symbols();
    }
}
