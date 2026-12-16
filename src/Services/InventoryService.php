<?php

declare(strict_types=1);

namespace App\Services;

use mysqli;
use SystemSettings;

class InventoryService
{
    public function __construct(
        private readonly mysqli $conn,
        private readonly SystemSettings $settings
    ) {}

    public function saveProduct(array $post): string
    {
        $fail = static fn (string $msg): string => json_encode(['status' => 'failed', 'msg' => $msg]);
        $tenant_id = $this->settings->active_tenant_id();

        // Text fields must be text (a list such as name[]=x is refused), and spaces around them do not count.
        foreach (['id', 'product_code', 'name', 'category', 'unit', 'description', 'cost_price', 'selling_price', 'stock_quantity', 'reorder_level', 'status'] as $k) {
            if (isset($post[$k]) && !is_string($post[$k]) && !is_int($post[$k]) && !is_float($post[$k])) {
                return $fail('Some of the details are not in a valid form. Check them and try again.');
            }
        }
        $raw = static fn (string $k): string => trim((string)($post[$k] ?? ''));
        $id_raw = $raw('id');
        if ($id_raw !== '' && $id_raw !== '0' && !ctype_digit($id_raw)) {
            return $fail('That item could not be found.');
        }
        $editing = $id_raw !== '' && $id_raw !== '0';
        $code_raw = $raw('product_code');
        $name_raw = $raw('name');
        $category_raw = $raw('category');
        $unit_raw = $raw('unit');

        if ($name_raw === '') {
            return $fail('Enter the item name.');
        }
        if ($editing && $code_raw === '') {
            return $fail('Enter the product code.');
        }
        foreach ([['Product code', $code_raw, 50], ['Name', $name_raw, 250], ['Category', $category_raw, 100], ['Unit', $unit_raw, 50]] as [$label, $val, $max]) {
            if (mb_strlen($val) > $max) {
                return $fail("{$label} can be at most {$max} characters.");
            }
        }
        // Prices, stock and reorder level: plain non-negative numbers that fit the column (1e3, text and minus signs are refused).
        $num = [];
        foreach (['cost_price' => 'Cost price', 'selling_price' => 'Selling price', 'stock_quantity' => 'Stock quantity', 'reorder_level' => 'Reorder level'] as $k => $label) {
            $v = $raw($k);
            if ($v !== '' && (preg_match('/^(\d+\.?\d*|\.\d+)$/', $v) !== 1 || (float)$v > 9999999999.99)) {
                return $fail("{$label} must be a plain number of zero or more, such as 12 or 12.50.");
            }
            $num[$k] = $v === '' ? null : (float)$v;
        }
        if (isset($post['status']) && !in_array($raw('status'), ['0', '1'], true)) {
            return $fail('Status must be Active or Inactive.');
        }

        $id = $editing ? $this->conn->real_escape_string($id_raw) : '';
        if ($editing && !$this->conn->query("SELECT 1 FROM `product_list` WHERE id = '{$id}' AND tenant_id = '{$tenant_id}' AND delete_flag = 0")->num_rows) {
            return $fail('That item could not be found.');
        }

        $product_code = $this->conn->real_escape_string($code_raw);
        $name = $this->conn->real_escape_string($name_raw);
        $category = $this->conn->real_escape_string($category_raw);
        $unit = $unit_raw !== '' ? $this->conn->real_escape_string($unit_raw) : 'pcs';
        $cost_price = $num['cost_price'] ?? 0.0;
        $selling_price = $num['selling_price'] ?? 0.0;
        $stock_quantity = $num['stock_quantity'] ?? 0.0;
        $reorder_level = array_key_exists('reorder_level', $post) ? ($num['reorder_level'] ?? 0.0) : 10.0;
        $description = $this->conn->real_escape_string((string)($post['description'] ?? ''));
        $status = isset($post['status']) ? (int)$raw('status') : 1;
        $track_batches = !empty($post['track_batches']) ? 1 : 0;
        // Services and other non-stock items: a form that does not send a flag leaves it as it was (new items: stock, sold and bought).
        $flag = static fn (string $k): ?int => array_key_exists($k, $post) ? (empty($post[$k]) ? 0 : 1) : null;
        $is_tracked = $flag('is_tracked');
        $is_sold = $flag('is_sold');
        $is_purchased = $flag('is_purchased');
        if ($is_tracked === 0) {
            $stock_quantity = 0.0;
            $track_batches = 0;
            if (!empty($id)) {
                $had = $this->conn->query("SELECT stock_quantity FROM `product_list` WHERE id = '{$id}' AND tenant_id = '{$tenant_id}'")->fetch_assoc();
                if ($had && abs((float)$had['stock_quantity']) > 0.00001) {
                    return json_encode(['status' => 'failed', 'msg' => 'This item still has stock on hand. Take the stock to zero with a stock adjustment before treating it as a service.']);
                }
            }
        }

        // Quick-add from a purchase form sends no code: number it automatically.
        if ($product_code === '' && empty($id)) {
            $product_code = $this->conn->real_escape_string(SequenceService::documentNo($this->conn, (int)$tenant_id, 'product_list', 'product_code', 'ITEM-', 'product_code'));
        }
        $check = $this->conn->query("SELECT * FROM `product_list` WHERE LOWER(TRIM(`product_code`)) = LOWER('{$product_code}') AND tenant_id = '{$tenant_id}' AND delete_flag = 0 " . (!empty($id) ? " AND id != '{$id}'" : ""))->num_rows;
        if ($check > 0) {
            return json_encode(['status' => 'failed', 'msg' => 'Product Code already exists.']);
        }

        $before = !empty($id) ? ($this->conn->query("SELECT * FROM `product_list` WHERE id = '{$id}' AND tenant_id = '{$tenant_id}'")->fetch_assoc() ?: []) : [];
        if (empty($id)) {
            $sql = "INSERT INTO `product_list` SET
				`tenant_id` = '{$tenant_id}',
				`product_code` = '{$product_code}',
				`name` = '{$name}',
				`category` = '{$category}',
				`unit` = '{$unit}',
				`cost_price` = '{$cost_price}',
				`selling_price` = '{$selling_price}',
				`stock_quantity` = '{$stock_quantity}',
				`reorder_level` = '{$reorder_level}',
				`track_batches` = '{$track_batches}',
				`is_tracked` = '" . ($is_tracked ?? 1) . "',
				`is_sold` = '" . ($is_sold ?? 1) . "',
				`is_purchased` = '" . ($is_purchased ?? 1) . "',
				`description` = '{$description}',
				`status` = '{$status}'";
            $save = $this->conn->query($sql);
            $product_id = $this->conn->insert_id;

            if ($save && $stock_quantity > 0 && ($openMsg = (new InventoryAccountingService($this->conn, $this->settings))->postOpeningStock((int)$product_id, $stock_quantity, $cost_price, $product_code))) {
                $openingWarning = ' The opening stock could not be posted to the ledger: ' . $openMsg;
            }
            if ($save && $stock_quantity > 0) {
                // Log initial stock entry
                $userId = $this->settings->userdata('id');
                $this->conn->query("INSERT INTO `inventory_logs` SET
					`tenant_id` = '{$tenant_id}',
					`product_id` = '{$product_id}',
					`type` = 'in',
					`qty` = '{$stock_quantity}',
					`unit_cost` = '{$cost_price}',
					`reference` = 'Initial Stock',
					`notes` = 'Initial opening stock entry',
					`created_by` = '{$userId}'");
            }
        } else {
            $sql = "UPDATE `product_list` SET
				`product_code` = '{$product_code}',
				`name` = '{$name}',
				`category` = '{$category}',
				`unit` = '{$unit}',
				`cost_price` = '{$cost_price}',
				`selling_price` = '{$selling_price}',
				`reorder_level` = '{$reorder_level}',
				`track_batches` = '{$track_batches}',
" . ($is_tracked === null ? '' : "				`is_tracked` = '{$is_tracked}',\n") . ($is_sold === null ? '' : "				`is_sold` = '{$is_sold}',\n") . ($is_purchased === null ? '' : "				`is_purchased` = '{$is_purchased}',\n") . "				`description` = '{$description}',
				`status` = '{$status}'
				WHERE id = '{$id}' AND tenant_id = '{$tenant_id}'";
            $save = $this->conn->query($sql);
        }

        if ($save) {
            if (empty($id)) {
                $this->settings->log_audit('Created Product', 'Inventory', "Created product '{$name_raw}' (#{$product_id}), opening stock {$stock_quantity} at cost {$cost_price}.");
            } else {
                $diff = \App\Support\AuditDiff::changes($before, $post, ['product_code', 'name', 'category', 'unit', 'cost_price', 'selling_price', 'reorder_level', 'description', 'status']);
                $this->settings->log_audit('Updated Product', 'Inventory', "Updated '{$name_raw}' (#{$id}): {$diff}.");
            }
            $resp['status'] = 'success';
            $resp['id'] = (int)(empty($id) ? $product_id : $id);
            $resp['product_code'] = stripslashes($product_code);
            $resp['name'] = stripslashes($name);
            $resp['msg'] = (empty($id) ? " Product added successfully." : " Product details updated successfully.") . ($openingWarning ?? '');
            $this->settings->set_flashdata('success', $resp['msg']);
        } else {
            $resp['status'] = 'failed';
            $resp['msg'] = "An error occurred while saving product.";
            \App\Support\Db::log($this->conn);
        }

        return json_encode($resp);
    }

    public function deleteProduct(int $id): string
    {
        $tenant_id = $this->settings->active_tenant_id();
        $was = $this->conn->query("SELECT name, product_code, stock_quantity FROM `product_list` WHERE id = '{$id}' AND tenant_id = '{$tenant_id}' AND delete_flag = 0")->fetch_assoc();
        if (!$was) {
            return json_encode(['status' => 'failed', 'msg' => 'That item could not be found.']);
        }
        $del = $this->conn->query("UPDATE `product_list` SET `delete_flag` = 1 WHERE id = '{$id}' AND tenant_id = '{$tenant_id}'");
        if ($del) {
            $this->settings->log_audit('Deleted Product', 'Inventory', "Deleted '{$was['name']}' ({$was['product_code']}), #{$id}, with {$was['stock_quantity']} in stock.");
            $resp['status'] = 'success';
            $this->settings->set_flashdata('success', " Product deleted successfully.");
        } else {
            $resp['status'] = 'failed';
            \App\Support\Db::log($this->conn);
        }
        return json_encode($resp);
    }

    public function saveStockAdjustment(array $post): string
    {
        $product_id = $post['product_id'] ?? null;
        $type = $post['type'] ?? null;
        $qty = $post['qty'] ?? null;
        $unit_cost = $post['unit_cost'] ?? null;
        $warehouse_id = $post['warehouse_id'] ?? null;
        $reference = $post['reference'] ?? null;
        $notes = $post['notes'] ?? null;
        $is_absolute = $post['is_absolute'] ?? null;
        $tenant_id = $this->settings->active_tenant_id();
        $user_id = $this->settings->userdata('id');

        foreach ([$product_id, $type, $qty, $unit_cost, $warehouse_id, $reference, $notes, $is_absolute, $post['batch_no'] ?? null, $post['expiry_date'] ?? null] as $v) {
            if (is_array($v)) {
                return json_encode(['status' => 'failed', 'msg' => 'Each field takes a single value. Nothing was changed.']);
            }
        }
        $plain = static fn($v): bool => $v === null || $v === '' || (is_numeric($v) && preg_match('/^(\d+\.?\d*|\.\d+)$/', trim((string)$v)));
        if (!$plain($qty) || !$plain($unit_cost) || (float)$qty > 9999999999.99 || (float)$unit_cost > 9999999999.99) {
            return json_encode(['status' => 'failed', 'msg' => 'Quantity and cost must be plain numbers of 0 or more (up to 9,999,999,999.99).']);
        }
        if ($product_id !== null && $product_id !== '' && !ctype_digit(trim((string)$product_id))) {
            return json_encode(['status' => 'failed', 'msg' => 'Please select a product.']);
        }
        if ($warehouse_id !== null && $warehouse_id !== '' && !ctype_digit(trim((string)$warehouse_id))) {
            return json_encode(['status' => 'failed', 'msg' => 'That warehouse was not found.']);
        }
        $batchNo = trim((string)($post['batch_no'] ?? ''));
        $expiry = trim((string)($post['expiry_date'] ?? ''));
        if (mb_strlen($batchNo) > 60) {
            return json_encode(['status' => 'failed', 'msg' => 'The batch number can be at most 60 characters.']);
        }
        if ($expiry !== '' && BatchService::cleanExpiry($expiry) === null) {
            return json_encode(['status' => 'failed', 'msg' => 'Enter a real expiry date, or leave it blank.']);
        }
        if (mb_strlen((string)$reference) > 100) {
            return json_encode(['status' => 'failed', 'msg' => 'The reference can be at most 100 characters.']);
        }
        if (mb_strlen((string)$notes) > 2000) {
            return json_encode(['status' => 'failed', 'msg' => 'Notes can be at most 2000 characters.']);
        }

        $product_id = isset($product_id) ? (int)$product_id : 0;
        $type = !empty($type) ? (string)$type : 'in';
        $qty = isset($qty) ? (float)$qty : 0.0;
        $unit_cost = isset($unit_cost) ? (float)$unit_cost : 0.0;
        $warehouse_id = isset($warehouse_id) ? max(0, (int)$warehouse_id) : 0;
        $reference = isset($reference) && $reference !== '' ? $this->conn->real_escape_string((string)$reference) : 'Stock Adj ' . date('Ymd');
        $notes = isset($notes) ? $this->conn->real_escape_string((string)$notes) : '';

        $absolute = $type === 'adjustment' && isset($is_absolute) && $is_absolute == 1;
        if (!in_array($type, ['in', 'out', 'adjustment'], true)) {
            return json_encode(['status' => 'failed', 'msg' => 'Choose a valid adjustment type.']);
        }
        if ($product_id > 0 && in_array($product_id, (new InventoryAccountingService($this->conn, $this->settings))->untrackedIds([$product_id]), true)) {
            return json_encode(['status' => 'failed', 'msg' => 'This item is a service, so it has no stock to adjust.']);
        }
        if ($product_id <= 0 || $qty < 0 || ($qty == 0 && !$absolute)) {
            return json_encode(['status' => 'failed', 'msg' => 'Please select a product and enter a valid positive quantity.']);
        }

        $prod_qry = $this->conn->query("SELECT * FROM `product_list` WHERE id = '{$product_id}' AND tenant_id = '{$tenant_id}'");
        if (!$prod_qry || $prod_qry->num_rows == 0) {
            return json_encode(['status' => 'failed', 'msg' => 'Selected product not found.']);
        }
        if ($warehouse_id > 0) {
            $wh = $this->conn->query("SELECT 1 FROM `warehouses` WHERE id = '{$warehouse_id}' AND tenant_id = '{$tenant_id}' LIMIT 1");
            if (!$wh || $wh->num_rows === 0) {
                return json_encode(['status' => 'failed', 'msg' => 'That warehouse was not found.']);
            }
        }

        // The change is always to one location (the chosen warehouse); the product total moves by the same amount, so
        // the total stays equal to the sum of its locations. A count sets that location to the counted figure.
        $stockSvc = new WarehouseStockService($this->conn, $this->settings);
        $atLocation = $stockSvc->quantityAt($product_id, $warehouse_id);
        if ($type === 'out') {
            $delta = -$qty;
        } elseif ($absolute) {
            $delta = round($qty - $atLocation, 4);
        } else {
            $delta = $qty;
        }
        if ($delta == 0.0) {
            return json_encode(['status' => 'failed', 'msg' => 'That is already the quantity recorded there, so there is nothing to change.']);
        }
        if ($delta < 0 && -$delta > $atLocation + 0.00001) {
            return json_encode(['status' => 'failed', 'msg' => 'Only ' . rtrim(rtrim(number_format($atLocation, 2, '.', ''), '0'), '.') . ' in stock at that warehouse, so ' . rtrim(rtrim(number_format(-$delta, 2, '.', ''), '0'), '.') . ' cannot be taken out.']);
        }

        // With inventory accounting on, the change in stock value is posted to the ledger first (and refused if the
        // period is closed or the stock is not there), then the quantities are applied below.
        $accounting = new InventoryAccountingService($this->conn, $this->settings);
        $journalId = 0;
        if ($accounting->isEnabled()) {
            $valued = $accounting->valueChange($product_id, $delta, $delta > 0 && $unit_cost > 0 ? $unit_cost : null, date('Y-m-d'), $reference);
            if (!$valued['ok']) {
                return json_encode(['status' => 'failed', 'msg' => $valued['msg']]);
            }
            $journalId = $valued['journal_id'];
        }

        // Total, location and movement log change together or not at all. The total can never be driven below zero.
        $logType = $type;
        $this->conn->begin_transaction();
        try {
            $ok = (bool)$this->conn->query("UPDATE `product_list` SET `stock_quantity` = `stock_quantity` + ({$delta})
                WHERE id = '{$product_id}' AND tenant_id = '{$tenant_id}' AND `stock_quantity` + ({$delta}) >= 0");
            if (!$ok || $this->conn->affected_rows !== 1) {
                throw new \RuntimeException('Stock changed while this was being saved.');
            }
            if (!$stockSvc->adjustLocation($product_id, $warehouse_id, $delta, false)) {
                throw new \RuntimeException(\App\Support\Db::oops($this->conn));
            }
            if ($absolute) {
                $logType = 'adjustment';
            }
            $saved = $this->conn->query("INSERT INTO `inventory_logs` SET
				`tenant_id` = '{$tenant_id}',
				`product_id` = '{$product_id}',
				`warehouse_id` = '{$warehouse_id}',
				`type` = '{$logType}',
				`qty` = '{$qty}',
				`unit_cost` = '{$unit_cost}',
				`reference` = '{$reference}',
				`notes` = '{$notes}',
				" . ($journalId > 0 ? "`journal_id` = '{$journalId}'," : '') . "
				`created_by` = '{$user_id}'");
            if (!$saved) {
                throw new \RuntimeException(\App\Support\Db::oops($this->conn));
            }
            if ($delta > 0) {
                $batches = new BatchService($this->conn, $this->settings);
                if ($batches->isTracked($product_id) && !$batches->receive($product_id, $warehouse_id, $delta, (string)($post['batch_no'] ?? ''), BatchService::cleanExpiry($post['expiry_date'] ?? ''), $unit_cost, (string)($post['reference'] ?? ''), 'ADJ-' . date('Ymd'))) {
                    throw new \RuntimeException(\App\Support\Db::oops($this->conn));
                }
            }
            $this->conn->commit();
        } catch (\Throwable $e) {
            $this->conn->rollback();
            if ($journalId > 0) {
                // Do not leave a stock value in the ledger for a movement that did not happen.
                (new JournalService($this->conn, $this->settings))->reverseJournal($journalId, date('Y-m-d'), true);
            }
            return json_encode(['status' => 'failed', 'msg' => 'The stock adjustment could not be saved. Nothing was changed.']);
        }

        $this->settings->log_audit('Stock Adjustment', 'Inventory', "Product #{$product_id}: " . ($absolute ? "counted {$qty}" : "{$type} {$qty}") . " (change {$delta}) at warehouse #{$warehouse_id}, was {$atLocation}, ref '" . trim((string)($post['reference'] ?? '')) . "'" . ($journalId > 0 ? ", journal #{$journalId}" : '') . '.');
        $resp['status'] = 'success';
        $resp['msg'] = " Stock adjustment saved successfully.";
        // With inventory accounting off, stock is valued at the product's own cost price; say so when the cost typed here differs.
        $productCost = (float)($prod_qry->fetch_assoc()['cost_price'] ?? 0);
        if ($delta > 0 && $unit_cost > 0 && !$accounting->isEnabled() && abs($unit_cost - $productCost) > 0.004) {
            $resp['msg'] .= ' The cost you entered is kept on the movement; the product cost price stays ' . number_format($productCost, 2) . ' (edit the product to change it).';
        }
        $this->settings->set_flashdata('success', $resp['msg']);
        return json_encode($resp);
    }
}
