<?php
/** A support ticket can be deleted from the list: its replies and custom-field values go with it, and only the company's own tickets. */
require __DIR__ . '/_harness.php';
class SystemSettings {
    public function active_tenant_id() { return 1; }
    public function userdata($k = '') { return $k === 'id' ? 1 : ($k === 'type' ? 1 : null); }
    public function is_super_admin() { return true; }
    public function log_audit(...$a) {}
    public function set_flashdata(...$a) {}
    public function can_access($p) { return true; }
}
$_SESSION['userdata'] = ['id' => 1, 'type' => 1, 'login_type' => 1];
[$c, $db] = nv_fresh_db();
(new \App\Database\LegacySchemaCatchup($c))->run();
$c->query("INSERT INTO users (id, firstname, lastname, username, password) VALUES (1,'A','B','u','x')");
$c->query("INSERT INTO tenants (id, tenant_code, name) VALUES (2, 'T2', 'Second Co')");
$q=$c->query("INSERT INTO tickets (id, tenant_id, ticket_code, subject, priority, status, created_by) VALUES (1,1,'TCK-1','Mine','medium','new',1),(2,1,'TCK-2','Other of mine','medium','new',1),(3,2,'TCK-3','Another company','medium','new',1)");
if (!$q) { fwrite(STDERR, "fixture: " . $c->error . "\n"); }
$c->query("INSERT INTO ticket_messages (ticket_id, user_id, message) VALUES (1,1,'hello'),(1,1,'again'),(2,1,'keep me')");
$c->query("INSERT INTO custom_extrafield_values (tenant_id, element_type, element_id, field_code, field_value) VALUES (1,'ticket',1,'x','1'),(1,'ticket',2,'x','2'),(1,'invoice',1,'x','inv')");
$svc = new \App\Services\HelpdeskService($c, new SystemSettings());
$res = fn($j) => json_decode($j, true);
$n = fn($sql) => (int)$c->query($sql)->fetch_row()[0];

check('delete_ticket exists', method_exists($svc, 'delete_ticket'));
$r = $res($svc->delete_ticket(['id' => 1]));
check('deleting a ticket succeeds', ($r['status'] ?? '') === 'success');
check('the ticket is gone', $n("SELECT COUNT(*) FROM tickets WHERE id=1") === 0);
check('its replies are gone', $n("SELECT COUNT(*) FROM ticket_messages WHERE ticket_id=1") === 0);
check('its custom-field values are gone', $n("SELECT COUNT(*) FROM custom_extrafield_values WHERE element_type='ticket' AND element_id=1") === 0);
check('another ticket and its replies are untouched', $n("SELECT COUNT(*) FROM tickets WHERE id=2") === 1 && $n("SELECT COUNT(*) FROM ticket_messages WHERE ticket_id=2") === 1);
check('an invoice value with the same id is untouched', $n("SELECT COUNT(*) FROM custom_extrafield_values WHERE element_type='invoice' AND element_id=1") === 1);
$r = $res($svc->delete_ticket(['id' => 3]));
check("another company's ticket is refused", ($r['status'] ?? '') === 'failed' && $n("SELECT COUNT(*) FROM tickets WHERE id=3") === 1);
check('an unknown ticket is refused', ($res($svc->delete_ticket(['id' => 999]))['status'] ?? '') === 'failed');
exit($GLOBALS['nv_fail'] ? 1 : 0);
