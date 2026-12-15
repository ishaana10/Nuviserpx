<?php

declare(strict_types=1);

namespace App\Services;

/** Fixed assets: create/update and delete. Moved verbatim out of Master. */
class FixedAssetService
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

    private static function realDate(string $d): bool
    {
        return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $d, $m) === 1 && checkdate((int)$m[2], (int)$m[3], (int)$m[1]);
    }

    private function failed(string $msg): string
    {
        return json_encode(['status' => 'failed', 'msg' => $msg]);
    }

    /**
     * Create or update an asset from the posted form (or $post). A disposed status can only come from a disposal.
     */
    public function save_asset(?array $post = null)
    {
        $post ??= $_POST;
        $tenant_id = (int)$this->settings->active_tenant_id();
        $user_id = (int)$this->settings->userdata('id');

        foreach (['id', 'asset_name', 'asset_number', 'purchase_date', 'purchase_price', 'asset_type', 'warranty_expiry', 'serial_number', 'description',
            'dep_start_date', 'dep_method', 'averaging_method', 'dep_calc_by', 'dep_rate', 'effective_life_years', 'cost_limit', 'residual_value', 'status'] as $k) {
            if (isset($post[$k]) && !is_scalar($post[$k])) {
                return $this->failed('Some of the details are not in a valid form. Check them and try again.');
            }
        }
        $asset_name = trim((string)($post['asset_name'] ?? ''));
        $asset_number = trim((string)($post['asset_number'] ?? ''));
        $idRaw = trim((string)($post['id'] ?? ''));
        $purchase_date = trim((string)($post['purchase_date'] ?? ''));
        $asset_type = trim((string)($post['asset_type'] ?? ''));
        $warranty_expiry = trim((string)($post['warranty_expiry'] ?? ''));
        $serial_number = trim((string)($post['serial_number'] ?? ''));
        $description = trim((string)($post['description'] ?? ''));
        $dep_start_date = trim((string)($post['dep_start_date'] ?? ''));
        $dep_method = trim((string)($post['dep_method'] ?? ''));
        $averaging_method = trim((string)($post['averaging_method'] ?? ''));
        $dep_calc_by = trim((string)($post['dep_calc_by'] ?? '')) ?: 'rate';
        $status = trim((string)($post['status'] ?? '')) ?: 'draft';

        if ($asset_name === '' || $asset_number === '') {
            return $this->failed('Asset Name and Asset Number are required.');
        }
        if ($idRaw !== '' && $idRaw !== '0' && !ctype_digit($idRaw)) {
            return $this->failed('Asset not found.');
        }
        if (mb_strlen($asset_name) > 250) return $this->failed('The asset name can be at most 250 characters.');
        if (mb_strlen($asset_number) > 50) return $this->failed('The asset number can be at most 50 characters.');
        if (mb_strlen($serial_number) > 100) return $this->failed('The serial number can be at most 100 characters.');
        if (mb_strlen($asset_type) > 100) return $this->failed('The asset type can be at most 100 characters.');
        if (mb_strlen($description) > 5000) return $this->failed('The description can be at most 5000 characters.');
        foreach (['purchase date' => $purchase_date, 'warranty expiry' => $warranty_expiry, 'depreciation start date' => $dep_start_date] as $label => $d) {
            if ($d !== '' && !self::realDate($d)) return $this->failed("The {$label} is not a real date.");
        }
        if ($purchase_date !== '' && $dep_start_date !== '' && $dep_start_date < $purchase_date) {
            return $this->failed('Depreciation cannot start before the asset was bought.');
        }
        if (!in_array($dep_method, ['', 'Straight Line', 'Diminishing Value', 'Full Depreciation', 'No Depreciation'], true)) {
            return $this->failed('Choose one of the listed depreciation methods.');
        }
        if (!in_array($averaging_method, ['', 'Full Month', 'Actual Days'], true)) {
            return $this->failed('Choose one of the listed averaging methods.');
        }
        if (!in_array($dep_calc_by, ['rate', 'effective_life'], true)) {
            return $this->failed('Calculate depreciation by a rate or by effective life.');
        }
        if (!in_array($status, ['draft', 'registered'], true)) {
            return $this->failed('An asset is saved as a draft or registered. Use Dispose to dispose of it.');
        }
        $num = [];
        foreach (['purchase_price' => ['purchase price', 9999999999.99], 'dep_rate' => ['depreciation rate', 100.0], 'effective_life_years' => ['effective life', 999.99],
            'cost_limit' => ['cost limit', 9999999999.99], 'residual_value' => ['residual value', 9999999999.99]] as $k => [$label, $max]) {
            $v = trim((string)($post[$k] ?? ''));
            if ($v === '') { $num[$k] = 0.0; continue; }
            if (!preg_match('/^(\d+\.?\d*|\.\d+)$/', $v) || (float)$v > $max) {
                return $this->failed("The {$label} must be a plain number from 0 up to " . number_format($max, 2) . '.');
            }
            $num[$k] = round((float)$v, 2);
        }
        if ($num['residual_value'] > $num['purchase_price']) {
            return $this->failed('The residual value cannot be more than the purchase price.');
        }

        $target_id = (int)$idRaw;
        if ($target_id > 0) {
            $cur = $this->conn->prepare("SELECT status FROM `fixed_assets` WHERE id = ? AND tenant_id = ?");
            $cur->bind_param('ii', $target_id, $tenant_id);
            $cur->execute();
            $cr = $cur->get_result()->fetch_assoc();
            if (!$cr) {
                return $this->failed('Asset not found.');
            }
            if ($cr['status'] === 'disposed') {
                return $this->failed('A disposed asset cannot be changed.');
            }
        }
        $chk = $this->conn->prepare("SELECT id FROM `fixed_assets` WHERE tenant_id = ? AND asset_number = ? AND id != ?");
        $chk->bind_param('isi', $tenant_id, $asset_number, $target_id);
        $chk->execute();
        if ($chk->get_result()->num_rows > 0) {
            return $this->failed('Asset Number already exists for this tenant.');
        }

        $attachment = null;
        if (isset($_FILES['attachment']) && $_FILES['attachment']['tmp_name'] != '') {
            $allowed_exts = ['pdf', 'jpg', 'jpeg', 'png', 'doc', 'docx', 'xls', 'xlsx', 'csv', 'zip', 'txt'];
            if ($problem = \App\Support\PrivateFile::problem($_FILES['attachment'], $allowed_exts)) {
                return $this->failed($problem);
            }
            $attachment = \App\Support\PrivateFile::store($_FILES['attachment'], 'assets', 'asset', $tenant_id);
        }

        $pd = $purchase_date !== '' ? $purchase_date : null;
        $we = $warranty_expiry !== '' ? $warranty_expiry : null;
        $ds = $dep_start_date !== '' ? $dep_start_date : null;
        $price = number_format($num['purchase_price'], 2, '.', '');
        $rate = number_format($num['dep_rate'], 2, '.', '');
        $life = number_format($num['effective_life_years'], 2, '.', '');
        $limit = number_format($num['cost_limit'], 2, '.', '');
        $resid = number_format($num['residual_value'], 2, '.', '');
        if ($target_id <= 0) {
            $st = $this->conn->prepare("INSERT INTO `fixed_assets` (tenant_id, asset_number, asset_name, purchase_date, purchase_price, asset_type, warranty_expiry, serial_number, description,
                dep_start_date, dep_method, averaging_method, dep_calc_by, dep_rate, effective_life_years, cost_limit, residual_value, status, created_by)
                VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
            $st->bind_param('isssssssssssssssssi', $tenant_id, $asset_number, $asset_name, $pd, $price, $asset_type, $we, $serial_number, $description,
                $ds, $dep_method, $averaging_method, $dep_calc_by, $rate, $life, $limit, $resid, $status, $user_id);
        } else {
            $st = $this->conn->prepare("UPDATE `fixed_assets` SET asset_number = ?, asset_name = ?, purchase_date = ?, purchase_price = ?, asset_type = ?, warranty_expiry = ?, serial_number = ?, description = ?,
                dep_start_date = ?, dep_method = ?, averaging_method = ?, dep_calc_by = ?, dep_rate = ?, effective_life_years = ?, cost_limit = ?, residual_value = ?, status = ?, created_by = ?
                WHERE id = ? AND tenant_id = ?");
            $st->bind_param('sssssssssssssssssiii', $asset_number, $asset_name, $pd, $price, $asset_type, $we, $serial_number, $description,
                $ds, $dep_method, $averaging_method, $dep_calc_by, $rate, $life, $limit, $resid, $status, $user_id, $target_id, $tenant_id);
        }
        $save = $st->execute();
        $asset_id = $target_id > 0 ? $target_id : (int)$this->conn->insert_id;
        if ($save && $attachment !== null) {
            $at = $this->conn->prepare("UPDATE `fixed_assets` SET attachment_path = ? WHERE id = ? AND tenant_id = ?");
            $at->bind_param('sii', $attachment, $asset_id, $tenant_id);
            $at->execute();
        }

        if ($save) {
            $this->settings->log_audit($target_id <= 0 ? "Created Asset" : "Updated Asset", "Fixed Assets", "Asset #{$asset_number}: {$asset_name}");
            return json_encode(['status' => 'success', 'id' => $asset_id, 'msg' => 'Fixed asset saved successfully.']);
        }
        return \App\Support\Db::fail($this->conn, 'Failed to save fixed asset.');
    }

    public function delete_asset(?array $post = null)
    {
        $post ??= $_POST;
        $tenant_id = (int)$this->settings->active_tenant_id();
        $id = \App\Support\Input::int($post['id'] ?? 0);

        // An asset with depreciation or a disposal in the ledger stays on record.
        $hist = $this->conn->query("SELECT (SELECT COUNT(*) FROM asset_depreciation WHERE asset_id = {$id} AND tenant_id = {$tenant_id}) d, (SELECT status FROM fixed_assets WHERE id = {$id} AND tenant_id = {$tenant_id}) s");
        $h = $hist ? $hist->fetch_assoc() : null;
        if (!$h || $h['s'] === null) {
            return json_encode(['status' => 'failed', 'msg' => 'Asset not found.']);
        }
        if ((int)$h['d'] > 0 || $h['s'] === 'disposed') {
            return json_encode(['status' => 'failed', 'msg' => 'This asset has depreciation or a disposal posted to the ledger, so it cannot be deleted.']);
        }

        $del = $this->conn->query("DELETE FROM `fixed_assets` WHERE id = {$id} AND tenant_id = {$tenant_id}");
        if ($del) {
            $this->settings->log_audit("Deleted Asset", "Fixed Assets", "Asset ID #{$id}");
            return json_encode(['status' => 'success', 'msg' => 'Fixed asset deleted successfully.']);
        }
        return json_encode(['status' => 'failed', 'msg' => 'Failed to delete fixed asset.']);
    }

}
