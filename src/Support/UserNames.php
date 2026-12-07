<?php

declare(strict_types=1);

namespace App\Support;

/** The names a staff login must carry: a real first name, last name and a username without spaces. */
final class UserNames
{
    /** Message for the first problem found in the posted fields, or null. Fields that were not posted are left alone. */
    public static function problem(array $post): ?string
    {
        foreach (['firstname' => 'first name', 'lastname' => 'last name', 'username' => 'username'] as $key => $label) {
            if (array_key_exists($key, $post) && trim((string)$post[$key]) === '') {
                return 'Enter a ' . $label . '.';
            }
        }
        if (isset($post['username']) && preg_match('/\s/', trim((string)$post['username']))) {
            return 'A username cannot contain spaces.';
        }
        return null;
    }
}
