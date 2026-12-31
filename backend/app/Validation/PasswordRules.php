<?php

namespace App\Validation;

class PasswordRules
{
    public function strong_password(mixed $value, ?string &$error = null): bool
    {
        $value = (string) $value;
        if (strlen($value) >= 10 && preg_match('/[A-Z]/', $value) && preg_match('/[a-z]/', $value) && preg_match('/[0-9]/', $value)) {
            return true;
        }
        $error = 'Use at least 10 characters with upper-case and lower-case letters and a number.';

        return false;
    }
}
