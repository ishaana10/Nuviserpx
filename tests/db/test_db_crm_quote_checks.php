<?php
// CRM deals, follow-ups and contacts, and quote decline: single values where one belongs (a list used to become
// record 1 or the text "Array"), text that fits its column (refused, not cut short), unlisted options and
// impossible values refused, and a missing record reported instead of "saved/deleted".
require __DIR__ . '/_harness.php';
class SystemSettings {
    public function active_tenant_id() { return 1; }
    public function userdata($k = '') { return $k === 'id' ? 1 : null; }
    public function is_super_admin() { return true; }
    public function can_access($p) { return true; }
    public function log_audit(...$a) {}
    public function set_flashdata(...$a) {}
    public function base_currency($t = null) { return 'FJD'; }
}
[$c, $db] = nv_fresh_db();
(new \App\Database\LegacySchemaCatchup($c))->run();
$c->query("INSERT INTO users (id, firstname, lastname, username, password) VALUES (1,'A','B','u','x')");
$svc = new \App\Services\CrmService($c, new SystemSettings());
$run = function (callable $f) { try { return json_decode($f(), true); } catch (\Throwable $e) { return ['status' => 'CRASH ' . $e->getMessage()]; } };
$st = fn($r) => $r['status'] ?? '';
$count = fn(string $t) => (int)$c->query("SELECT COUNT(*) FROM `$t`")->fetch_row()[0];

// Deals
$ok = ['title' => 'Big deal', 'amount' => '1500', 'stage' => 'qualification', 'expected_close_date' => '2027-01-15'];
$opp = fn(array $o = []) => $run(fn() => $svc->saveOpportunity(array_replace($ok, $o)));
$n0 = $count('crm_opportunities');
foreach (['title', 'amount', 'stage', 'party_id', 'probability', 'expected_close_date', 'notes', 'id', 'lead_source', 'lost_reason', 'contact_id'] as $f) {
    check("deal: a list as $f is refused", $st($opp([$f => ['x']])) === 'failed' && $count('crm_opportunities') === $n0);
}
check('deal: a title over 250 characters is refused', $st($opp(['title' => str_repeat('t', 251)])) === 'failed' && $count('crm_opportunities') === $n0);
check('deal: an unknown stage is refused, not turned into qualification', $st($opp(['stage' => 'banana'])) === 'failed' && $count('crm_opportunities') === $n0);
check('deal: an unknown lead source is refused', $st($opp(['lead_source' => 'telepathy'])) === 'failed' && $count('crm_opportunities') === $n0);
check('deal: a probability that is text, negative or over 100 is refused', $st($opp(['probability' => 'abc'])) === 'failed' && $st($opp(['probability' => '-5'])) === 'failed' && $st($opp(['probability' => '150'])) === 'failed' && $st($opp(['probability' => '1e2'])) === 'failed' && $count('crm_opportunities') === $n0);
check('deal: an amount too big for the column is refused', $st($opp(['amount' => '99999999999'])) === 'failed' && $count('crm_opportunities') === $n0);
check('deal: editing one that does not exist is refused', $st($opp(['id' => '99999'])) === 'failed' && $count('crm_opportunities') === $n0);
check('deal: a good deal still saves (blank probability, 0 and 100 are fine)', $st($opp()) === 'success' && $st($opp(['probability' => '0'])) === 'success' && $st($opp(['probability' => '100'])) === 'success');
$oid = (int)$c->query("SELECT MIN(id) FROM crm_opportunities")->fetch_row()[0];
check('deal: moving one that does not exist is refused', $st($run(fn() => $svc->moveStage(99999, 'won'))) === 'failed');
check('deal: moving a real one works', $st($run(fn() => $svc->moveStage($oid, 'proposal'))) === 'success');
check('deal: deleting one that does not exist is refused', $st($run(fn() => $svc->deleteOpportunity(99999))) === 'failed');

// Follow-ups
$aok = ['opportunity_id' => (string)$oid, 'type' => 'call', 'subject' => 'Ring them', 'due_date' => '2027-01-10'];
$act = fn(array $o = []) => $run(fn() => $svc->saveActivity(array_replace($aok, $o)));
$a0 = $count('crm_activities');
foreach (['opportunity_id', 'type', 'subject', 'due_date', 'notes', 'id'] as $f) {
    check("follow-up: a list as $f is refused", $st($act([$f => ['x']])) === 'failed' && $count('crm_activities') === $a0);
}
check('follow-up: a subject over 250 characters is refused', $st($act(['subject' => str_repeat('s', 251)])) === 'failed' && $count('crm_activities') === $a0);
check('follow-up: an unknown type is refused', $st($act(['type' => 'smoke signal'])) === 'failed' && $count('crm_activities') === $a0);
check('follow-up: 31 February and text as a due date are refused', $st($act(['due_date' => '2027-02-31'])) === 'failed' && $st($act(['due_date' => 'soon'])) === 'failed' && $count('crm_activities') === $a0);
check('follow-up: editing one that does not exist is refused', $st($act(['id' => '99999'])) === 'failed' && $count('crm_activities') === $a0);
check('follow-up: a good one saves (blank date fine)', $st($act()) === 'success' && $st($act(['due_date' => ''])) === 'success');
check('follow-up: deleting one that does not exist is refused', $st($run(fn() => $svc->deleteActivity(99999))) === 'failed');

// Contacts
$cok = ['name' => 'Ana Ravu', 'email' => 'ana@example.com', 'phone' => '999 1234'];
$con = fn(array $o = []) => $run(fn() => $svc->saveContact(array_replace($cok, $o)));
$k0 = $count('crm_contacts');
foreach (['name', 'job_title', 'email', 'phone', 'notes', 'id', 'party_id', 'is_primary'] as $f) {
    check("contact: a list as $f is refused", $st($con([$f => ['x']])) === 'failed' && $count('crm_contacts') === $k0);
}
check('contact: over-long name, job title, email, phone and notes are refused, not cut short',
    $st($con(['name' => str_repeat('n', 151)])) === 'failed' && $st($con(['job_title' => str_repeat('j', 101)])) === 'failed'
    && $st($con(['email' => str_repeat('e', 145) . '@x.com'])) === 'failed' && $st($con(['phone' => str_repeat('1', 51)])) === 'failed'
    && $st($con(['notes' => str_repeat('n', 501)])) === 'failed' && $count('crm_contacts') === $k0);
check('contact: editing one that does not exist is refused', $st($con(['id' => '99999'])) === 'failed' && $count('crm_contacts') === $k0);
check('contact: a good one saves', $st($con()) === 'success' && $count('crm_contacts') === $k0 + 1);

// Quote decline reason
$q = new \App\Services\QuotationService($c, new SystemSettings());
$r = $run(fn() => $q->decline(99999, str_repeat('r', 251)));
check('quote: a decline reason over 250 characters is refused for its length, not cut short', $st($r) === 'failed' && stripos($r['msg'] ?? '', '250') !== false);
exit($GLOBALS['nv_fail'] ? 1 : 0);
