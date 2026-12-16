<?php
// Custom fields: a field definition refuses lists, over-long code/label/choices and unknown types; a value typed into
// a custom field must be a single value, a plain number for number fields (no 1e3) and fit; nothing changes if refused.
require __DIR__ . '/_harness.php';
class SystemSettings {
    public function active_tenant_id() { return 1; }
    public function userdata($k = '') { return $k === 'id' ? 1 : null; }
    public function log_audit(...$a) {}
    public function set_flashdata(...$a) {}
}
[$c, $db] = nv_fresh_db();
(new \App\Database\LegacySchemaCatchup($c))->run();
$svc = new \App\Services\ExtrafieldService($c, new SystemSettings());
$j = fn($x) => json_decode($x, true);
$run = function (callable $f) use ($j) { try { return $j($f()); } catch (\Throwable $e) { return ['status' => 'CRASH ' . $e->getMessage()]; } };
$good = ['element_type' => 'party', 'field_code' => 'region', 'field_label' => 'Region', 'field_type' => 'text', 'field_options' => ''];
$save = fn(array $o = []) => $run(fn() => $svc->saveField(array_replace($good, $o)));
$n = fn() => (int)$c->query("SELECT COUNT(*) FROM custom_extrafields")->fetch_row()[0];
foreach (['element_type', 'field_code', 'field_label', 'field_type', 'field_options', 'is_required'] as $f) check("a list as $f is refused", ($save([$f => ['x']])['status'] ?? '') === 'failed' && $n() === 0);
check('a label over 200 characters is refused', ($save(['field_label' => str_repeat('l', 201)])['status'] ?? '') === 'failed' && $n() === 0);
check('a code over 100 characters is refused', ($save(['field_code' => str_repeat('c', 101)])['status'] ?? '') === 'failed' && $n() === 0);
check('choices over 2000 characters are refused', ($save(['field_type' => 'select', 'field_options' => str_repeat('abc,', 600)])['status'] ?? '') === 'failed' && $n() === 0);
check('a good field is saved', ($save()['status'] ?? '') === 'success' && $n() === 1);
check('a number field is saved', ($save(['field_code' => 'size', 'field_label' => 'Size', 'field_type' => 'number'])['status'] ?? '') === 'success');

$v = fn(array $extra) => $svc->validate('party', ['extra' => $extra]);
check('a list as a text value is refused', $v(['region' => ['x']]) !== null);
check('a text value over 2000 characters is refused', $v(['region' => str_repeat('r', 2001)]) !== null);
check('1e3 in a number field is refused', $v(['size' => '1e3']) !== null);
check('0x10 in a number field is refused', $v(['size' => '0x10']) !== null);
check('12.5 in a number field is fine', $v(['size' => '12.5']) === null);
check('-3 in a number field is fine', $v(['size' => '-3']) === null);
check('a good text value is fine', $v(['region' => 'North']) === null);
$c->query("INSERT INTO party_list (id, tenant_id, party_code, name, type) VALUES (5, 1, 'C5', 'Cust', 'customer')");
$svc->saveValues('party', 5, ['extra' => ['region' => ['x'], 'size' => '7']]);
check('a list value is never stored as Array', (int)$c->query("SELECT COUNT(*) FROM custom_extrafield_values WHERE field_value = 'Array'")->fetch_row()[0] === 0);

// API find-or-create customer: a list in any field is refused, never stored as "Array".
$parties = fn() => (int)$c->query("SELECT COUNT(*) FROM party_list")->fetch_row()[0];
$p0 = $parties();
foreach (['name', 'email', 'tin', 'phone', 'address'] as $f) {
    $in = ['name' => 'Api Cust', 'email' => 'api@example.com', 'tin' => '123', 'phone' => '1', 'address' => 'x', $f => ['x']];
    $threw = false;
    try { \App\Services\ExternalPartyService::findOrCreate($c, 1, $in); } catch (\InvalidArgumentException $e) { $threw = true; }
    check("api customer: a list as $f is refused", $threw && $parties() === $p0);
}
$ok = \App\Services\ExternalPartyService::findOrCreate($c, 1, ['name' => 'Api Cust', 'email' => 'api@example.com']);
check('api customer: a good one is created', $ok['created'] === true && $parties() === $p0 + 1);

// Deleting a field that does not exist (or a list as the id) says so and changes nothing.
$c->query("INSERT INTO custom_extrafields (id, tenant_id, element_type, field_code, field_label, field_type) VALUES (91, 1, 'party', 'keepme', 'Keep', 'text')");
$del = function (array $post) use ($svc, $j, $run) { $_POST = $post; return $run(fn() => $svc->delete_extrafield()); };
$keep = fn() => (int)$c->query("SELECT COUNT(*) FROM custom_extrafields WHERE id = 91")->fetch_row()[0];
check('deleting with a list as the id is refused and deletes nothing', ($del(['id' => ['91']])['status'] ?? '') === 'failed' && $keep() === 1);
check('deleting a field that does not exist says so', ($del(['id' => '99999'])['status'] ?? '') === 'failed' && $keep() === 1);
check('deleting a real field works', ($del(['id' => '91'])['status'] ?? '') === 'success' && $keep() === 0);
