<?php

declare(strict_types=1);

namespace App\Services;

use mysqli;
use SystemSettings;

/**
 * WarehouseStockService — per-warehouse stock levels.
 *
 * product_list.stock_quantity remains the authoritative TOTAL on hand; this
 * service maintains the per-location breakdown in product_stock so the total
 * always equals the sum of its locations. Warehouse id 0 is the implicit
 * "Main / Unassigned" location.
 *
 * Design rule: whenever stock lands in or leaves a specific location, call
 * adjustLocation() — it updates both product_stock and the product total in one
 * step. A pure transfer moves between two locations and leaves the total alone.
 */
class WarehouseStockService
{
    public const MAIN_WAREHOUSE_ID = 0;
    public const MAIN_WAREHOUSE_NAME = 'Main / Unassigned';

    public function __construct(
        private readonly mysqli $conn,
        private readonly SystemSettings $settings
    ) {}

    /**
     * Change the quantity of a product at one warehouse by $delta (may be negative),
     * and keep product_list.stock_quantity (the total) in step.
     *
     * $syncTotal = false when the caller already updates the product total itself
     * (e.g. legacy code paths), so we only touch the location row.
     */
    public function adjustLocation(int $product_id, int $warehouse_id, float $delta, bool $syncTotal = true, bool $batches = true): bool
    {
        $tenant_id = (int)$this->settings->active_tenant_id();
        if ($product_id <= 0 || $delta == 0.0) {
            return true;
        }
        // Services have no stock.
        $svc = $this->conn->query("SELECT 1 FROM `product_list` WHERE id = '{$product_id}' AND tenant_id = '{$tenant_id}' AND is_tracked = 0 LIMIT 1");
        if ($svc && $svc->num_rows) {
            return true;
        }
        $warehouse_id = max(0, $warehouse_id);

        // Upsert the location row.
        $ok = (bool)$this->conn->query("INSERT INTO `product_stock` (`tenant_id`, `product_id`, `warehouse_id`, `quantity`)
            VALUES ('{$tenant_id}', '{$product_id}', '{$warehouse_id}', '{$delta}')
            ON DUPLICATE KEY UPDATE `quantity` = `quantity` + VALUES(`quantity`)");

        if ($ok && $syncTotal) {
            $sign = $delta >= 0 ? '+' : '-';
            $abs = abs($delta);
            $ok = (bool)$this->conn->query("UPDATE `product_list` SET `stock_quantity` = `stock_quantity` {$sign} {$abs}
                WHERE id = '{$product_id}' AND tenant_id = '{$tenant_id}'");
        }
        if ($ok && $batches && $delta < 0) {
            // Stock leaving a batch-tracked product comes off the batch that expires first.
            (new BatchService($this->conn, $this->settings))->consume($product_id, $warehouse_id, -$delta);
        }
        return $ok;
    }

    /** Why a transfer cannot go ahead, or null. Pure, so the rule can be tested without a database. */
    public static function transferProblem(float $qty, float $available, int $from, int $to): ?string
    {
        if ($qty <= 0) {
            return 'Valid product and quantity (> 0) are required.';
        }
        if ($from === $to) {
            return 'Source and destination warehouses must be different.';
        }
        if ($qty > $available + 0.00001) {
            return 'Only ' . rtrim(rtrim(number_format(max(0.0, $available), 2, '.', ''), '0'), '.') . ' in stock at the source warehouse.';
        }
        return null;
    }

    /**
     * Set a location's quantity to an absolute figure, adjusting the product total
     * by the difference. Used when reconciling a location to a counted value.
     */
    public function setLocation(int $product_id, int $warehouse_id, float $qty): void
    {
        $current = $this->quantityAt($product_id, $warehouse_id);
        $this->adjustLocation($product_id, $warehouse_id, round($qty - $current, 4), true);
    }

    /** What still refers to a warehouse (anything but an empty stock row), or null when nothing does. */
    private function warehouseUsedBy(int $id): ?string
    {
        $q = $this->conn->query("SELECT quantity FROM `product_stock` WHERE warehouse_id = '{$id}' AND ABS(quantity) > 0.00001 LIMIT 1");
        if ($q && $q->num_rows > 0) {
            return 'it still has stock on hand';
        }
        // Every table with a warehouse column: movements, transfers, orders, receipts, notes, counts, batches.
        $cols = $this->conn->query("SELECT c.TABLE_NAME, c.COLUMN_NAME FROM information_schema.COLUMNS c
            JOIN information_schema.TABLES t ON t.TABLE_SCHEMA = c.TABLE_SCHEMA AND t.TABLE_NAME = c.TABLE_NAME AND t.TABLE_TYPE = 'BASE TABLE'
            WHERE c.TABLE_SCHEMA = DATABASE() AND c.TABLE_NAME NOT IN ('warehouses', 'product_stock')
              AND (c.COLUMN_NAME = 'warehouse_id' OR c.COLUMN_NAME LIKE '%\\_warehouse\\_id')");
        while ($cols && ($c = $cols->fetch_assoc())) {
            $t = str_replace('`', '', (string)$c['TABLE_NAME']);
            $col = str_replace('`', '', (string)$c['COLUMN_NAME']);
            $hit = $this->conn->query("SELECT 1 FROM `{$t}` WHERE `{$col}` = '{$id}' LIMIT 1");
            if ($hit && $hit->num_rows > 0) {
                return 'it is already used by past stock movements, transfers or documents';
            }
        }
        return null;
    }

    /** Removes a warehouse nothing has ever used. Anything with history is kept, since the records point at it. */
    public function delete(int $id): string
    {
        $fail = static fn (string $msg): string => json_encode(['status' => 'failed', 'msg' => $msg]);
        if ($id === self::MAIN_WAREHOUSE_ID) {
            return $fail('The Main / Unassigned location is the default and cannot be deleted.');
        }
        $t = (int)$this->settings->active_tenant_id();
        $q = $this->conn->query("SELECT name FROM `warehouses` WHERE id = '{$id}' AND tenant_id = '{$t}'");
        $row = $q ? $q->fetch_assoc() : null;
        if (!$row) {
            return $fail('Warehouse not found.');
        }
        if (($why = $this->warehouseUsedBy($id)) !== null) {
            return $fail("This warehouse cannot be deleted because {$why}. Transfer the stock out; a warehouse with history stays on record.");
        }
        $this->conn->query("DELETE FROM `product_stock` WHERE warehouse_id = '{$id}' AND tenant_id = '{$t}'");
        if (!$this->conn->query("DELETE FROM `warehouses` WHERE id = '{$id}' AND tenant_id = '{$t}'")) {
            return \App\Support\Db::fail($this->conn);
        }
        $this->settings->log_audit('Deleted Warehouse', 'Warehouses', "Name: {$row['name']} (#{$id})");
        return json_encode(['status' => 'success', 'msg' => 'Warehouse deleted.']);
    }

    /** Add a warehouse. The name is required, trimmed, and must not repeat one this company already has. */
    public function create(string $name, string $location = ''): string
    {
        $name = trim($name);
        $location = trim($location);
        if ($name === '') {
            return json_encode(['status' => 'failed', 'msg' => 'Warehouse Name is required.']);
        }
        if (mb_strlen($name) > 150) {
            return json_encode(['status' => 'failed', 'msg' => 'The warehouse name can be at most 150 characters.']);
        }
        if (mb_strlen($location) > 500) {
            return json_encode(['status' => 'failed', 'msg' => 'The location can be at most 500 characters.']);
        }
        if (mb_strtolower($name) === mb_strtolower(self::MAIN_WAREHOUSE_NAME)) {
            return json_encode(['status' => 'failed', 'msg' => 'That name is already used by the main warehouse.']);
        }
        $t = (int)$this->settings->active_tenant_id();
        $dup = $this->conn->prepare("SELECT id FROM warehouses WHERE tenant_id = ? AND LOWER(name) = LOWER(?) LIMIT 1");
        $dup->bind_param('is', $t, $name);
        $dup->execute();
        if ($dup->get_result()->fetch_assoc()) {
            return json_encode(['status' => 'failed', 'msg' => 'A warehouse with that name already exists.']);
        }
        $ins = $this->conn->prepare("INSERT INTO warehouses (tenant_id, name, location, status) VALUES (?, ?, ?, 1)");
        $ins->bind_param('iss', $t, $name, $location);
        if (!$ins->execute()) {
            return json_encode(['status' => 'failed', 'msg' => 'Failed to save warehouse.']);
        }
        $this->settings->log_audit('Added Warehouse', 'Warehouses', "Name: {$name}");
        return json_encode(['status' => 'success', 'id' => $this->conn->insert_id, 'msg' => 'Warehouse created successfully.']);
    }

    /**
     * Move stock from one warehouse to another. The product total is unchanged.
     * Returns a JSON result for the controller.
     */
    public function transfer(int $product_id, int $from_wh, int $to_wh, float $qty, string $notes = ''): string
    {
        $tenant_id = (int)$this->settings->active_tenant_id();
        $user_id = (int)$this->settings->userdata('id');
        $from_wh = max(0, $from_wh);
        $to_wh = max(0, $to_wh);

        if ($product_id <= 0) {
            return json_encode(['status' => 'failed', 'msg' => 'Valid product and quantity (> 0) are required.']);
        }
        if ($qty > 9999999999.99) {
            return json_encode(['status' => 'failed', 'msg' => 'That quantity is too large.']);
        }
        if (mb_strlen($notes) > 500) {
            return json_encode(['status' => 'failed', 'msg' => 'Notes can be at most 500 characters.']);
        }
        // Both ends must be this company's warehouses (0 is the implicit Main location).
        foreach ([$from_wh, $to_wh] as $w) {
            if ($w !== self::MAIN_WAREHOUSE_ID) {
                $chk = $this->conn->query("SELECT 1 FROM `warehouses` WHERE id = '{$w}' AND tenant_id = '{$tenant_id}' LIMIT 1");
                if (!$chk || $chk->num_rows === 0) {
                    return json_encode(['status' => 'failed', 'msg' => 'That warehouse was not found.']);
                }
            }
        }
        $prod = $this->conn->query("SELECT 1 FROM `product_list` WHERE id = '{$product_id}' AND tenant_id = '{$tenant_id}' LIMIT 1");
        if (!$prod || $prod->num_rows === 0) {
            return json_encode(['status' => 'failed', 'msg' => 'Product not found.']);
        }

        $notes_e = $this->conn->real_escape_string($notes);
        $ref = 'Transfer ' . $this->warehouseName($from_wh) . ' -> ' . $this->warehouseName($to_wh);
        $ref_e = $this->conn->real_escape_string($ref);

        // One transaction: the source row is locked while availability is checked, so two transfers cannot both
        // take the same units, and a failure part-way leaves nothing moved.
        $this->conn->begin_transaction();
        try {
            $lock = $this->conn->query("SELECT quantity FROM `product_stock`
                WHERE product_id = '{$product_id}' AND warehouse_id = '{$from_wh}' AND tenant_id = '{$tenant_id}' FOR UPDATE");
            $available = ($lock && ($row = $lock->fetch_assoc())) ? round((float)$row['quantity'], 2) : 0.0;
            if ($problem = self::transferProblem($qty, $available, $from_wh, $to_wh)) {
                $this->conn->rollback();
                return json_encode(['status' => 'failed', 'msg' => $problem]);
            }

            // Move: out of source, into destination. Total unchanged -> syncTotal = false.
            $ok = $this->adjustLocation($product_id, $from_wh, -$qty, false, false)
                && $this->adjustLocation($product_id, $to_wh, $qty, false, false)
                && (new BatchService($this->conn, $this->settings))->move($product_id, $from_wh, $to_wh, $qty, $ref)
                && $this->conn->query("INSERT INTO `warehouse_transfers`
                    (`tenant_id`, `from_warehouse_id`, `to_warehouse_id`, `product_id`, `qty`, `notes`, `created_by`)
                    VALUES ('{$tenant_id}', '{$from_wh}', '{$to_wh}', '{$product_id}', '{$qty}', '{$notes_e}', '{$user_id}')")
                // An out from the source and an in to the destination for the movement ledger.
                && $this->conn->query("INSERT INTO `inventory_logs` (`tenant_id`, `product_id`, `warehouse_id`, `type`, `qty`, `reference`, `notes`, `created_by`)
                    VALUES ('{$tenant_id}', '{$product_id}', '{$from_wh}', 'out', '{$qty}', '{$ref_e}', '{$notes_e}', '{$user_id}')")
                && $this->conn->query("INSERT INTO `inventory_logs` (`tenant_id`, `product_id`, `warehouse_id`, `type`, `qty`, `reference`, `notes`, `created_by`)
                    VALUES ('{$tenant_id}', '{$product_id}', '{$to_wh}', 'in', '{$qty}', '{$ref_e}', '{$notes_e}', '{$user_id}')");
            if (!$ok) {
                throw new \RuntimeException(\App\Support\Db::oops($this->conn));
            }
            $this->conn->commit();
        } catch (\Throwable $e) {
            $this->conn->rollback();
            return json_encode(['status' => 'failed', 'msg' => 'The transfer could not be completed. Nothing was moved.']);
        }

        $this->settings->log_audit('Transferred Stock', 'Warehouses', "Product #{$product_id}, Qty {$qty}, {$this->warehouseName($from_wh)} -> {$this->warehouseName($to_wh)}");
        return json_encode(['status' => 'success', 'msg' => 'Stock transferred successfully.']);
    }

    /* ===================================================================
     *  Read helpers
     * =================================================================== */

    /** Quantity of a product at one warehouse (0 if no row). */
    public function quantityAt(int $product_id, int $warehouse_id): float
    {
        $tenant_id = (int)$this->settings->active_tenant_id();
        $warehouse_id = max(0, $warehouse_id);
        $res = $this->conn->query("SELECT quantity FROM `product_stock`
            WHERE product_id = '{$product_id}' AND warehouse_id = '{$warehouse_id}' AND tenant_id = '{$tenant_id}'");
        if ($res && $res->num_rows > 0) {
            return round((float)$res->fetch_assoc()['quantity'], 2);
        }
        return 0.0;
    }

    /**
     * Per-location quantities for a product, keyed by warehouse_id.
     *
     * @return array<int,float>
     */
    public function stockForProduct(int $product_id): array
    {
        $tenant_id = (int)$this->settings->active_tenant_id();
        $out = [];
        $res = $this->conn->query("SELECT warehouse_id, quantity FROM `product_stock`
            WHERE product_id = '{$product_id}' AND tenant_id = '{$tenant_id}'");
        if ($res) {
            while ($r = $res->fetch_assoc()) {
                $out[(int)$r['warehouse_id']] = round((float)$r['quantity'], 2);
            }
        }
        return $out;
    }

    /**
     * Warehouses for the tenant, including the implicit Main (0), each with the
     * number of products stocked and total units held.
     *
     * @return array<int,array{id:int,name:string,location:?string,skus:int,units:float}>
     */
    public function warehousesWithTotals(): array
    {
        $tenant_id = (int)$this->settings->active_tenant_id();
        $list = [self::MAIN_WAREHOUSE_ID => ['id' => self::MAIN_WAREHOUSE_ID, 'name' => self::MAIN_WAREHOUSE_NAME, 'location' => null, 'skus' => 0, 'units' => 0.0]];

        $wh = $this->conn->query("SELECT id, name, location FROM `warehouses` WHERE tenant_id = '{$tenant_id}' AND status = 1 ORDER BY name ASC");
        if ($wh) {
            while ($w = $wh->fetch_assoc()) {
                $list[(int)$w['id']] = ['id' => (int)$w['id'], 'name' => (string)$w['name'], 'location' => $w['location'], 'skus' => 0, 'units' => 0.0];
            }
        }

        $agg = $this->conn->query("SELECT warehouse_id, COUNT(*) skus, COALESCE(SUM(quantity),0) units
            FROM `product_stock` WHERE tenant_id = '{$tenant_id}' AND quantity <> 0 GROUP BY warehouse_id");
        if ($agg) {
            while ($a = $agg->fetch_assoc()) {
                $wid = (int)$a['warehouse_id'];
                if (isset($list[$wid])) {
                    $list[$wid]['skus'] = (int)$a['skus'];
                    $list[$wid]['units'] = round((float)$a['units'], 2);
                }
            }
        }
        return $list;
    }

    public function warehouseName(int $warehouse_id): string
    {
        if ($warehouse_id === self::MAIN_WAREHOUSE_ID) {
            return self::MAIN_WAREHOUSE_NAME;
        }
        $tenant_id = (int)$this->settings->active_tenant_id();
        $res = $this->conn->query("SELECT name FROM `warehouses` WHERE id = '{$warehouse_id}' AND tenant_id = '{$tenant_id}'");
        if ($res && $res->num_rows > 0) {
            return (string)$res->fetch_assoc()['name'];
        }
        return 'Warehouse #' . $warehouse_id;
    }
}
