<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\IntegrationEvents;
use mysqli;
use SystemSettings;

/**
 * CRUD backend for the Webhooks + Workflow admin UI.
 * Called from Master.php (classes/Master.php?f=...).
 */
class IntegrationService
{
    public function __construct(
        private readonly mysqli $conn,
        private readonly SystemSettings $settings
    ) {}

    /* ------------------------------------------------------------ Webhooks */

    /** @param array<string,mixed> $post */
    public function saveWebhook(array $post): string
    {
        $tenant_id = $this->settings->active_tenant_id();
        $user_id = (int)$this->settings->userdata('id');
        $id = !empty($post['id']) ? (int)$post['id'] : 0;

        $name = $this->conn->real_escape_string(trim((string)($post['name'] ?? '')));
        $event = trim((string)($post['event'] ?? ''));
        $url = trim((string)($post['target_url'] ?? ''));
        $secret = trim((string)($post['secret_token'] ?? ''));
        $status = isset($post['status']) ? (int)$post['status'] : 1;
        $retriesText = trim((string)($post['max_retries'] ?? ''));
        if ($retriesText !== '' && (!ctype_digit($retriesText) || (int)$retriesText > 10)) {
            return json_encode(['status' => 'failed', 'msg' => 'Retries must be a whole number from 0 to 10.']);
        }
        $max_retries = $retriesText === '' ? 5 : (int)$retriesText;

        if (!IntegrationEvents::exists($event)) {
            return json_encode(['status' => 'failed', 'msg' => 'Please choose a valid event to subscribe to.']);
        }
        if (($problem = \App\Support\UrlGuard::problem($url)) !== null) {
            return json_encode(['status' => 'failed', 'msg' => $problem]);
        }
        if ($secret === '') {
            $secret = bin2hex(random_bytes(16));
        }

        $event_esc = $this->conn->real_escape_string($event);
        $url_esc = $this->conn->real_escape_string($url);
        $secret_esc = $this->conn->real_escape_string($secret);

        if ($id === 0) {
            $sql = "INSERT INTO `webhooks` SET
                `tenant_id` = '{$tenant_id}', `name` = '{$name}', `event` = '{$event_esc}',
                `target_url` = '{$url_esc}', `secret_token` = '{$secret_esc}', `status` = '{$status}',
                `max_retries` = '{$max_retries}', `created_by` = '{$user_id}'";
        } else {
            $sql = "UPDATE `webhooks` SET
                `name` = '{$name}', `event` = '{$event_esc}', `target_url` = '{$url_esc}',
                `secret_token` = '{$secret_esc}', `status` = '{$status}', `max_retries` = '{$max_retries}'
                WHERE id = '{$id}' AND tenant_id = '{$tenant_id}'";
        }

        if ($this->conn->query($sql)) {
            $this->settings->log_audit($id === 0 ? 'Created Webhook' : 'Updated Webhook', 'Integrations', "Event: {$event}");
            $this->settings->set_flashdata('success', $id === 0 ? ' Webhook created.' : ' Webhook updated.');
            return json_encode(['status' => 'success']);
        }
        return \App\Support\Db::fail($this->conn, 'Could not save webhook.');
    }

    public function deleteWebhook(int $id): string
    {
        $tenant_id = $this->settings->active_tenant_id();
        if ($this->conn->query("DELETE FROM `webhooks` WHERE id = '{$id}' AND tenant_id = '{$tenant_id}'")) {
            $this->settings->set_flashdata('success', ' Webhook deleted.');
            return json_encode(['status' => 'success']);
        }
        return \App\Support\Db::fail($this->conn);
    }

    public function testWebhook(int $id): string
    {
        $tenant_id = $this->settings->active_tenant_id();
        $result = (new WebhookService($this->conn))->sendTest($id, $tenant_id);
        $msg = $result['outcome'] === 'delivered'
            ? 'Test delivery succeeded (2xx response).'
            : 'Test delivery did not succeed — check the delivery log for details.';
        return json_encode(['status' => $result['status'], 'msg' => $msg, 'outcome' => $result['outcome']]);
    }

    /* ----------------------------------------------------------- Workflows */

    /** @param array<string,mixed> $post */
    public function saveWorkflow(array $post): string
    {
        $tenant_id = $this->settings->active_tenant_id();
        $user_id = (int)$this->settings->userdata('id');
        foreach (['id', 'name', 'description', 'trigger_event', 'match_type', 'conditions', 'actions', 'status'] as $k) {
            if (isset($post[$k]) && !is_scalar($post[$k])) {
                return json_encode(['status' => 'failed', 'msg' => 'Some of the details are not in a valid form. Check them and try again.']);
            }
        }
        if (isset($post['id']) && $post['id'] !== '' && !ctype_digit(trim((string)$post['id']))) {
            return json_encode(['status' => 'failed', 'msg' => 'Workflow not found.']);
        }
        if (isset($post['status']) && $post['status'] !== '' && !in_array((string)$post['status'], ['0', '1'], true)) {
            return json_encode(['status' => 'failed', 'msg' => 'Status must be active or inactive.']);
        }
        if (mb_strlen(trim((string)($post['name'] ?? ''))) > 150) {
            return json_encode(['status' => 'failed', 'msg' => 'The name can be at most 150 characters.']);
        }
        if (mb_strlen(trim((string)($post['description'] ?? ''))) > 255) {
            return json_encode(['status' => 'failed', 'msg' => 'The description can be at most 255 characters.']);
        }
        if (isset($post['match_type']) && $post['match_type'] !== '' && !in_array((string)$post['match_type'], ['all', 'any'], true)) {
            return json_encode(['status' => 'failed', 'msg' => 'Choose whether all or any of the conditions must match.']);
        }
        $id = !empty($post['id']) ? (int)$post['id'] : 0;
        if ($id > 0) {
            $exists = $this->conn->query("SELECT id FROM `workflows` WHERE id = '{$id}' AND tenant_id = '{$tenant_id}'");
            if (!$exists || $exists->num_rows === 0) {
                return json_encode(['status' => 'failed', 'msg' => 'Workflow not found.']);
            }
        }

        $name = $this->conn->real_escape_string(trim((string)($post['name'] ?? '')));
        $desc = $this->conn->real_escape_string(trim((string)($post['description'] ?? '')));
        $trigger = trim((string)($post['trigger_event'] ?? ''));
        $match_type = ($post['match_type'] ?? 'all') === 'any' ? 'any' : 'all';
        $status = isset($post['status']) ? (int)$post['status'] : 1;

        if ($name === '') {
            return json_encode(['status' => 'failed', 'msg' => 'Workflow name is required.']);
        }
        if (!IntegrationEvents::exists($trigger)) {
            return json_encode(['status' => 'failed', 'msg' => 'Please choose a valid trigger event.']);
        }

        // conditions / actions arrive as JSON strings from the builder.
        $conditions = $this->validateJsonArray($post['conditions'] ?? '[]');
        $actions = $this->validateJsonArray($post['actions'] ?? '[]');
        if ($actions === null) {
            return json_encode(['status' => 'failed', 'msg' => 'Actions are malformed.']);
        }
        if (count($actions) === 0) {
            return json_encode(['status' => 'failed', 'msg' => 'Add at least one action.']);
        }

        // A "call a URL" action must point at a public address. One filled in at run time ({{...}}) is checked
        // again when it runs.
        foreach ($actions as $action) {
            if (($action['type'] ?? '') === 'send_email') {
                $to = trim((string)($action['to'] ?? ''));
                if ($to !== '' && !str_contains($to, '{{') && !filter_var($to, FILTER_VALIDATE_EMAIL)) {
                    return json_encode(['status' => 'failed', 'msg' => 'The "send email" action needs a valid email address, or leave it blank to use the customer\'s.']);
                }
                continue;
            }
            if (($action['type'] ?? '') !== 'call_webhook') {
                continue;
            }
            $url = trim((string)($action['url'] ?? ''));
            if (str_contains($url, '{{')) {
                continue;
            }
            if (($problem = \App\Support\UrlGuard::problem($url)) !== null) {
                return json_encode(['status' => 'failed', 'msg' => $problem]);
            }
        }

        $cond_esc = $this->conn->real_escape_string(json_encode($conditions ?: []));
        $act_esc = $this->conn->real_escape_string(json_encode($actions));
        $trigger_esc = $this->conn->real_escape_string($trigger);

        if ($id === 0) {
            $sql = "INSERT INTO `workflows` SET
                `tenant_id` = '{$tenant_id}', `name` = '{$name}', `description` = '{$desc}',
                `trigger_event` = '{$trigger_esc}', `conditions` = '{$cond_esc}', `actions` = '{$act_esc}',
                `match_type` = '{$match_type}', `status` = '{$status}', `created_by` = '{$user_id}'";
        } else {
            $sql = "UPDATE `workflows` SET
                `name` = '{$name}', `description` = '{$desc}', `trigger_event` = '{$trigger_esc}',
                `conditions` = '{$cond_esc}', `actions` = '{$act_esc}', `match_type` = '{$match_type}', `status` = '{$status}'
                WHERE id = '{$id}' AND tenant_id = '{$tenant_id}'";
        }

        if ($this->conn->query($sql)) {
            $this->settings->log_audit($id === 0 ? 'Created Workflow' : 'Updated Workflow', 'Automation', "Name: {$name}");
            $this->settings->set_flashdata('success', $id === 0 ? ' Workflow created.' : ' Workflow updated.');
            return json_encode(['status' => 'success']);
        }
        return \App\Support\Db::fail($this->conn, 'Could not save workflow.');
    }

    public function deleteWorkflow(int $id): string
    {
        $tenant_id = $this->settings->active_tenant_id();
        if ($this->conn->query("DELETE FROM `workflows` WHERE id = '{$id}' AND tenant_id = '{$tenant_id}'")) {
            $this->settings->set_flashdata('success', ' Workflow deleted.');
            return json_encode(['status' => 'success']);
        }
        return \App\Support\Db::fail($this->conn);
    }

    public function toggleWorkflow(int $id): string
    {
        $tenant_id = $this->settings->active_tenant_id();
        $this->conn->query("UPDATE `workflows` SET `status` = IF(`status` = 1, 0, 1) WHERE id = '{$id}' AND tenant_id = '{$tenant_id}'");
        return json_encode(['status' => 'success']);
    }

    /**
     * Validate an incoming JSON array string.
     * @return array<int,mixed>|null null when invalid JSON
     */
    private function validateJsonArray(string $json): ?array
    {
        $json = trim($json);
        if ($json === '') {
            return [];
        }
        $decoded = json_decode($json, true);
        if (!is_array($decoded)) {
            return null;
        }
        return $decoded;
    }
}
