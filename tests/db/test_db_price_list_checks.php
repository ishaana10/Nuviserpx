<?php
// Price lists: single values where a single value belongs (a list id edited/deleted list 1, a list party_id read prices for
// customer 1), a name that is not silently cut, plain prices that fit the columns, own products/customers only, and ids
// that do not exist say so instead of reporting success.
require __DIR__ . '/_harness.php';
class SystemSettings {
    public function active_tenant_id() { return 1; }
    public function userdata($k = '') { return $k === 'id' ? 1 : null; }
    public function log_audit(...$a) {}
    public function set_flashdata(...$a) {}
}
[$c, $db] = nv_fresh_db();
(new \App\Database\LegacySchemaCatchup($c))->run();
$c->query("INSERT INTO tenants (id, tenant_code, name) VALUES (2, 'T2', 'Second Co')");
$c->query("INSERT INTO product_list (id, tenant_id, product_code, name, unit, cost_price, selling_price, stock_quantity, status, delete_flag) VALUES (1,1,'W1','Widget','ea',0,50,0,1,0),(2,2,'W2','Other widget','ea',0,50,0,1,0)");
$c->query("INSERT INTO party_list (id,tenant_id,party_code,name,email,type) VALUES (1,1,'C1','Alpha','a@x.fj','customer'),(2,1,'C2','Beta','b@x.fj','customer'),(9,2,'X1','Other Customer','o@x.fj','customer')");
$svc = new \App\Services\PriceListService($c, new SystemSettings());
$run = function (callable $f) { try { return json_decode($f(), true); } catch (\Throwable $e) { return ['status' => 'CRASH ' . $e->getMessage()]; } };
$lists = fn() => (int)$c->query("SELECT COUNT(*) FROM price_lists")->fetch_row()[0];
$items = fn() => (int)$c->query("SELECT COUNT(*) FROM price_list_items")->fetch_row()[0];
$save = fn(array $o = []) => $run(fn() => $svc->saveList($o + ['name' => 'Wholesale', 'status' => '1']));
$refList = function (string $name, array $o) use ($save, $lists) { $n = $lists(); check($name, ($save($o)['status'] ?? '') === 'failed' && $lists() === $n); };

$refList('a list as the name is refused', ['name' => ['x']]);
$refList('a name over 100 characters is refused, not cut', ['name' => str_repeat('n', 101)]);
$refList('a whitespace-only name is refused', ['name' => '   ']);
$refList('a list as the status is refused', ['status' => ['1']]);
$refList('a list as the id is refused', ['id' => ['1']]);
$refList('text as the id is refused', ['id' => 'abc']);
$r = $save();
check('a good list is saved', ($r['status'] ?? '') === 'success');
$id = (int)$r['id'];
check('a duplicate name is refused', ($save()['status'] ?? '') === 'failed');
check('a list id does not rename list 1', ($save(['id' => [(string)$id], 'name' => 'Hijacked'])['status'] ?? '') === 'failed' && $c->query("SELECT name FROM price_lists WHERE id=$id")->fetch_row()[0] === 'Wholesale');
check('a status of 0 deactivates', ($save(['id' => (string)$id, 'status' => '0'])['status'] ?? '') === 'success' && (int)$c->query("SELECT status FROM price_lists WHERE id=$id")->fetch_row()[0] === 0);
check('saving it active again works', ($save(['id' => (string)$id, 'status' => '1'])['status'] ?? '') === 'success');

$item = fn(array $o = []) => $run(fn() => $svc->saveItem($o + ['price_list_id' => (string)$id, 'product_id' => '1', 'min_qty' => '1', 'price' => '45.50']));
$refItem = function (string $name, array $o) use ($item, $items) { $n = $items(); check($name, ($item($o)['status'] ?? '') === 'failed' && $items() === $n); };
$refItem('1e3 as a price is refused', ['price' => '1e3']);
$refItem('text as a price is refused', ['price' => 'abc']);
$refItem('a negative price is refused', ['price' => '-1']);
$refItem('1e2 as a quantity is refused', ['min_qty' => '1e2']);
$refItem('a zero quantity is refused', ['min_qty' => '0']);
$refItem('a quantity too big for the column is refused', ['min_qty' => '999999999']);
$refItem('a price too big for the column is refused', ['price' => '999999999999999']);
foreach (['price_list_id', 'product_id', 'min_qty', 'price'] as $f) $refItem("a list as $f is refused", [$f => ['1']]);
$refItem('another company\'s product is refused', ['product_id' => '2']);
$refItem('a product that does not exist is refused', ['product_id' => '999']);
$refItem('a list that does not exist is refused', ['price_list_id' => '999']);
check('a good price is saved', ($item()['status'] ?? '') === 'success' && $items() === 1);
check('a second quantity tier is saved', ($item(['min_qty' => '10', 'price' => '40'])['status'] ?? '') === 'success' && $items() === 2);
check('the same tier again updates, not duplicates', ($item(['price' => '44'])['status'] ?? '') === 'success' && $items() === 2);
$iid = (int)$c->query("SELECT id FROM price_list_items ORDER BY id LIMIT 1")->fetch_row()[0];

$di = fn($i) => $run(fn() => $svc->deleteItem($i));
check('removing a price that does not exist says so', ($di(99999)['status'] ?? '') === 'failed');
$c->query("INSERT INTO price_lists (id, tenant_id, name, status) VALUES (50, 2, 'Other co list', 1)");
$c->query("INSERT INTO price_list_items (id, tenant_id, price_list_id, product_id, min_qty, price) VALUES (900, 2, 50, 2, 1, 5)");
check('removing another company\'s price is refused', ($di(900)['status'] ?? '') === 'failed' && (int)$c->query("SELECT COUNT(*) FROM price_list_items WHERE id=900")->fetch_row()[0] === 1);

$as = fn(int $l, array $p) => $run(fn() => $svc->assign($l, $p));
check('assigning to a list that does not exist is refused', ($as(999, [1])['status'] ?? '') === 'failed');
check('another company\'s customer is refused', ($as($id, [1, 9])['status'] ?? '') === 'failed' && $c->query("SELECT price_list_id FROM party_list WHERE id=1")->fetch_row()[0] === null);
check('a customer that does not exist is refused', ($as($id, [1, 999])['status'] ?? '') === 'failed');
check('a nested list in the customers is refused', ($as($id, [[1]])['status'] ?? '') === 'failed');
check('good customers are assigned', ($as($id, [1, 2])['status'] ?? '') === 'success' && (int)$c->query("SELECT COUNT(*) FROM party_list WHERE price_list_id=$id")->fetch_row()[0] === 2);
check('an empty selection clears the list', ($as($id, [])['status'] ?? '') === 'success' && (int)$c->query("SELECT COUNT(*) FROM party_list WHERE price_list_id=$id")->fetch_row()[0] === 0);
$as($id, [1]);

$lk = fn(array $p) => $run(fn() => $svc->lookup($p));
check('a lookup with a list party id returns no prices', ((float)($lk(['party_id' => ['1'], 'lines' => [['product_id' => '1', 'qty' => '1']]])['prices'][0] ?? 0)) !== 44.0);
check('a lookup for the customer returns their price', (float)($lk(['party_id' => '1', 'lines' => [['product_id' => '1', 'qty' => '1']]])['prices'][0] ?? 0) === 44.0);
check('a lookup with a list product id returns no price', ((float)($lk(['party_id' => '1', 'lines' => [['product_id' => ['1'], 'qty' => '1']]])['prices'][0] ?? 0)) !== 44.0);

$dl = fn($i) => $run(fn() => $svc->deleteList($i));
check('deleting a list that does not exist is refused', ($dl(999)['status'] ?? '') === 'failed');
check('deleting another company\'s list is refused', ($dl(50)['status'] ?? '') === 'failed' && (int)$c->query("SELECT COUNT(*) FROM price_lists WHERE id=50")->fetch_row()[0] === 1);
check('a price can be removed', ($di($iid)['status'] ?? '') === 'success');
check('a list can be deleted and its customers detach', ($dl($id)['status'] ?? '') === 'success' && $c->query("SELECT price_list_id FROM party_list WHERE id=1")->fetch_row()[0] === null);
