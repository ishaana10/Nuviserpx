<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\EmployeeLink;
use mysqli;

/**
 * Gives an employee a staff login without anyone typing a password.
 *
 * The account starts with a password nobody knows. The person gets a link,
 * opens it and chooses their own. Only a hash of the link is stored.
 */
final class StaffAccessService
{
    private const LINK_DAYS = 7;
    public const UNSET = '!unset';

    public function __construct(private readonly mysqli $conn) {}

    /** @return array{ok:bool,msg:string,user_id?:int,token?:string} */
    public function grant(int $tenantId, int $employeeId, string $email, int $roleId): array
    {
        $email = trim($email);
        if (!EmployeePortalService::validEmail($email)) {
            return $this->no('Enter a valid email address. The sign-in link is sent there.');
        }
        $e = $this->conn->prepare("SELECT id, firstname, lastname FROM employee_list WHERE id = ? AND tenant_id = ? AND delete_flag = 0");
        $e->bind_param('ii', $employeeId, $tenantId);
        $e->execute();
        $emp = $e->get_result()->fetch_assoc();
        if (!$emp) {
            return $this->no('That employee was not found.');
        }
        $taken = EmployeeLink::linkedTo($this->conn, $tenantId, $employeeId);
        if ($taken !== null) {
            return $this->no('This employee already has a staff login (' . $taken . ').');
        }
        $r = $this->conn->prepare("SELECT id FROM roles WHERE id = ? AND tenant_id = ? AND status = 1 AND delete_flag = 0");
        $r->bind_param('ii', $roleId, $tenantId);
        $r->execute();
        if (!$r->get_result()->fetch_assoc()) {
            return $this->no('Choose a role for this person.');
        }
        $u = $this->conn->prepare("SELECT id FROM users WHERE username = ? LIMIT 1");
        $u->bind_param('s', $email);
        $u->execute();
        if ($u->get_result()->fetch_assoc()) {
            return $this->no('That email is already used as a login name. Use the existing login, or a different email.');
        }
        $unusable = self::UNSET; // not a valid hash, so no password can ever match it
        $token = bin2hex(random_bytes(32));
        $hash = hash('sha256', $token);
        $days = self::LINK_DAYS;
        $first = (string)$emp['firstname'];
        $last = (string)$emp['lastname'];
        $i = $this->conn->prepare("INSERT INTO users (tenant_id, firstname, lastname, username, email, password, type, role_id, employee_id, status, email_verify_token, email_verify_expires)
            VALUES (?, ?, ?, ?, ?, ?, 2, ?, ?, 1, ?, DATE_ADD(NOW(), INTERVAL {$days} DAY))");
        $i->bind_param('isssssiis', $tenantId, $first, $last, $email, $email, $unusable, $roleId, $employeeId, $hash);
        if (!$i->execute()) {
            return $this->no('The login could not be created.');
        }
        return ['ok' => true, 'msg' => 'Staff login created.', 'user_id' => (int)$this->conn->insert_id, 'token' => $token];
    }

    /** A fresh link for someone who has not chosen a password yet. @return array{ok:bool,msg:string,token?:string,email?:string,name?:string} */
    public function resend(int $tenantId, int $userId): array
    {
        $q = $this->conn->prepare("SELECT id, email, firstname, password, status FROM users WHERE id = ? AND tenant_id = ?");
        $q->bind_param('ii', $userId, $tenantId);
        $q->execute();
        $u = $q->get_result()->fetch_assoc();
        if (!$u) {
            return $this->no('That login was not found.');
        }
        if ($u['password'] !== self::UNSET) {
            return $this->no('This person has already chosen a password.');
        }
        $leaver = array_filter(EmployeeLink::leaversWithLogin($this->conn, $tenantId), fn($l) => $l['user_id'] === $userId);
        if ((int)$u['status'] !== 1 || $leaver) {
            return $this->no('This login is switched off or belongs to someone who has left, so no sign-in link was sent.');
        }
        $token = bin2hex(random_bytes(32));
        $hash = hash('sha256', $token);
        $days = self::LINK_DAYS;
        $up = $this->conn->prepare("UPDATE users SET email_verify_token = ?, email_verify_expires = DATE_ADD(NOW(), INTERVAL {$days} DAY) WHERE id = ?");
        $up->bind_param('si', $hash, $userId);
        $up->execute();
        return ['ok' => true, 'msg' => 'New link ready.', 'token' => $token, 'email' => (string)$u['email'], 'name' => (string)$u['firstname']];
    }

    /** Switch off the staff login of someone who has left. Refuses anyone still employed, another company's login, and developer accounts. @return array{ok:bool,msg:string} */
    public function disableLeaverLogin(int $tenantId, int $userId): array
    {
        $leavers = EmployeeLink::leaversWithLogin($this->conn, $tenantId);
        $match = array_filter($leavers, fn($l) => $l['user_id'] === $userId);
        if (!$match) {
            return $this->no('This login does not belong to someone who has left, so it was not switched off. Use Users & Staff to disable it.');
        }
        $up = $this->conn->prepare("UPDATE users SET status = 0 WHERE id = ? AND tenant_id = ?");
        $up->bind_param('ii', $userId, $tenantId);
        $up->execute();
        return ['ok' => true, 'msg' => 'Staff login switched off.'];
    }

    /** @return array{ok:bool,msg:string} */
    public function setPassword(string $token, string $password): array
    {
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
            return $this->no('This link is not valid. Ask your administrator to send a new one.');
        }
        $hash = hash('sha256', $token);
        $q = $this->conn->prepare("SELECT id, email, username FROM users WHERE email_verify_token = ? AND email_verify_expires >= NOW() AND password = ?");
        $unset = self::UNSET;
        $q->bind_param('ss', $hash, $unset);
        $q->execute();
        $u = $q->get_result()->fetch_assoc();
        if (!$u) {
            return $this->no('This link is not valid or has expired. Ask your administrator to send a new one.');
        }
        if ($err = EmployeePortalService::passwordErrors($password, (string)$u['email'])) {
            return $this->no(implode(' ', $err));
        }
        $pw = password_hash($password, PASSWORD_BCRYPT);
        $id = (int)$u['id'];
        $up = $this->conn->prepare("UPDATE users SET password = ?, email_verified_at = NOW(), email_verify_token = NULL, email_verify_expires = NULL WHERE id = ? AND email_verify_token = ?");
        $up->bind_param('sis', $pw, $id, $hash);
        $up->execute();
        if ($up->affected_rows < 1) {
            return $this->no('This link has already been used.');
        }
        return ['ok' => true, 'msg' => 'Your password is set. You can sign in now.'];
    }

    private function no(string $msg): array
    {
        return ['ok' => false, 'msg' => $msg];
    }
}
