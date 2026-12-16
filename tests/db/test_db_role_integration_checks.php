<?php
// Roles, API keys, webhooks and workflows: single values where a single value belongs (a list used to be named
// "Array", or to edit nothing while saying it worked), names/descriptions that fit (refused, not cut or errored),
// a status of 0 or 1 only, and a refused request changes nothing.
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
(new \App\Database\LegacySchemaCatchup($c))->run();
$S = new SystemSettings();
$j = fn($x) => json_decode($x, true);
$run = function (callable $f) use ($j) { try { return $j($f()); } catch (\Throwable $e) { return ['status' => 'CRASH ' . $e->getMessage()]; } };
$count = fn(string $t) => (int)$c->query("SELECT COUNT(*) FROM `$t`")->fetch_row()[0];

// Roles
$roles = new \App\Services\RoleService($c, $S);
$role = fn(array $o = []) => $run(fn() => $roles->saveRole(array_replace(['name' => 'Clerk', 'description' => 'd', 'permissions' => [], 'status' => '1'], $o)));
$n0 = $count('roles');
foreach (['name', 'description', 'status', 'id'] as $f) check("role: a list as $f is refused", ($role([$f => ['x']])['status'] ?? '') === 'failed' && $count('roles') === $n0);
check('role: a name over 150 characters is refused', ($role(['name' => str_repeat('n', 151)])['status'] ?? '') === 'failed' && $count('roles') === $n0);
check('role: a status of 7 is refused', ($role(['status' => '7'])['status'] ?? '') === 'failed' && $count('roles') === $n0);
check('role: a good role is saved', ($role()['status'] ?? '') === 'success' && $count('roles') === $n0 + 1);
$rid = (int)$c->query("SELECT id FROM roles WHERE name='Clerk'")->fetch_row()[0];
check('role: editing a role that does not exist is refused', ($role(['id' => '99999', 'name' => 'Ghost'])['status'] ?? '') === 'failed' && $count('roles') === $n0 + 1);
check('role: a good edit works', ($role(['id' => (string)$rid, 'name' => 'Senior Clerk'])['status'] ?? '') === 'success' && $c->query("SELECT name FROM roles WHERE id=$rid")->fetch_row()[0] === 'Senior Clerk');

// API keys
$keyp = ['name' => 'Shop app', 'permissions' => [\App\Support\ApiKey::SCOPES[0]], 'status' => '1'];
$ak = fn(array $o = []) => $run(fn() => $roles->saveApiKey(array_replace($keyp, $o)));
$k0 = $count('api_keys');
foreach (['name', 'status', 'id'] as $f) check("api key: a list as $f is refused", ($ak([$f => ['x']])['status'] ?? '') === 'failed' && $count('api_keys') === $k0);
check('api key: a name over 150 characters is refused', ($ak(['name' => str_repeat('n', 151)])['status'] ?? '') === 'failed' && $count('api_keys') === $k0);
check('api key: a status of 7 is refused', ($ak(['status' => '7'])['status'] ?? '') === 'failed' && $count('api_keys') === $k0);
check('api key: editing a key that does not exist is refused', ($ak(['id' => '99999'])['status'] ?? '') === 'failed');
check('api key: a good key is created', ($ak()['status'] ?? '') === 'success' && $count('api_keys') === $k0 + 1);

// Webhooks
$ig = new \App\Services\IntegrationService($c, $S);
$ev = \App\Support\IntegrationEvents::all();
$event = is_array($ev) ? (array_key_first($ev) !== 0 ? array_key_first($ev) : reset($ev)) : 'invoice.created';
$wh = fn(array $o = []) => $run(fn() => $ig->saveWebhook(array_replace(['name' => 'Hook', 'event' => $event, 'target_url' => 'https://example.com/hook', 'secret_token' => 'abc', 'status' => '1', 'max_retries' => '3'], $o)));
$w0 = $count('webhooks');
foreach (['name', 'event', 'target_url', 'secret_token', 'status', 'id'] as $f) check("webhook: a list as $f is refused", ($wh([$f => ['x']])['status'] ?? '') === 'failed' && $count('webhooks') === $w0);
check('webhook: a name over 150 characters is refused', ($wh(['name' => str_repeat('n', 151)])['status'] ?? '') === 'failed' && $count('webhooks') === $w0);
check('webhook: a secret over 100 characters is refused', ($wh(['secret_token' => str_repeat('s', 101)])['status'] ?? '') === 'failed' && $count('webhooks') === $w0);
check('webhook: a URL over 255 characters is refused', ($wh(['target_url' => 'https://example.com/' . str_repeat('p', 250)])['status'] ?? '') === 'failed' && $count('webhooks') === $w0);
check('webhook: a status of 7 is refused', ($wh(['status' => '7'])['status'] ?? '') === 'failed' && $count('webhooks') === $w0);
check('webhook: editing one that does not exist is refused', ($wh(['id' => '99999'])['status'] ?? '') === 'failed' && $count('webhooks') === $w0);

// Workflows
$acts = json_encode([['type' => 'send_email', 'to' => 'a@example.com', 'subject' => 's', 'body' => 'b']]);
$wf = fn(array $o = []) => $run(fn() => $ig->saveWorkflow(array_replace(['name' => 'Flow', 'description' => 'd', 'trigger_event' => $event, 'match_type' => 'all', 'status' => '1', 'conditions' => '[]', 'actions' => $acts], $o)));
$f0 = $count('workflows');
foreach (['name', 'description', 'trigger_event', 'match_type', 'status', 'id', 'actions', 'conditions'] as $f) check("workflow: a list as $f is refused", ($wf([$f => ['x']])['status'] ?? '') === 'failed' && $count('workflows') === $f0);
check('workflow: a name over 150 characters is refused', ($wf(['name' => str_repeat('n', 151)])['status'] ?? '') === 'failed' && $count('workflows') === $f0);
check('workflow: a description over 255 characters is refused', ($wf(['description' => str_repeat('d', 256)])['status'] ?? '') === 'failed' && $count('workflows') === $f0);
check('workflow: an unknown match type is refused', ($wf(['match_type' => 'some'])['status'] ?? '') === 'failed' && $count('workflows') === $f0);
check('workflow: a status of 7 is refused', ($wf(['status' => '7'])['status'] ?? '') === 'failed' && $count('workflows') === $f0);
check('workflow: editing one that does not exist is refused', ($wf(['id' => '99999'])['status'] ?? '') === 'failed' && $count('workflows') === $f0);
check('workflow: a good one is saved', ($wf()['status'] ?? '') === 'success' && $count('workflows') === $f0 + 1);
exit($GLOBALS['nv_fail'] ? 1 : 0);
