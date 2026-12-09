<?php

declare(strict_types=1);

namespace App\Services;

use mysqli;
use SystemSettings;

/**
 * SaaS subscription plan management + tenant plan assignment.
 * Platform-operator scope (super admin). Backs admin/developer/customer_plans.php.
 */
class PlanService
{
    public function __construct(
        private readonly mysqli $conn,
        private readonly SystemSettings $settings
    ) {}

    private function guard(): bool
    {
        return (int)$this->settings->userdata('type') === 1;
    }

    /** @param array<string,mixed> $post */
    public function savePlan(array $post): string
    {
        if (!$this->guard()) {
            return json_encode(['status' => 'failed', 'msg' => 'Access denied.']);
        }
        $fail = fn(string $m) => json_encode(['status' => 'failed', 'msg' => $m]);
        $str = fn($k) => is_scalar($post[$k] ?? '') ? trim((string)($post[$k] ?? '')) : "\0";
        $id = !empty($post['id']) ? (int)$post['id'] : 0;
        $nameRaw = $str('name');
        $codeRaw = strtolower($str('code'));
        if ($nameRaw === '' || $codeRaw === '' || mb_strlen($nameRaw) > 100) {
            return $fail('Plan name (up to 100 characters) and code are required.');
        }
        if (preg_match('/^[a-z0-9_]{2,30}$/', $codeRaw) !== 1) {
            return $fail('The plan code can only use letters, numbers and underscores (2 to 30 characters).');
        }
        $plain = fn(string $v) => $v === '' || preg_match('/^(\d+\.?\d*|\.\d+)$/', $v) === 1;
        $whole = fn(string $v) => $v === '' || preg_match('/^\d{1,9}$/', $v) === 1;
        if (!$plain($str('price'))) {
            return $fail('The price must be a number of zero or more.');
        }
        foreach (['max_users' => 'users', 'max_invoices' => 'invoices', 'max_api_calls' => 'API calls'] as $k => $label) {
            if (!$whole($str($k))) {
                return $fail("The limit on {$label} must be a whole number of zero or more (leave blank for no limit).");
            }
        }
        if (!$whole($str('sort_order'))) {
            return $fail('The sort order must be a whole number.');
        }
        $cycleRaw = $str('billing_cycle');
        if ($cycleRaw !== '' && !in_array($cycleRaw, ['monthly', 'quarterly', 'yearly', 'one_time'], true)) {
            return $fail('Choose a billing cycle from the list.');
        }
        $statusRaw = $str('status');
        if ($statusRaw !== '' && !in_array($statusRaw, ['0', '1'], true)) {
            return $fail('Choose Active or Inactive.');
        }
        $dq = $this->conn->prepare("SELECT 1 FROM `tenant_plans` WHERE LOWER(`code`) = ? AND id <> ? LIMIT 1");
        $dq->bind_param('si', $codeRaw, $id);
        $dq->execute();
        if ($dq->get_result()->num_rows > 0) {
            return $fail('A plan with the code "' . $codeRaw . '" already exists.');
        }
        if ($id > 0 && $this->conn->query("SELECT 1 FROM `tenant_plans` WHERE id = '{$id}'")->num_rows === 0) {
            return $fail('That plan was not found.');
        }
        $name = $this->conn->real_escape_string($nameRaw);
        $code = $this->conn->real_escape_string($codeRaw);
        $desc = $this->conn->real_escape_string(mb_substr($str('description'), 0, 500));
        $price = $str('price') === '' ? 0.0 : round((float)$str('price'), 2);
        $cycle = $cycleRaw === '' ? 'monthly' : $cycleRaw;
        $max_users = (int)$str('max_users');
        $max_invoices = (int)$str('max_invoices');
        $max_api = (int)$str('max_api_calls');
        $status = $statusRaw === '' ? 1 : (int)$statusRaw;
        $sort = (int)$str('sort_order');

        // Features arrive as newline/comma list -> JSON array
        $featuresRaw = (string)($post['features'] ?? '');
        $features = array_values(array_filter(array_map('trim', preg_split('/[\r\n,]+/', $featuresRaw) ?: [])));
        $features_esc = $this->conn->real_escape_string(json_encode($features));

        if ($id === 0) {
            $sql = "INSERT INTO `tenant_plans` SET
                `code`='{$code}', `name`='{$name}', `description`='{$desc}', `price`='{$price}',
                `billing_cycle`='{$cycle}', `max_users`='{$max_users}', `max_invoices`='{$max_invoices}',
                `max_api_calls`='{$max_api}', `features`='{$features_esc}', `status`='{$status}', `sort_order`='{$sort}'";
        } else {
            $sql = "UPDATE `tenant_plans` SET
                `code`='{$code}', `name`='{$name}', `description`='{$desc}', `price`='{$price}',
                `billing_cycle`='{$cycle}', `max_users`='{$max_users}', `max_invoices`='{$max_invoices}',
                `max_api_calls`='{$max_api}', `features`='{$features_esc}', `status`='{$status}', `sort_order`='{$sort}'
                WHERE id='{$id}'";
        }

        if ($this->conn->query($sql)) {
            $this->settings->log_audit($id === 0 ? 'Created Plan' : 'Updated Plan', 'Platform', "Plan: {$name}");
            $this->settings->set_flashdata('success', $id === 0 ? ' Plan created.' : ' Plan updated.');
            return json_encode(['status' => 'success']);
        }
        return \App\Support\Db::fail($this->conn, 'Could not save plan (code may already exist).');
    }

    public function deletePlan(int $id): string
    {
        if (!$this->guard()) {
            return json_encode(['status' => 'failed', 'msg' => 'Access denied.']);
        }
        if ($this->conn->query("SELECT 1 FROM `tenant_plans` WHERE id = '{$id}'")->num_rows === 0) {
            return json_encode(['status' => 'failed', 'msg' => 'That plan was not found.']);
        }
        // Detach from any tenants first
        $this->conn->query("UPDATE `tenants` SET `plan_id` = NULL WHERE plan_id = '{$id}'");
        if ($this->conn->query("DELETE FROM `tenant_plans` WHERE id = '{$id}'")) {
            $this->settings->set_flashdata('success', ' Plan deleted.');
            return json_encode(['status' => 'success']);
        }
        return \App\Support\Db::fail($this->conn);
    }

    /** @param array<string,mixed> $post */
    public function assignPlan(array $post): string
    {
        if (!$this->guard()) {
            return json_encode(['status' => 'failed', 'msg' => 'Access denied.']);
        }
        $tenant_id = (int)($post['tenant_id'] ?? 0);
        $plan_id = !empty($post['plan_id']) ? (int)$post['plan_id'] : null;
        $plan_status = (string)($post['plan_status'] ?? '');
        if ($plan_status === '') {
            $plan_status = 'active';
        }
        if (!in_array($plan_status, ['trial','active','past_due','suspended','cancelled'], true)) {
            return json_encode(['status' => 'failed', 'msg' => 'Choose a plan status from the list.']);
        }
        $expiresText = is_scalar($post['plan_expires_at'] ?? '') ? trim((string)($post['plan_expires_at'] ?? '')) : "\0";
        if ($expiresText !== '' && !(preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $expiresText, $em) === 1 && checkdate((int)$em[2], (int)$em[3], (int)$em[1]))) {
            return json_encode(['status' => 'failed', 'msg' => 'Enter a real expiry date.']);
        }
        $expires = $expiresText !== '' ? $this->conn->real_escape_string($expiresText) : null;

        if ($tenant_id <= 0 || $this->conn->query("SELECT 1 FROM `tenants` WHERE id = '{$tenant_id}' AND delete_flag = 0")->num_rows === 0) {
            return json_encode(['status' => 'failed', 'msg' => 'That company was not found.']);
        }
        if ($plan_id !== null && $this->conn->query("SELECT 1 FROM `tenant_plans` WHERE id = '{$plan_id}'")->num_rows === 0) {
            return json_encode(['status' => 'failed', 'msg' => 'That plan was not found.']);
        }

        $plan_sql = $plan_id ? "'{$plan_id}'" : 'NULL';
        $exp_sql = $expires ? "'{$expires}'" : 'NULL';
        $sql = "UPDATE `tenants` SET
            `plan_id` = {$plan_sql},
            `plan_status` = '{$plan_status}',
            `plan_started_at` = COALESCE(`plan_started_at`, CURDATE()),
            `plan_expires_at` = {$exp_sql}
            WHERE id = '{$tenant_id}'";

        if ($this->conn->query($sql)) {
            $this->settings->log_audit('Assigned Plan', 'Platform', "Tenant #{$tenant_id} -> plan #" . ($plan_id ?? 'none'));
            $this->settings->set_flashdata('success', ' Plan assignment updated.');
            return json_encode(['status' => 'success']);
        }
        return \App\Support\Db::fail($this->conn);
    }
}
