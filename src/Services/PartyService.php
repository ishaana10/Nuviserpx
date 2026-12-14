<?php

declare(strict_types=1);

namespace App\Services;

use mysqli;
use SystemSettings;

class PartyService
{
    public function __construct(
        private readonly mysqli $conn,
        private readonly SystemSettings $settings
    ) {}

    /** Another live party of the same type and (case/space-insensitive) name in this company, or null. */
    public static function duplicateOf(\mysqli $conn, int $tenantId, string $name, string $type, int $exceptId = 0): ?array
    {
        $norm = strtolower(trim((string)preg_replace('/\s+/', ' ', $name)));
        if ($norm === '') {
            return null;
        }
        $first = explode(' ', $norm)[0];
        $like = addcslashes($first, '%_\\') . '%';
        $stmt = $conn->prepare("SELECT id, party_code, name FROM party_list WHERE tenant_id = ? AND type = ? AND delete_flag = 0 AND id <> ?
            AND LOWER(TRIM(name)) LIKE ?");
        $stmt->bind_param('isis', $tenantId, $type, $exceptId, $like);
        $stmt->execute();
        $rows = $stmt->get_result();
        while ($r = $rows->fetch_assoc()) {
            if (strtolower(trim((string)preg_replace('/\s+/', ' ', (string)$r['name']))) === $norm) {
                return ['id' => (int)$r['id'], 'party_code' => (string)$r['party_code']];
            }
        }
        return null;
    }

    public function saveParty(array $post): string
    {
        $fail = static fn (string $msg): string => json_encode(['status' => 'failed', 'msg' => $msg]);
        $credit_limit = $post['credit_limit'] ?? null;
        $payment_terms_days = $post['payment_terms_days'] ?? null;
        $tenant_id = $this->settings->active_tenant_id();

        // Fields must be text (a list such as name[]=x is refused); spaces around them do not count.
        foreach (['id', 'party_code', 'name', 'type', 'email', 'phone', 'tin', 'address', 'status'] as $k) {
            if (isset($post[$k]) && !is_string($post[$k]) && !is_int($post[$k])) {
                return $fail('Some of the details are not in a valid form. Check them and try again.');
            }
        }
        $raw = static fn (string $k): string => trim((string)($post[$k] ?? ''));
        $id_raw = $raw('id');
        if ($id_raw !== '' && $id_raw !== '0' && !ctype_digit($id_raw)) {
            return $fail('That contact could not be found.');
        }
        $editing = $id_raw !== '' && $id_raw !== '0';
        $code_raw = $raw('party_code');
        $name_raw = $raw('name');
        $type_raw = $raw('type');
        $email_raw = $raw('email');
        if ($name_raw === '') {
            return $fail('Enter the name.');
        }
        if ($editing && $code_raw === '') {
            return $fail('Enter the code.');
        }
        if ($type_raw !== '' && !in_array($type_raw, ['customer', 'vendor'], true)) {
            return $fail('Type must be Customer or Vendor.');
        }
        if ($email_raw !== '' && !filter_var($email_raw, FILTER_VALIDATE_EMAIL)) {
            return $fail('Enter a valid email address, or leave it blank.');
        }
        if (isset($post['status']) && !in_array($raw('status'), ['0', '1'], true)) {
            return $fail('Status must be Active or Inactive.');
        }
        foreach ([['Code', $code_raw, 50], ['Name', $name_raw, 250], ['Email', $email_raw, 150], ['Phone', $raw('phone'), 50], ['TIN', $raw('tin'), 50]] as [$label, $val, $max]) {
            if (mb_strlen($val) > $max) {
                return $fail("{$label} can be at most {$max} characters.");
            }
        }
        $id = $editing ? $this->conn->real_escape_string($id_raw) : '';
        if ($editing && !$this->conn->query("SELECT 1 FROM `party_list` WHERE id = '{$id}' AND tenant_id = '{$tenant_id}' AND delete_flag = 0")->num_rows) {
            return $fail('That contact could not be found.');
        }

        $party_code = $this->conn->real_escape_string($code_raw);
        $name = $this->conn->real_escape_string($name_raw);
        $type = $type_raw !== '' ? $type_raw : 'customer';
        $email = $this->conn->real_escape_string($email_raw);
        $phone = $this->conn->real_escape_string($raw('phone'));
        $tin = $this->conn->real_escape_string($raw('tin'));
        $address = $this->conn->real_escape_string($raw('address'));
        $status = isset($post['status']) ? (int)$raw('status') : 1;

        // Credit limit and payment terms (customers); empty means none.
        $limit = CreditControlService::cleanLimit($credit_limit ?? '');
        $terms = CreditControlService::cleanTerms($payment_terms_days ?? '');
        if (isset($limit['error']) || isset($terms['error'])) {
            return json_encode(['status' => 'failed', 'msg' => $limit['error'] ?? $terms['error']]);
        }
        [$whtRate, $whtErr] = BillPaymentService::cleanRate($post['wht_rate'] ?? '');
        if ($whtErr) {
            return json_encode(['status' => 'failed', 'msg' => $whtErr]);
        }
        $limitSql = $limit['value'] === null ? 'NULL' : "'" . number_format($limit['value'], 2, '.', '') . "'";
        $termsSql = $terms['value'] === null ? 'NULL' : (string)$terms['value'];

        // Quick-add from a sales or purchase form sends no code: number it automatically (CUST-YYYYMM-n for customers, VEN-n for vendors).
        if ($party_code === '' && empty($id)) {
            $isCustomer = $type === 'customer';
            $prefix = $isCustomer ? 'CUST-' . date('Ym') . '-' : 'VEN-';
            $key = $isCustomer ? 'party_code_cust-' . date('Ym') : 'party_code';
            $party_code = $this->conn->real_escape_string(SequenceService::documentNo($this->conn, (int)$tenant_id, 'party_list', 'party_code', $prefix, $key));
        }
        $check = $this->conn->query("SELECT * FROM `party_list` WHERE LOWER(TRIM(`party_code`)) = LOWER('{$party_code}') AND tenant_id = '{$tenant_id}' AND delete_flag = 0 " . (!empty($id) ? " AND id != '{$id}'" : ""))->num_rows;
        if ($check > 0) {
            return json_encode(['status' => 'failed', 'msg' => 'Party Code already exists.']);
        }

        if ($dup = self::duplicateOf($this->conn, (int)$tenant_id, stripslashes($name), stripslashes($type), (int)$id)) {
            $label = $type === 'vendor' ? 'vendor' : 'customer';
            return json_encode(['status' => 'failed', 'msg' => "A {$label} named \"" . stripslashes($name) . "\" already exists ({$dup['party_code']}). Open that one, or add a detail such as the town to tell them apart."]);
        }

        $before = !empty($id) ? ($this->conn->query("SELECT * FROM `party_list` WHERE id = '{$id}' AND tenant_id = '{$tenant_id}'")->fetch_assoc() ?: []) : [];
        if (empty($id)) {
            $sql = "INSERT INTO `party_list` SET
				`tenant_id` = '{$tenant_id}',
				`party_code` = '{$party_code}',
				`name` = '{$name}',
				`type` = '{$type}',
				`email` = '{$email}',
				`phone` = '{$phone}',
				`tin` = '{$tin}',
				`address` = '{$address}',
				`credit_limit` = {$limitSql},
				`payment_terms_days` = {$termsSql},
				`wht_rate` = '{$whtRate}',
				`status` = '{$status}'";
        } else {
            $sql = "UPDATE `party_list` SET
				`party_code` = '{$party_code}',
				`name` = '{$name}',
				`type` = '{$type}',
				`email` = '{$email}',
				`phone` = '{$phone}',
				`tin` = '{$tin}',
				`address` = '{$address}',
				`credit_limit` = {$limitSql},
				`payment_terms_days` = {$termsSql},
				`wht_rate` = '{$whtRate}',
				`status` = '{$status}'
				WHERE id = '{$id}' AND tenant_id = '{$tenant_id}'";
        }

        $save = $this->conn->query($sql);
        $savedId = empty($id) ? (int)$this->conn->insert_id : (int)$id;
        if ($save) {
            $this->auditSave(empty($id), $savedId, $before, $post);
            $resp['status'] = 'success';
            $resp['id'] = $savedId;
            $resp['party_code'] = stripslashes($party_code);
            $resp['name'] = stripslashes($name);
            $resp['type'] = stripslashes($type);
            $resp['msg'] = empty($id) ? " Party successfully created." : " Party details updated successfully.";
            $this->settings->set_flashdata('success', $resp['msg']);
        } else {
            $resp['status'] = 'failed';
            $resp['msg'] = "An error occurred while saving party.";
            \App\Support\Db::log($this->conn);
        }
        return json_encode($resp);
    }

    public function deleteParty(int $id): string
    {
        $tenant_id = $this->settings->active_tenant_id();
        $was = $this->conn->query("SELECT name, party_code, type FROM `party_list` WHERE id = '{$id}' AND tenant_id = '{$tenant_id}'")->fetch_assoc() ?: [];

        $del = $this->conn->query("UPDATE `party_list` SET `delete_flag` = 1 WHERE id = '{$id}' AND tenant_id = '{$tenant_id}'");
        if ($del) {
            $this->settings->log_audit('Deleted Party', 'Customers & Suppliers', "Deleted {$was['type']} '{$was['name']}' ({$was['party_code']}), #{$id}.");
            $resp['status'] = 'success';
            $this->settings->set_flashdata('success', " Party deleted successfully.");
        } else {
            $resp['status'] = 'failed';
            \App\Support\Db::log($this->conn);
        }
        return json_encode($resp);
    }

    private function auditSave(bool $created, int $id, array $before, array $post): void
    {
        $name = (string)($post['name'] ?? '');
        if ($created) {
            $this->settings->log_audit('Created Party', 'Customers & Suppliers', "Created " . ($post['type'] ?? 'customer') . " '{$name}' (#{$id}).");
            return;
        }
        $diff = \App\Support\AuditDiff::changes($before, $post, ['party_code', 'name', 'type', 'email', 'phone', 'tin', 'address', 'credit_limit', 'payment_terms_days', 'wht_rate', 'status']);
        $this->settings->log_audit('Updated Party', 'Customers & Suppliers', "Updated '{$name}' (#{$id}): {$diff}.");
    }
}
