<?php

declare(strict_types=1);

namespace App\Services;

use mysqli;
use SystemSettings;

class TenantService
{
    /** Company Profile: the active tenant edits its own identity and logo. */
    public function saveProfile(array $post, array $files): string
    {
        $t = (int)$this->settings->active_tenant_id();
        foreach (['name', 'email', 'phone', 'address', 'tin', 'vat_no', 'website', 'bank_details', 'request_link_url', 'request_link_secret', 'request_link_label', 'remove_logo'] as $k) {
            if (isset($post[$k]) && !is_scalar($post[$k])) {
                return json_encode(['status' => 'failed', 'msg' => 'Some of the details are not in a valid form. Check them and try again.']);
            }
        }
        $name = trim((string)($post['name'] ?? ''));
        $email = strtolower(trim((string)($post['email'] ?? '')));
        $phone = trim((string)($post['phone'] ?? ''));
        $address = trim((string)($post['address'] ?? ''));
        $tin = trim((string)($post['tin'] ?? ''));
        $vat_no = trim((string)($post['vat_no'] ?? ''));
        $website = trim((string)($post['website'] ?? ''));
        $bank = trim((string)($post['bank_details'] ?? ''));
        foreach (['company name' => [$name, 255], 'email address' => [$email, 150], 'phone number' => [$phone, 50], 'address' => [$address, 1000], 'TIN' => [$tin, 50], 'VAT number' => [$vat_no, 50], 'website address' => [$website, 190], 'bank details' => [$bank, 600], 'request page label' => [trim((string)($post['request_link_label'] ?? '')), 60], 'request page secret' => [trim((string)($post['request_link_secret'] ?? '')), 190]] as $label => [$v, $max]) {
            if (mb_strlen($v) > $max) {
                return json_encode(['status' => 'failed', 'msg' => "The {$label} can be at most {$max} characters."]);
            }
        }
        if ($website !== '' && !preg_match('#^https?://#i', $website)) {
            $website = 'https://' . $website;
        }
        if ($website !== '' && !filter_var($website, \FILTER_VALIDATE_URL)) {
            return json_encode(['status' => 'failed', 'msg' => 'The website address is not valid.']);
        }
        $ap_sql = '';
        if (array_key_exists('request_link_url', $post)) {
            $rlUrl = trim((string)$post['request_link_url']);
            if ($rlUrl !== '' && (!preg_match('#^https?://#i', $rlUrl) || !filter_var($rlUrl, \FILTER_VALIDATE_URL))) {
                return json_encode(['status' => 'failed', 'msg' => 'The request page address must be a web address starting with http:// or https://.']);
            }
            $this->conn->query("ALTER TABLE `tenants` ADD COLUMN IF NOT EXISTS `request_link_url` varchar(190) DEFAULT NULL, ADD COLUMN IF NOT EXISTS `request_link_secret` varchar(190) DEFAULT NULL, ADD COLUMN IF NOT EXISTS `request_link_label` varchar(60) DEFAULT NULL");
            $ap_sql = ", `request_link_url` = " . ($rlUrl === '' ? 'NULL' : "'" . $this->conn->real_escape_string(mb_substr($rlUrl, 0, 190)) . "'");
            $rlSecret = trim((string)($post['request_link_secret'] ?? ''));
            $rlLabel = mb_substr(trim((string)($post['request_link_label'] ?? '')), 0, 60);
            if ($rlUrl === '') {
                $ap_sql .= ", `request_link_secret` = NULL, `request_link_label` = NULL"; // turning the link off forgets the secret too
            } else {
                if ($rlSecret !== '') { // an empty box keeps the saved secret
                    $ap_sql .= ", `request_link_secret` = '" . $this->conn->real_escape_string(mb_substr($rlSecret, 0, 190)) . "'";
                }
                $ap_sql .= ", `request_link_label` = " . ($rlLabel === '' ? 'NULL' : "'" . $this->conn->real_escape_string($rlLabel) . "'");
            }
        }
        if ($name === '') {
            return json_encode(['status' => 'failed', 'msg' => 'The company name is required.']);
        }
        if ($email !== '' && !filter_var($email, \FILTER_VALIDATE_EMAIL)) {
            return json_encode(['status' => 'failed', 'msg' => 'The company email address is not valid.']);
        }

        $logo_sql = '';
        if (!empty($files['logo']['tmp_name'])) {
            if ((int)$files['logo']['size'] > 2 * 1024 * 1024) {
                return json_encode(['status' => 'failed', 'msg' => 'The logo must be 2 MB or smaller.']);
            }
            $info = @getimagesize($files['logo']['tmp_name']);
            $ext = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'][$info['mime'] ?? ''] ?? null;
            if ($ext === null) {
                return json_encode(['status' => 'failed', 'msg' => 'The logo must be a PNG, JPG or WebP image.']);
            }
            $rel = 'uploads/tenant_logo_' . $t . '.' . $ext;
            foreach (['png', 'jpg', 'webp'] as $old) { // one logo per company
                if ($old !== $ext) { @unlink(base_app . 'uploads/tenant_logo_' . $t . '.' . $old); }
            }
            if (!@move_uploaded_file($files['logo']['tmp_name'], base_app . $rel)) {
                return json_encode(['status' => 'failed', 'msg' => 'The logo could not be stored. Check that the uploads folder is writable.']);
            }
            $logo_sql = ", `logo` = '" . $this->conn->real_escape_string($rel) . "'";
        } elseif (!empty($post['remove_logo'])) {
            $cur = $this->conn->query("SELECT logo FROM `tenants` WHERE id = '{$t}'")->fetch_assoc()['logo'] ?? '';
            if ($cur) { @unlink(base_app . $cur); }
            $logo_sql = ", `logo` = NULL";
        }

        $ok = $this->conn->query("UPDATE `tenants` SET
            `name` = '" . $this->conn->real_escape_string($name) . "',
            `email` = '" . $this->conn->real_escape_string($email) . "',
            `phone` = '" . $this->conn->real_escape_string($phone) . "',
            `address` = '" . $this->conn->real_escape_string($address) . "',
            `tin` = '" . $this->conn->real_escape_string($tin) . "',
            `vat_no` = '" . $this->conn->real_escape_string($vat_no) . "',
            `website` = '" . $this->conn->real_escape_string($website) . "',
            `bank_details` = '" . $this->conn->real_escape_string($bank) . "'
            {$logo_sql}{$ap_sql}
            WHERE id = '{$t}'");
        if (!$ok) {
            return \App\Support\Db::fail($this->conn, 'The company profile could not be saved.');
        }
        $this->settings->log_audit('Updated Company Profile', 'Settings', "Company profile updated: {$name}" . ($logo_sql !== '' ? ' (logo changed)' : '') . '.');
        return json_encode(['status' => 'success', 'msg' => 'Company profile saved. Your documents now carry it.']);
    }

    public function __construct(
        private readonly mysqli $conn,
        private readonly SystemSettings $settings
    ) {}

    public function saveTenant(array $post): string
    {
        if (!$this->settings->is_super_admin()) {
            return json_encode(['status' => 'failed', 'msg' => 'Only the developer can manage tenants.']);
        }
        $fail = fn(string $m) => json_encode(['status' => 'failed', 'msg' => $m]);
        foreach (['id', 'status', 'modules_submitted', 'owner_submitted', 'is_platform_owner'] as $k) {
            if (isset($post[$k]) && !is_scalar($post[$k])) {
                return $fail('Check the company details and try again.');
            }
        }
        $tid0 = intval($post['id'] ?? 0);
        foreach (['tenant_code', 'name', 'email', 'phone', 'address'] as $k) {
            if (isset($post[$k])) {
                if (!is_scalar($post[$k])) {
                    return $fail('Check the company details and try again.');
                }
                $post[$k] = trim((string)$post[$k]);
            }
        }
        if ($tid0 === 0 || array_key_exists('name', $post)) {
            if (trim((string)($post['name'] ?? '')) === '' || mb_strlen((string)$post['name']) > 150) {
                return $fail('Enter the company name (up to 150 characters).');
            }
        }
        if ($tid0 === 0 || array_key_exists('tenant_code', $post)) {
            if (preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{1,29}$/', (string)($post['tenant_code'] ?? '')) !== 1) {
                return $fail('The tenant code must be 2 to 30 letters, numbers, dots, dashes or underscores, with no spaces.');
            }
        }
        if (!empty($post['email']) && !filter_var($post['email'], FILTER_VALIDATE_EMAIL)) {
            return $fail('Enter a valid company email address, or leave it blank.');
        }
        if (isset($post['email']) && mb_strlen((string)$post['email']) > 150) {
            return $fail('The company email can be up to 150 characters.');
        }
        if (isset($post['address']) && mb_strlen((string)$post['address']) > 1000) {
            return $fail('The address can be up to 1000 characters.');
        }
        if (isset($post['phone']) && mb_strlen((string)$post['phone']) > 50) {
            return $fail('The phone number can be up to 50 characters.');
        }
        if (array_key_exists('status', $post) && !in_array((string)$post['status'], ['0', '1'], true)) {
            return $fail('Choose Active or Inactive.');
        }
        if ($tid0 > 0 && $this->conn->query("SELECT 1 FROM `tenants` WHERE id = '{$tid0}' AND delete_flag = 0")->num_rows === 0) {
            return $fail('That company was not found.');
        }
        // Whitelist columns (never trust arbitrary POST keys as column names).
        $cols = ['tenant_code', 'name', 'email', 'phone', 'address', 'status'];
        $dataStr = "";
        foreach ($cols as $k) {
            if (!array_key_exists($k, $post)) continue;
            $v = $this->conn->real_escape_string((string)$post[$k]);
            $dataStr .= ($dataStr !== "" ? "," : "") . " `{$k}`='{$v}' ";
        }
        // Module assignment: only touched when the form submitted it.
        if (isset($post['modules_submitted'])) {
            $mods = $this->conn->real_escape_string(implode(',', \App\Support\Permissions::sanitizeTenantModules($post['modules'] ?? [])));
            $dataStr .= ($dataStr !== "" ? "," : "") . " `modules`='{$mods}' ";
        }
        $tenant_code = $post['tenant_code'] ?? '';
        $id = intval($post['id'] ?? 0);
        // A new company always gets its own administrator (a Staff User with the Company Administrator role,
        // never the developer tier). Checked before anything is created so a mistake leaves nothing half-made.
        if (empty($id) && ($problem = CompanyAdminService::problem($this->conn, $post)) !== null) {
            return json_encode(['status' => 'failed', 'msg' => $problem]);
        }
        if (empty($id)) {
            $sql = "INSERT INTO `tenants` set {$dataStr} ";
        } else {
            $sql = "UPDATE `tenants` set {$dataStr} where id = '{$id}' ";
        }
        $before = $id > 0 ? ($this->conn->query("SELECT * FROM `tenants` WHERE id = '{$id}'")->fetch_assoc() ?: []) : [];
        $tenantCode = $this->conn->real_escape_string((string)$tenant_code);
        $check = $this->conn->query("SELECT * FROM `tenants` where LOWER(TRIM(`tenant_code`)) = LOWER('{$tenantCode}') and delete_flag = 0 " . ($id > 0 ? " and id != '{$id}'" : ""))->num_rows;
        if ($check > 0) {
            $resp['status'] = 'failed';
            $resp['msg'] = " Tenant Code already exists.";
        } else {
            $save = $this->conn->query($sql);
            if ($save) {
                $tid = empty($id) ? (int)$this->conn->insert_id : $id;
                if (empty($id)) {
                    ChartProvisioner::provision($this->conn, $tid);
                    \App\Support\RoleTemplates::provisionDefaults($this->conn, $tid);
                    $adminId = CompanyAdminService::create($this->conn, $tid, $post);
                    $this->settings->log_audit('Created Company Administrator', 'Tenants', "Created administrator '" . trim((string)($post['admin_username'] ?? '')) . "' (#{$adminId}) for company #{$tid}.");
                }
                if (empty($id)) {
                    $this->settings->log_audit('Created Tenant', 'Tenants', "Created company '" . ($post['name'] ?? '') . "' (" . ($post['tenant_code'] ?? '') . ", #{$tid}).");
                } else {
                    $diff = \App\Support\AuditDiff::changes($before, $post, ['tenant_code', 'name', 'email', 'phone', 'address', 'status']);
                    $mods = isset($post['modules_submitted']) ? '; ' . \App\Support\AuditDiff::listChanges((string)($before['modules'] ?? ''), implode(',', \App\Support\Permissions::sanitizeTenantModules($post['modules'] ?? []))) . ' (modules)' : '';
                    $this->settings->log_audit('Updated Tenant', 'Tenants', "Updated company '" . ($before['name'] ?? '') . "' (#{$tid}): {$diff}{$mods}.");
                }
                if (isset($post['owner_submitted'])) {
                    // Exactly one company bills the others.
                    $okOwner = PlatformBillingService::ensureSchema($this->conn) && $this->conn->query(empty($post['is_platform_owner'])
                        ? "UPDATE `tenants` SET `is_platform_owner` = 0 WHERE id = {$tid}"
                        : "UPDATE `tenants` SET `is_platform_owner` = (id = {$tid})");
                    if (!$okOwner) {
                        return json_encode(['status' => 'failed', 'msg' => 'Saved, but the billing setting could not be stored: the database needs the latest update. Run php bin/migrate.php on the server, then tick it again.']);
                    }
                }
                $resp['status'] = 'success';
                $resp['tenant_id'] = $tid;
                $resp['msg'] = empty($id) ? " Tenant added successfully." : " Tenant details updated successfully.";
            } else {
                $resp['status'] = 'failed';
                $resp['msg'] = "An error occurred.";
                \App\Support\Db::log($this->conn);
            }
        }
        if ($resp['status'] === 'success') {
            $this->settings->set_flashdata('success', $resp['msg']);
        }
        return json_encode($resp);
    }

    public function deleteTenant(int $id): string
    {
        $was = $this->conn->query("SELECT name, tenant_code FROM `tenants` WHERE id = '{$id}'")->fetch_assoc() ?: [];
        if (!$was) {
            return json_encode(['status' => 'failed', 'msg' => 'That company was not found.']);
        }
        $del = $this->conn->query("UPDATE `tenants` set delete_flag = 1 where id = '{$id}'");
        if ($del) {
            $this->settings->log_audit('Deleted Tenant', 'Tenants', "Deleted company '" . ($was['name'] ?? '') . "' (" . ($was['tenant_code'] ?? '') . ", #{$id}).");
            $resp['status'] = 'success';
            $this->settings->set_flashdata('success', " Tenant deleted successfully.");
        } else {
            $resp['status'] = 'failed';
            \App\Support\Db::log($this->conn);
        }
        return json_encode($resp);
    }
}
