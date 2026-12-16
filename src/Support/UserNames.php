<?php

declare(strict_types=1);

namespace App\Support;

/** The names a staff login must carry: a real first name, last name and a username without spaces. */
final class UserNames
{
    /** Message for the first problem found in the posted fields, or null. Fields that were not posted are left alone. */
    public static function problem(array $post): ?string
    {
        foreach (['id', 'firstname', 'middlename', 'lastname', 'username', 'email', 'status', 'type', 'role_id', 'employee_id', 'tenant_id'] as $key) {
            if (isset($post[$key]) && !is_scalar($post[$key])) {
                return 'Some of the details are not in a valid form. Check them and try again.';
            }
        }
        foreach (['firstname' => [250, 'first name'], 'lastname' => [250, 'last name'], 'username' => [100, 'username'], 'email' => [255, 'email address']] as $key => [$max, $label]) {
            if (isset($post[$key]) && mb_strlen(trim((string)$post[$key])) > $max) {
                return "The {$label} can be at most {$max} characters.";
            }
        }
        if (isset($post['status']) && $post['status'] !== '' && !in_array((string)$post['status'], ['0', '1'], true)) {
            return 'Status must be active or inactive.';
        }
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
