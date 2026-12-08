<?php

declare(strict_types=1);

namespace App\Services;

/** Contracts and proposal signatures. Moved verbatim out of Master. */
class ContractService
{
    private \mysqli $conn;
    private \SystemSettings $settings;
    private \App\Core\Container $container;

    public function __construct(\mysqli $conn, \SystemSettings $settings)
    {
        $this->conn = $conn;
        $this->settings = $settings;
        $this->container = \App\Core\Container::getInstance();
    }

    public function save_contract()
    {
        $tenant_id = $this->settings->active_tenant_id();
        $title = $_POST['title'] ?? null;
        $party_id = $_POST['party_id'] ?? null;
        $amount = $_POST['amount'] ?? null;
        $id = $_POST['id'] ?? null;
        $billing_frequency = $_POST['billing_frequency'] ?? null;
        $start_date = $_POST['start_date'] ?? null;
        $end_date = $_POST['end_date'] ?? null;
        $status = $_POST['status'] ?? null;
        $notes = $_POST['notes'] ?? null;
        $tax_rate = $_POST['tax_rate'] ?? null;
        $tax_type = $_POST['tax_type'] ?? null;

        $fail = fn(string $m) => json_encode(['status' => 'failed', 'msg' => $m]);
        $title = trim((string)(is_scalar($title) ? $title : ''));
        $amountText = trim((string)(is_scalar($amount) ? $amount : ''));
        $partyInt = (int)(is_scalar($party_id) ? $party_id : 0);
        if ($title === '' || $partyInt <= 0 || $amountText === '') {
            return $fail('Title, Customer, and Amount are required.');
        }
        if (mb_strlen($title) > 250) {
            return $fail('The title can be up to 250 characters.');
        }
        if (preg_match('/^(\d+\.?\d*|\.\d+)$/', $amountText) !== 1 || round((float)$amountText, 2) <= 0) {
            return $fail('The amount must be a number above zero.');
        }
        $tid = (int)$tenant_id;
        $pq = $this->conn->prepare("SELECT 1 FROM `party_list` WHERE id = ? AND tenant_id = ? AND delete_flag = 0");
        $pq->bind_param('ii', $partyInt, $tid);
        $pq->execute();
        if ($pq->get_result()->num_rows === 0) {
            return $fail('That customer was not found.');
        }
        $realDate = fn(string $d) => preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $d, $m) === 1 && checkdate((int)$m[2], (int)$m[3], (int)$m[1]);
        $start_date = trim((string)(is_scalar($start_date) ? $start_date : ''));
        $end_date = trim((string)(is_scalar($end_date) ? $end_date : ''));
        if (!$realDate($start_date)) {
            return $fail('Enter a real start date.');
        }
        if ($end_date !== '' && (!$realDate($end_date) || $end_date < $start_date)) {
            return $fail('Enter a real end date that is not before the start date.');
        }
        $billing_frequency = is_scalar($billing_frequency) && $billing_frequency !== '' ? (string)$billing_frequency : 'monthly';
        if (!in_array($billing_frequency, ['monthly', 'quarterly', 'annual'], true)) {
            return $fail('Choose a billing frequency from the list.');
        }
        $status = is_scalar($status) && $status !== '' ? (string)$status : 'active';
        if (!in_array($status, ['draft', 'active', 'expired', 'cancelled'], true)) {
            return $fail('Choose a status from the list.');
        }
        $taxText = trim((string)(is_scalar($tax_rate) ? $tax_rate : ''));
        if ($taxText !== '' && (preg_match('/^(\d+\.?\d*|\.\d+)$/', $taxText) !== 1 || (float)$taxText > 100)) {
            return $fail('The tax rate must be a number from 0 to 100.');
        }
        $taxVal = $taxText === '' ? 0.0 : (float)$taxText;
        $amountVal = round((float)$amountText, 2);
        $notes = mb_substr(trim((string)(is_scalar($notes) ? $notes : '')), 0, 2000);

        $target_id = !empty($id) ? intval($id) : 0;
        if ($target_id > 0) {
            $ex = $this->conn->prepare("SELECT 1 FROM `contracts` WHERE id = ? AND tenant_id = ?");
            $ex->bind_param('ii', $target_id, $tid);
            $ex->execute();
            if ($ex->get_result()->num_rows === 0) {
                return $fail('Contract not found.');
            }
        }
        $e = fn(string $v) => $this->conn->real_escape_string($v);
        $common = ", `party_id` = '{$partyInt}' "
            . ", `billing_frequency` = '{$e($billing_frequency)}' "
            . ", `amount` = '{$amountVal}' "
            . ", `start_date` = '{$e($start_date)}' "
            . ", `end_date` = " . ($end_date !== '' ? "'{$e($end_date)}'" : 'NULL') . " "
            . ", `status` = '{$e($status)}' "
            . ", `notes` = '{$e($notes)}' "
            . ", `tax_rate` = '{$taxVal}' "
            . ", `tax_type` = '" . (in_array($tax_type ?? '', ['exclusive', 'inclusive'], true) ? $tax_type : 'exclusive') . "' ";
        if ($target_id <= 0) {
            $c_no = \App\Services\SequenceService::documentNo($this->conn, $tid, 'contracts', 'contract_no', 'CTR-' . date('Ym') . '-', 'contract-' . date('Ym'));
            $data = " `tenant_id` = '{$tid}', `contract_no` = '{$e($c_no)}', `title` = '{$e($title)}' " . $common;
            $save = $this->conn->query("INSERT INTO `contracts` SET {$data}");
            if ($save) {
                $contract_id = $this->conn->insert_id;
                $this->settings->log_audit("Created Contract", "Contracts", "Contract #{$c_no}: {$title}");
                return json_encode(['status' => 'success', 'id' => $contract_id, 'msg' => 'Contract created successfully.']);
            }
        } else {
            $data = " `title` = '{$e($title)}' " . $common;
            $save = $this->conn->query("UPDATE `contracts` SET {$data} WHERE id = '{$target_id}' AND tenant_id = '{$tid}'");
            if ($save) {
                return json_encode(['status' => 'success', 'id' => $target_id, 'msg' => 'Contract updated successfully.']);
            }
        }
        return \App\Support\Db::fail($this->conn, 'Failed to save contract.');
    }

    /* Dolibarr Inspired Warehouse Methods */

    public function save_proposal_signature()
    {
        $sales_order_id = $_POST['sales_order_id'] ?? null;
        $signer_name = $_POST['signer_name'] ?? null;
        $signer_email = $_POST['signer_email'] ?? null;
        $signature_data = $_POST['signature_data'] ?? null;
        $so_id = intval($sales_order_id ?? 0);
        $given_token = (string)($_POST['sign_token'] ?? '');

        if ($so_id <= 0 || empty($signer_name) || empty($signer_email) || empty($signature_data)) {
            return json_encode(['status' => 'failed', 'msg' => 'Signer Name, Email, and Signature drawing are required.']);
        }
        $signer_name = trim((string)$signer_name);
        $signer_email = trim((string)$signer_email);
        if (mb_strlen($signer_name) > 150 || !filter_var($signer_email, FILTER_VALIDATE_EMAIL) || strlen($signer_email) > 150) {
            return json_encode(['status' => 'failed', 'msg' => 'Please enter your name and a valid email address.']);
        }
        if (!\App\Support\ProposalLink::validSignatureImage((string)$signature_data)) {
            return json_encode(['status' => 'failed', 'msg' => 'The signature drawing is not valid. Please draw your signature again.']);
        }

        // The quote itself decides the company, and only an open, current, unexpired quote can be accepted.
        $quoteRow = $this->conn->query("SELECT tenant_id, status, type, valid_until, sign_token FROM `sales_order_list` WHERE id = '{$so_id}'")->fetch_assoc();
        if (!$quoteRow || !\App\Support\ProposalLink::matches($quoteRow['sign_token'] ?? null, $given_token)
            || !\App\Services\QuotationService::isQuote((string)$quoteRow['type'])) {
            return json_encode(['status' => 'failed', 'msg' => 'This proposal could not be found.']);
        }
        $t_id = (int)$quoteRow['tenant_id'];
        if ($quoteRow['status'] === 'confirmed' || $quoteRow['status'] === 'converted_to_invoice') {
            return json_encode(['status' => 'failed', 'msg' => 'This proposal has already been accepted.']);
        }
        if ($problem = \App\Services\QuotationService::acceptProblem($quoteRow, date('Y-m-d'))) {
            return json_encode(['status' => 'failed', 'msg' => $problem]);
        }

        $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
        $s_name = $this->conn->real_escape_string($signer_name);
        $s_email = $this->conn->real_escape_string($signer_email);
        $sig_data = $this->conn->real_escape_string($signature_data);

        $save = $this->conn->query("
            INSERT INTO `proposal_signatures`
            (`tenant_id`, `sales_order_id`, `signer_name`, `signer_email`, `signature_data`, `ip_address`, `status`)
            VALUES ('{$t_id}', '{$so_id}', '{$s_name}', '{$s_email}', '{$sig_data}', '{$ip}', 'accepted')
        ");

        if ($save) {
            // Update sales order status to confirmed
            $this->conn->query("UPDATE `sales_order_list` SET `status` = 'confirmed' WHERE id = '{$so_id}'");
            $this->settings->log_audit("Signed Commercial Proposal", "Customer Portal", "Quote ID #{$so_id} signed by {$signer_name}");
            return json_encode(['status' => 'success', 'msg' => 'Proposal signed and confirmed successfully.']);
        }
        return \App\Support\Db::fail($this->conn, 'Failed to save digital signature.');
    }

    /**
     * Staff action: the customer-facing signing link for one of this company's quotes. The secret token is
     * created the first time and reused afterwards, so a link already sent keeps working.
     */
    public function get_proposal_link()
    {
        $id = (int)($_POST['id'] ?? 0);
        $tenant_id = (int)$this->settings->active_tenant_id();
        $row = $this->conn->query("SELECT type, sign_token FROM `sales_order_list` WHERE id = {$id} AND tenant_id = '{$tenant_id}'")->fetch_assoc();
        if (!$row || !\App\Services\QuotationService::isQuote((string)$row['type'])) {
            return json_encode(['status' => 'failed', 'msg' => 'Quote not found.']);
        }
        $token = (string)($row['sign_token'] ?? '');
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
            $token = \App\Support\ProposalLink::newToken();
            $this->conn->query("UPDATE `sales_order_list` SET `sign_token` = '{$token}' WHERE id = {$id} AND tenant_id = '{$tenant_id}'");
        }
        return json_encode(['status' => 'success', 'url' => base_url . 'portal/proposal_sign.php?id=' . $id . '&t=' . $token]);
    }

    /* Dolibarr Inspired Helpdesk Ticket Methods */

}
