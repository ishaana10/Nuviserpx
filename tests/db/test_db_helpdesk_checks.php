<?php
// Helpdesk: single values where one belongs (a list used to edit or delete ticket 1, or crash the reply), text that
// fits its column (refused, not cut short), blank replies refused, unlisted status refused, plain-number SLA hours.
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
[$sv, $su, $sp] = nv_db_server();
foreach (['DB_SERVER' => $sv, 'DB_USERNAME' => $su, 'DB_PASSWORD' => $sp, 'DB_NAME' => $db] as $k => $v) { if (!defined($k)) define($k, $v); }
(new \App\Database\LegacySchemaCatchup($c))->run();
$c->query("INSERT INTO users (id, firstname, lastname, username, password) VALUES (1,'A','B','u','x')");
$s = new SystemSettings();
$ct = \App\Core\Container::getInstance();
$ct->singleton(\mysqli::class, $c);
$ct->singleton(\SystemSettings::class, $s);
$svc = new \App\Services\HelpdeskService($c, $s);
$run = function (callable $f) { try { return json_decode($f(), true); } catch (\Throwable $e) { return ['status' => 'CRASH ' . $e->getMessage()]; } };
$st = fn($r) => $r['status'] ?? '';
$count = fn(string $t) => (int)$c->query("SELECT COUNT(*) FROM `$t`")->fetch_row()[0];
$ok = ['subject' => 'Printer down', 'priority' => 'high', 'status' => 'new'];
$save = fn(array $o = []) => $run(function () use ($svc, $ok, $o) { $_POST = array_replace($ok, $o); return $svc->save_ticket(); });

$n0 = $count('tickets');
foreach (['subject', 'id', 'party_id', 'priority', 'status', 'assigned_to', 'initial_message'] as $f) {
    check("ticket: a list as $f is refused", $st($save([$f => ['x']])) === 'failed' && $count('tickets') === $n0);
}
check('ticket: a subject over 250 characters is refused', $st($save(['subject' => str_repeat('s', 251)])) === 'failed' && $count('tickets') === $n0);
check('ticket: an opening message over 5000 characters is refused', $st($save(['initial_message' => str_repeat('m', 5001)])) === 'failed' && $count('tickets') === $n0);
check('ticket: a good one saves', $st($save(['initial_message' => 'Hello'])) === 'success' && $count('tickets') === $n0 + 1);
$tid = (int)$c->query("SELECT MAX(id) FROM tickets")->fetch_row()[0];

$rep = fn(array $o = []) => $run(function () use ($svc, $tid, $o) { $_POST = array_replace(['ticket_id' => (string)$tid, 'message' => 'On it', 'status' => ''], $o); return $svc->reply_ticket(); });
$m0 = $count('ticket_messages');
foreach (['ticket_id', 'message', 'status'] as $f) {
    check("reply: a list as $f is refused", $st($rep([$f => ['x']])) === 'failed' && $count('ticket_messages') === $m0);
}
check('reply: a blank or spaces-only message is refused', $st($rep(['message' => '   '])) === 'failed' && $count('ticket_messages') === $m0);
check('reply: a message over 5000 characters is refused', $st($rep(['message' => str_repeat('m', 5001)])) === 'failed' && $count('ticket_messages') === $m0);
check('reply: an unlisted status is refused, not ignored', $st($rep(['status' => 'done-ish'])) === 'failed' && $count('ticket_messages') === $m0);
check('reply: a good reply with a status saves', $st($rep(['status' => 'in_progress'])) === 'success' && $count('ticket_messages') === $m0 + 1);

$del = fn($id) => $run(fn() => $svc->delete_ticket(['id' => $id]));
check('delete: a list as the id deletes nothing', $st($del(['x'])) === 'failed' && $count('tickets') === $n0 + 1);
check('delete: a good delete works', $st($del((string)$tid)) === 'success' && $count('tickets') === $n0);

// SLA targets
$sla = new \App\Services\TicketSlaService($c, $s);
$goodHours = array_fill_keys(\App\Services\TicketSlaService::PRIORITIES, '2');
$goodResolve = array_fill_keys(\App\Services\TicketSlaService::PRIORITIES, '100');
$p0 = \App\Services\TicketSlaService::PRIORITIES[0];
$sv = fn(array $r, array $x) => $run(fn() => $sla->savePolicies(['response' => $r, 'resolve' => $x]));
check('SLA: 1e1 and 0x10 hours are refused (plain numbers only)', $st($sv([$p0 => '1e1'] + $goodHours, $goodResolve)) === 'failed' && $st($sv($goodHours, [$p0 => '0x10'] + $goodResolve)) === 'failed');
check('SLA: a list for one priority is refused', $st($sv([$p0 => ['2']] + $goodHours, $goodResolve)) === 'failed');
check('SLA: good targets save', $st($sv($goodHours, $goodResolve)) === 'success');
exit($GLOBALS['nv_fail'] ? 1 : 0);
