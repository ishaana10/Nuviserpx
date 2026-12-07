<?php
/** Custom extrafields: defined in Settings, then asked for on the form, checked, saved and shown back. */
require __DIR__ . '/_harness.php';
class SystemSettings {
    public function active_tenant_id() { return 1; }
    public function userdata($k = '') { return $k === 'id' ? 1 : null; }
    public function is_super_admin() { return true; }
    public function can_access($p) { return true; }
    public function log_audit(...$a) {}
    public function set_flashdata(...$a) {}
}
[$c, $db] = nv_fresh_db();
$svc = new \App\Services\ExtrafieldService($c, new SystemSettings());
$def = function (array $p) use ($svc) { $_POST = $p; return json_decode($svc->save_extrafield(), true); };

// --- defining fields
$r = $def(['element_type' => 'invoice', 'field_code' => 'PO Number!', 'field_label' => 'Customer PO number', 'field_type' => 'text', 'is_required' => '1']);
check('a field can be defined, its code tidied to po_number', $r['status'] === 'success' && (int)$c->query("SELECT COUNT(*) FROM custom_extrafields WHERE field_code='po_number'")->fetch_row()[0] === 1);
$r = $def(['element_type' => 'invoice', 'field_code' => 'po_number', 'field_label' => 'Again', 'field_type' => 'text']);
check('the same code twice on one entity gives a plain message, not a database error', $r['status'] === 'failed' && stripos($r['msg'], 'already') !== false && stripos($r['msg'], 'duplicate') === false);
$r = $def(['element_type' => 'invoice', 'field_code' => 'region', 'field_label' => 'Region', 'field_type' => 'select', 'field_options' => '']);
check('a choice field with no choices is refused', $r['status'] === 'failed');
$r = $def(['element_type' => 'invoice', 'field_code' => 'region', 'field_label' => 'Region', 'field_type' => 'select', 'field_options' => 'North, South ,East']);
check('a choice field with choices is accepted', $r['status'] === 'success');
$r = $def(['element_type' => 'spaceship', 'field_code' => 'x', 'field_label' => 'X', 'field_type' => 'text']);
check('an unknown entity is refused', $r['status'] === 'failed');
$r = $def(['element_type' => 'invoice', 'field_code' => '!!!', 'field_label' => 'Bad', 'field_type' => 'text']);
check('a code with no letters or digits is refused', $r['status'] === 'failed');
$def(['element_type' => 'invoice', 'field_code' => 'delivered_on', 'field_label' => 'Delivered on', 'field_type' => 'date']);
$def(['element_type' => 'invoice', 'field_code' => 'boxes', 'field_label' => 'Boxes', 'field_type' => 'number']);
$def(['element_type' => 'party', 'field_code' => 'vat_ref', 'field_label' => 'Their VAT ref', 'field_type' => 'text']);

// --- checking what was typed
check('a required field left empty is refused, by its label', ($m = $svc->validate('invoice', ['extra' => ['po_number' => '  ']])) !== null && strpos($m, 'Customer PO number') !== false);
check('a required field missing altogether is refused', $svc->validate('invoice', []) !== null);
check('a filled form is accepted', $svc->validate('invoice', ['extra' => ['po_number' => 'PO-77']]) === null);
check('text that is not a number is refused in a number field', $svc->validate('invoice', ['extra' => ['po_number' => 'x', 'boxes' => 'many']]) !== null);
check('a number is accepted', $svc->validate('invoice', ['extra' => ['po_number' => 'x', 'boxes' => '12.5']]) === null);
check('a date that is not a date is refused', $svc->validate('invoice', ['extra' => ['po_number' => 'x', 'delivered_on' => '31/02/2026']]) !== null);
check('a real date is accepted', $svc->validate('invoice', ['extra' => ['po_number' => 'x', 'delivered_on' => '2026-12-07']]) === null);
check('a choice outside the list is refused', $svc->validate('invoice', ['extra' => ['po_number' => 'x', 'region' => 'West']]) !== null);
check('a choice from the list is accepted', $svc->validate('invoice', ['extra' => ['po_number' => 'x', 'region' => 'South']]) === null);
check('another entity is not asked for the invoice field', $svc->validate('party', []) === null);
check('empty optional fields are fine', $svc->validate('invoice', ['extra' => ['po_number' => 'x', 'boxes' => '', 'delivered_on' => '', 'region' => '']]) === null);

// --- saving and reading back
$svc->saveValues('invoice', 5, ['extra' => ['po_number' => 'PO-77', 'boxes' => '3', 'region' => 'East', 'unknown_code' => 'nope']]);
$v = $svc->valuesFor('invoice', 5);
check('values are stored against the invoice', ($v['po_number'] ?? '') === 'PO-77' && ($v['boxes'] ?? '') === '3' && ($v['region'] ?? '') === 'East');
check('a code that is not a defined field is not stored', !isset($v['unknown_code']));
$svc->saveValues('invoice', 5, ['extra' => ['po_number' => 'PO-78']]);
$v = $svc->valuesFor('invoice', 5);
check('saving again replaces, never doubles', ($v['po_number'] ?? '') === 'PO-78' && (int)$c->query("SELECT COUNT(*) FROM custom_extrafield_values WHERE element_id=5 AND field_code='po_number'")->fetch_row()[0] === 1);
check('another invoice has its own values', $svc->valuesFor('invoice', 6) === []);
$svc->saveValues('invoice', 5, []);
check('a form that did not send the extra fields leaves stored values alone', ($svc->valuesFor('invoice', 5)['po_number'] ?? '') === 'PO-78');

// --- the form inputs and the read-only view
$html = $svc->inputsHtml('invoice', ['po_number' => 'PO-78', 'region' => 'East']);
check('the form gets an input per field, named extra[code]', strpos($html, 'name="extra[po_number]"') !== false && strpos($html, 'name="extra[boxes]"') !== false);
check('a required field is marked required', preg_match('/name="extra\[po_number\]"[^>]*required/', $html) === 1);
check('the stored value is filled in', strpos($html, 'value="PO-78"') !== false);
check('a choice field is a dropdown with the stored choice selected', strpos($html, '<select') !== false && preg_match('/<option value="East" selected/', $html) === 1);
check('a number field is a number input, a date field a date input', strpos($html, 'type="number"') !== false && strpos($html, 'type="date"') !== false);
$evil = $svc->inputsHtml('invoice', ['po_number' => '"><script>alert(1)</script>']);
check('stored text is escaped in the form', strpos($evil, '<script>') === false);
check('no fields for an entity gives nothing', $svc->inputsHtml('asset', []) === '');
$rows = $svc->displayRows('invoice', 5);
check('the view lists label and value, in the order the fields were made, for fields that have a value', $rows === [['label' => 'Customer PO number', 'value' => 'PO-78'], ['label' => 'Region', 'value' => 'East'], ['label' => 'Boxes', 'value' => '3']]);

$svc->saveValues('invoice', 5, ['extra' => ['delivered_on' => '2026-12-05']]);
$dr = array_column($svc->displayRows('invoice', 5), 'value', 'label');
check('a date shows the way the rest of the app shows dates (05 Dec 2026)', ($dr['Delivered on'] ?? '') === '05 Dec 2026');
check('the date is still stored as YYYY-MM-DD for the form', ($svc->valuesFor('invoice', 5)['delivered_on'] ?? '') === '2026-12-05');

// --- the helpers pages call, given the page's own connection and settings (no container set up)
$st = new SystemSettings();
$fb = \App\Services\ExtrafieldService::formBlock('invoice', 5, $c, $st);
check('a page can build the form block from its own connection and settings', strpos($fb, 'name="extra[po_number]"') !== false && strpos($fb, 'value="PO-78"') !== false);
$vb = \App\Services\ExtrafieldService::viewBlock('invoice', 5, $c, $st);
check('a page can build the view block the same way', strpos($vb, 'Customer PO number') !== false && strpos($vb, 'PO-78') !== false);
check('an entity with no fields gives an empty block', \App\Services\ExtrafieldService::formBlock('asset', 0, $c, $st) === '' && \App\Services\ExtrafieldService::viewBlock('asset', 1, $c, $st) === '');

// --- wrapped around a save
$_POST = [];
$ran = 0;
$out = json_decode($svc->around('invoice', ['extra' => ['po_number' => '']], function () use (&$ran) { $ran++; return json_encode(['status' => 'success', 'id' => 9]); }), true);
check('a save is stopped before it runs when a required field was sent empty', $ran === 0 && $out['status'] === 'failed' && strpos($out['msg'], 'Customer PO number') !== false);
$out = json_decode($svc->around('invoice', [], function () use (&$ran) { $ran++; return json_encode(['status' => 'success', 'id' => 8]); }), true);
check('a form that cannot show the fields (quick add) is not blocked by them', $ran === 1 && $out['status'] === 'success');
$ran = 0;
$out = json_decode($svc->around('invoice', ['extra' => ['po_number' => 'PO-9']], function () use (&$ran) { $ran++; return json_encode(['status' => 'success', 'id' => 9, 'msg' => 'ok']); }), true);
check('a good save runs and stores the values against the new id', $ran === 1 && $out['status'] === 'success' && ($svc->valuesFor('invoice', 9)['po_number'] ?? '') === 'PO-9');
$out = json_decode($svc->around('invoice', ['extra' => ['po_number' => 'PO-10']], fn () => json_encode(['status' => 'failed', 'msg' => 'nope'])), true);
check('a save that failed stores nothing', $out['status'] === 'failed' && $c->query("SELECT COUNT(*) FROM custom_extrafield_values WHERE field_value='PO-10'")->fetch_row()[0] == 0);
exit($GLOBALS['nv_fail'] ? 1 : 0);
