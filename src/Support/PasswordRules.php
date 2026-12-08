<?php

declare(strict_types=1);

namespace App\Support;

/** The one password rule for staff logins: 8 to 72 characters, not blank, and not the same as the current one. */
final class PasswordRules
{
    /** @param mixed $new @param mixed $current */
    public static function problem($new, $current = null): ?string
    {
        if (!is_string($new) || trim($new) === '') {
            return 'Enter a password that is not blank.';
        }
        if (strlen($new) < 8 || strlen($new) > 72) {
            return 'Choose a password of 8 to 72 characters.';
        }
        if (is_string($current) && $current !== '' && hash_equals($current, $new)) {
            return 'Choose a password different from the current one.';
        }
        return null;
    }
}
