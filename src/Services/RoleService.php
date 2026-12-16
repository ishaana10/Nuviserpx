<?php

declare(strict_types=1);

namespace App\Services;

use mysqli;
use SystemSettings;
use App\Support\Permissions;

class RoleService
{
    public function __construct(
        private readonly mysqli $conn,
        private readonly SystemSettings $settings
    ) {}

    public function saveRole(array $post): string
    {
        foreach (['id', 'name', 'description', 'status'] as $k) {
            if (isset($post[$k]) && !is_scalar($post[$k])) {
                return json_encode(['status' => 'failed', 'msg' => 'Some of the details are not in a valid form. Check them and try again.']);
            }
        }
        if (isset($post['id']) && $post['id'] !== '' && !ctype_digit(trim((string)$post['id']))) {
            return json_encode(['status' => 'failed', 'msg' => 'Role not found.']);
        }
        if (isset($post['status']) && $post['status'] !== '' && !in_array((string)$post['status'], ['0', '1'], true)) {
            return json_encode(['status' => 'failed', 'msg' => 'Status must be active or inactive.']);
        }
        if (mb_strlen(trim((string)($post['name'] ?? ''))) > 150) {
            return json_encode(['status' => 'failed', 'msg' => 'The name can be at most 150 characters.']);
        }
        $id = $post['id'] ?? null;
        $name = $post['name'] ?? null;
        $description = $post['description'] ?? null;
        $permissions = $post['permissions'] ?? null;
        $status = $post['status'] ?? null;
        $tenant_id = $this->settings->active_tenant_id();
        $id = !empty($id) ? $this->conn->real_escape_string((string)$id) : '';

        $name = trim((string)($name ?? ''));
        if ($name === '') {
            return json_encode(['status' => 'failed', 'msg' => 'Give the role a name.']);
        }
        $name = $this->conn->real_escape_string($name);
        $description = isset($description) ? $this->conn->real_escape_string(trim((string)$description)) : '';
        // Only registry-known permission keys are stored; the wildcard and any
        // unknown keys submitted via a crafted request are discarded.
        $keys = Permissions::sanitize($permissions ?? null);
        // A company's own administrator may shape its roles, but never beyond what they hold themselves.
        if (!$this->settings->is_super_admin()) {
            $beyond = array_values(array_filter($keys, fn($k) => !$this->settings->can_access($k)));
            if ($beyond) {
                return json_encode(['status' => 'failed', 'msg' => 'You can only give a role permissions you have yourself. Remove: ' . implode(', ', array_map(fn($k) => Permissions::label($k), $beyond)) . '. These are permissions you do not have yourself.']);
            }
        }
        $permissions = implode(',', $keys);
        $status = isset($status) ? (int)$status : 1;

        $check = $this->conn->query("SELECT * FROM `roles` WHERE `name` = '{$name}' AND tenant_id = '{$tenant_id}' AND delete_flag = 0 " . (!empty($id) ? " AND id != '{$id}'" : ""))->num_rows;
        if ($check > 0) {
            return json_encode(['status' => 'failed', 'msg' => 'Role name already exists for this company.']);
        }

        $before = !empty($id) ? ($this->conn->query("SELECT * FROM `roles` WHERE id = '{$id}' AND tenant_id = '{$tenant_id}'")->fetch_assoc() ?: []) : [];
        if (!empty($id) && !$before) {
            return json_encode(['status' => 'failed', 'msg' => 'Role not found.']);
        }
        if (empty($id)) {
            $sql = "INSERT INTO `roles` SET
				`tenant_id` = '{$tenant_id}',
				`name` = '{$name}',
				`description` = '{$description}',
				`permissions` = '{$permissions}',
				`status` = '{$status}'";
        } else {
            $sql = "UPDATE `roles` SET
				`name` = '{$name}',
				`description` = '{$description}',
				`permissions` = '{$permissions}',
				`status` = '{$status}'
				WHERE id = '{$id}' AND tenant_id = '{$tenant_id}'";
        }

        $save = $this->conn->query($sql);
        $roleId = empty($id) ? (int)$this->conn->insert_id : (int)$id;
        if ($save) {
            $this->auditRole(empty($id), $roleId, $before, (string)($post['name'] ?? ''), $permissions, (int)$status);
            $resp['status'] = 'success';
            $resp['msg'] = empty($id) ? " Custom role created successfully." : " Role permissions updated successfully.";
            $this->settings->set_flashdata('success', $resp['msg']);
        } else {
            $resp['status'] = 'failed';
            $resp['msg'] = "An error occurred while saving role.";
            \App\Support\Db::log($this->conn);
        }

        return json_encode($resp);
    }

    public function deleteRole(int $id): string
    {
        $tenant_id = $this->settings->active_tenant_id();

        $was = $this->conn->query("SELECT name FROM `roles` WHERE id = '{$id}' AND tenant_id = '{$tenant_id}'")->fetch_assoc() ?: [];
        $del = $this->conn->query("UPDATE `roles` SET `delete_flag` = 1 WHERE id = '{$id}' AND tenant_id = '{$tenant_id}'");
        if ($del) {
            $this->settings->log_audit('Deleted Role', 'User Management', "Deleted role '" . ($was['name'] ?? '') . "' (#{$id}).");
            $resp['status'] = 'success';
            $this->settings->set_flashdata('success', " Role deleted successfully.");
        } else {
            $resp['status'] = 'failed';
            \App\Support\Db::log($this->conn);
        }
        return json_encode($resp);
    }

    public function saveApiKey(array $post): string
    {
        foreach (['id', 'name', 'status'] as $k) {
            if (isset($post[$k]) && !is_scalar($post[$k])) {
                return json_encode(['status' => 'failed', 'msg' => 'Some of the details are not in a valid form. Check them and try again.']);
            }
        }
        if (isset($post['id']) && $post['id'] !== '' && !ctype_digit(trim((string)$post['id']))) {
            return json_encode(['status' => 'failed', 'msg' => 'API key not found.']);
        }
        if (isset($post['status']) && $post['status'] !== '' && !in_array((string)$post['status'], ['0', '1'], true)) {
            return json_encode(['status' => 'failed', 'msg' => 'Status must be active or inactive.']);
        }
        if (mb_strlen(trim((string)($post['name'] ?? ''))) > 150) {
            return json_encode(['status' => 'failed', 'msg' => 'The name can be at most 150 characters.']);
        }
        $id = $post['id'] ?? null;
        $name = $post['name'] ?? null;
        $permissions = $post['permissions'] ?? null;
        $status = $post['status'] ?? null;
        $tenant_id = $this->settings->active_tenant_id();
        $user_id = $this->settings->userdata('id');
        $id = !empty($id) ? $this->conn->real_escape_string((string)$id) : '';

        $name = trim((string)($name ?? ''));
        if ($name === '') {
            return json_encode(['status' => 'failed', 'msg' => 'Give the key an application name, so you can tell later which app it is for.']);
        }
        $name = $this->conn->real_escape_string($name);
        // A key carries exactly the scopes chosen for it. The wildcard (full access) is only for a super
        // administrator, and a key with no usable scope is refused: an empty list used to be read as full access.
        $scopes = \App\Support\ApiKey::cleanScopes($permissions, $this->settings->is_super_admin());
        if (!$scopes) {
            return json_encode(['status' => 'failed', 'msg' => 'Choose at least one permission for this key.' . ($this->settings->is_super_admin() ? '' : ' Full access can only be given by a super administrator.')]);
        }
        $permissions = implode(',', $scopes);
        $status = isset($status) ? (int)$status : 1;

        if (!empty($id)) {
            $exists = $this->conn->query("SELECT id FROM `api_keys` WHERE id = '{$id}' AND tenant_id = '{$tenant_id}'");
            if (!$exists || $exists->num_rows === 0) {
                return json_encode(['status' => 'failed', 'msg' => 'API key not found.']);
            }
        }
        if (empty($id)) {
            // Only the hash is stored; the key itself is returned once, below, and never again.
            $newKey = \App\Support\ApiKey::generate();
            $api_key = $newKey['display'];

            $sql = "INSERT INTO `api_keys` SET
				`tenant_id` = '{$tenant_id}',
				`name` = '{$name}',
				`api_key` = '{$api_key}',
				`key_hash` = '{$newKey['hash']}',
				`key_prefix` = '{$newKey['prefix']}',
				`api_secret` = '',
				`permissions` = '{$permissions}',
				`status` = '{$status}',
				`created_by` = '{$user_id}'";
        } else {
            $sql = "UPDATE `api_keys` SET
				`name` = '{$name}',
				`permissions` = '{$permissions}',
				`status` = '{$status}'
				WHERE id = '{$id}' AND tenant_id = '{$tenant_id}'";
        }

        $save = $this->conn->query($sql);
        $keyId = empty($id) ? (int)$this->conn->insert_id : (int)$id;
        if ($save) {
            // The key and secret are never written to the log.
            $scope = $permissions === '*' ? 'full access' : (substr_count($permissions, ',') + 1) . ' permission(s)';
            $this->settings->log_audit(empty($id) ? 'Created API Key' : 'Updated API Key', 'API & Integrations', "API key '" . ($post['name'] ?? '') . "' (#{$keyId}): {$scope}, " . ($status ? 'active' : 'disabled') . '.');
            $resp['status'] = 'success';
            $resp['msg'] = empty($id) ? " API Key generated successfully." : " API Key updated successfully.";
            if (empty($id)) {
                $resp['api_key'] = $newKey['key']; // the only time the key is ever visible
            }
            $this->settings->set_flashdata('success', $resp['msg']);
        } else {
            $resp['status'] = 'failed';
            $resp['msg'] = "An error occurred while saving API Key.";
            \App\Support\Db::log($this->conn);
        }

        return json_encode($resp);
    }

    public function deleteApiKey(int $id): string
    {
        $tenant_id = $this->settings->active_tenant_id();

        $was = $this->conn->query("SELECT name FROM `api_keys` WHERE id = '{$id}' AND tenant_id = '{$tenant_id}'")->fetch_assoc() ?: [];
        $del = $this->conn->query("DELETE FROM `api_keys` WHERE id = '{$id}' AND tenant_id = '{$tenant_id}'");
        if ($del) {
            $this->settings->log_audit('Deleted API Key', 'API & Integrations', "Revoked and deleted API key '" . ($was['name'] ?? '') . "' (#{$id}).");
            $resp['status'] = 'success';
            $this->settings->set_flashdata('success', " API Key revoked and deleted successfully.");
        } else {
            $resp['status'] = 'failed';
            \App\Support\Db::log($this->conn);
        }
        return json_encode($resp);
    }

    private function auditRole(bool $created, int $id, array $before, string $name, string $permissions, int $status): void
    {
        if ($created) {
            $this->settings->log_audit('Created Role', 'User Management', "Created role '{$name}' (#{$id}) with " . ($permissions === '' ? 0 : substr_count($permissions, ',') + 1) . ' permission(s).');
            return;
        }
        $perm = \App\Support\AuditDiff::listChanges((string)($before['permissions'] ?? ''), $permissions);
        $other = \App\Support\AuditDiff::changes($before, ['name' => $name, 'status' => $status], ['name', 'status']);
        $this->settings->log_audit('Updated Role', 'User Management', "Updated role '{$name}' (#{$id}): {$perm}. Other: {$other}.");
    }
}
