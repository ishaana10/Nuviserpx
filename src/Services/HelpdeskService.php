<?php

declare(strict_types=1);

namespace App\Services;

/** Helpdesk tickets: create/update and staff replies, with SLA transitions. Moved verbatim out of Master. */
class HelpdeskService
{
    private \mysqli $conn;
    private \SystemSettings $settings;
    private \App\Core\Container $container;

    public function __construct(\mysqli $conn, \SystemSettings $settings)
    {
        $this->conn = $conn;
        $this->settings = $settings;
        $this->container = \App\Core\Container::getInstance();
    }

    public function save_ticket()
    {
        foreach (['subject', 'id', 'party_id', 'priority', 'status', 'assigned_to', 'initial_message'] as $k) {
            if (isset($_POST[$k]) && !is_scalar($_POST[$k])) {
                return json_encode(['status' => 'failed', 'msg' => 'Some of the details are not in a valid form. Check them and try again.']);
            }
        }
        foreach (['id', 'party_id', 'assigned_to'] as $k) {
            if (isset($_POST[$k]) && trim((string)$_POST[$k]) !== '' && !ctype_digit(trim((string)$_POST[$k]))) {
                return json_encode(['status' => 'failed', 'msg' => 'Some of the details are not in a valid form. Check them and try again.']);
            }
        }
        $tenant_id = $this->settings->active_tenant_id();
        $user_id = $this->settings->userdata('id');
        $subject = $_POST['subject'] ?? null;
        $id = $_POST['id'] ?? null;
        $party_id = $_POST['party_id'] ?? null;
        $priority = $_POST['priority'] ?? null;
        $status = $_POST['status'] ?? null;
        $assigned_to = $_POST['assigned_to'] ?? null;
        $initial_message = $_POST['initial_message'] ?? null;

        $subject = trim((string)$subject);
        if ($subject === '') {
            return json_encode(['status' => 'failed', 'msg' => 'Ticket Subject is required.']);
        }
        if (mb_strlen($subject) > 250) {
            return json_encode(['status' => 'failed', 'msg' => 'The subject can be at most 250 characters.']);
        }
        if (mb_strlen((string)$initial_message) > 5000) {
            return json_encode(['status' => 'failed', 'msg' => 'The message can be at most 5000 characters.']);
        }
        if ($priority !== null && $priority !== '' && !in_array((string)$priority, ['low', 'medium', 'high', 'urgent'], true)) {
            return json_encode(['status' => 'failed', 'msg' => 'Choose a priority from the list.']);
        }
        if ($status !== null && $status !== '' && !in_array((string)$status, ['new', 'in_progress', 'waiting_client', 'resolved', 'closed'], true)) {
            return json_encode(['status' => 'failed', 'msg' => 'Choose a status from the list.']);
        }
        $priority = $priority === '' ? null : $priority;
        $status = $status === '' ? null : $status;
        $tid = (int)$tenant_id;
        if (!empty($party_id)) {
            $pq = $this->conn->prepare("SELECT 1 FROM `party_list` WHERE id = ? AND tenant_id = ? AND delete_flag = 0");
            $pid = (int)$party_id;
            $pq->bind_param('ii', $pid, $tid);
            $pq->execute();
            if ($pq->get_result()->num_rows === 0) {
                return json_encode(['status' => 'failed', 'msg' => 'That customer was not found.']);
            }
        }
        if (!empty($assigned_to)) {
            $uq = $this->conn->prepare("SELECT 1 FROM `users` WHERE id = ? AND (tenant_id = ? OR type = 1)");
            $uid = (int)$assigned_to;
            $uq->bind_param('ii', $uid, $tid);
            $uq->execute();
            if ($uq->get_result()->num_rows === 0) {
                return json_encode(['status' => 'failed', 'msg' => 'That person was not found.']);
            }
        }

        $target_id = !empty($id) ? intval($id) : 0;
        if ($target_id > 0) {
            $eq = $this->conn->prepare("SELECT 1 FROM `tickets` WHERE id = ? AND tenant_id = ?");
            $eq->bind_param('ii', $target_id, $tid);
            $eq->execute();
            if ($eq->get_result()->num_rows === 0) {
                return json_encode(['status' => 'failed', 'msg' => 'Ticket not found.']);
            }
        }
        if ($target_id <= 0) {
            $code = \App\Services\SequenceService::documentNo($this->conn, (int)$tenant_id, 'tickets', 'ticket_code', 'TCK-' . date('Ym') . '-', 'ticket-' . date('Ym'));
            $data = " `tenant_id` = '{$tenant_id}' ";
            $data .= ", `ticket_code` = '{$code}' ";
            $data .= ", `subject` = '{$this->conn->real_escape_string($subject)}' ";
            $data .= ", `party_id` = " . (!empty($party_id) ? intval($party_id) : "NULL") . " ";
            $data .= ", `priority` = '{$this->conn->real_escape_string($priority ?? 'medium')}' ";
            $data .= ", `status` = '{$this->conn->real_escape_string($status ?? 'new')}' ";
            $data .= ", `assigned_to` = " . (!empty($assigned_to) ? intval($assigned_to) : "NULL") . " ";
            $data .= ", `created_by` = '{$user_id}' ";

            $save = $this->conn->query("INSERT INTO `tickets` SET {$data}");
            if ($save) {
                $ticket_id = $this->conn->insert_id;
                if (!empty($initial_message)) {
                    $msg = $this->conn->real_escape_string($initial_message);
                    $this->conn->query("INSERT INTO `ticket_messages` (`ticket_id`, `user_id`, `message`) VALUES ('{$ticket_id}', '{$user_id}', '{$msg}')");
                }
                $this->settings->log_audit("Created Ticket", "Helpdesk", "Ticket #{$code}: {$subject}");
                return json_encode(['status' => 'success', 'id' => $ticket_id, 'msg' => 'Ticket created successfully.']);
            }
        } else {
            $data = " `subject` = '{$this->conn->real_escape_string($subject)}' ";
            $data .= ", `party_id` = " . (!empty($party_id) ? intval($party_id) : "NULL") . " ";
            $data .= ", `priority` = '{$this->conn->real_escape_string($priority ?? 'medium')}' ";
            $data .= ", `status` = '{$this->conn->real_escape_string($status ?? 'new')}' ";
            $data .= ", `assigned_to` = " . (!empty($assigned_to) ? intval($assigned_to) : "NULL") . " ";

            $newStatus = in_array((string)($status ?? 'new'), ['new', 'in_progress', 'waiting_client', 'resolved', 'closed'], true) ? (string)($status ?? 'new') : 'new';
            $this->container->make(\App\Services\TicketSlaService::class)->applyStatus($target_id, $newStatus);
            $save = $this->conn->query("UPDATE `tickets` SET {$data} WHERE id = '{$target_id}' AND tenant_id = '{$tenant_id}'");
            if ($save) {
                return json_encode(['status' => 'success', 'id' => $target_id, 'msg' => 'Ticket updated successfully.']);
            }
        }
        return \App\Support\Db::fail($this->conn, 'Failed to save ticket.');
    }

    /** Deletes one of this company's tickets together with its replies and custom-field values. */
    public function delete_ticket(?array $post = null): string
    {
        $tenant_id = (int)$this->settings->active_tenant_id();
        $post = $post ?? $_POST;
        $id = \App\Support\Input::int($post['id'] ?? 0);
        $stmt = $this->conn->prepare("SELECT ticket_code FROM `tickets` WHERE id = ? AND tenant_id = ?");
        $stmt->bind_param('ii', $id, $tenant_id);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        if ($id <= 0 || !$row) {
            return json_encode(['status' => 'failed', 'msg' => 'Ticket not found.']);
        }
        $this->conn->begin_transaction();
        try {
            foreach ([
                "DELETE FROM `ticket_messages` WHERE ticket_id = ?",
                "DELETE FROM `custom_extrafield_values` WHERE element_type = 'ticket' AND element_id = ? AND tenant_id = {$tenant_id}",
                "DELETE FROM `tickets` WHERE id = ? AND tenant_id = {$tenant_id}",
            ] as $sql) {
                $d = $this->conn->prepare($sql);
                $d->bind_param('i', $id);
                $d->execute();
            }
            $this->conn->commit();
        } catch (\Throwable $e) {
            $this->conn->rollback();
            return json_encode(['status' => 'failed', 'msg' => 'The ticket could not be deleted.']);
        }
        $this->settings->log_audit('Deleted ticket', 'Tickets', (string)$row['ticket_code']);
        $this->settings->set_flashdata('success', 'Ticket deleted.');
        return json_encode(['status' => 'success', 'msg' => 'Ticket deleted.']);
    }

    public function reply_ticket()
    {
        foreach (['ticket_id', 'message', 'status'] as $k) {
            if (isset($_POST[$k]) && !is_scalar($_POST[$k])) {
                return json_encode(['status' => 'failed', 'msg' => 'Some of the details are not in a valid form. Check them and try again.']);
            }
        }
        if (isset($_POST['ticket_id']) && trim((string)$_POST['ticket_id']) !== '' && !ctype_digit(trim((string)$_POST['ticket_id']))) {
            return json_encode(['status' => 'failed', 'msg' => 'Ticket not found.']);
        }
        $tenant_id = $this->settings->active_tenant_id();
        $user_id = $this->settings->userdata('id');
        $ticket_id = $_POST['ticket_id'] ?? null;
        $message = $_POST['message'] ?? null;
        $status = $_POST['status'] ?? null;

        $t_id = intval($ticket_id ?? 0);
        $message = trim((string)$message);
        if ($t_id <= 0 || $message === '') {
            return json_encode(['status' => 'failed', 'msg' => 'Message content is required.']);
        }
        if (mb_strlen($message) > 5000) {
            return json_encode(['status' => 'failed', 'msg' => 'The message can be at most 5000 characters.']);
        }
        if ((string)$status !== '' && !in_array((string)$status, ['new', 'in_progress', 'waiting_client', 'resolved', 'closed'], true)) {
            return json_encode(['status' => 'failed', 'msg' => 'Choose a status from the list.']);
        }

        // The ticket has to belong to this company.
        $own = $this->conn->query("SELECT 1 FROM `tickets` WHERE id = '{$t_id}' AND tenant_id = '{$tenant_id}'");
        if (!$own || $own->num_rows === 0) {
            return json_encode(['status' => 'failed', 'msg' => 'Ticket not found.']);
        }
        $msg = $this->conn->real_escape_string($message);
        $save = $this->conn->query("INSERT INTO `ticket_messages` (`ticket_id`, `user_id`, `message`) VALUES ('{$t_id}', '{$user_id}', '{$msg}')");

        if ($save) {
            $sla = $this->container->make(\App\Services\TicketSlaService::class);
            $sla->markFirstResponse($t_id);
            if (!empty($status) && in_array((string)$status, ['new', 'in_progress', 'waiting_client', 'resolved', 'closed'], true)) {
                $sla->applyStatus($t_id, (string)$status);
                $st = $this->conn->real_escape_string($status);
                $this->conn->query("UPDATE `tickets` SET `status` = '{$st}' WHERE id = '{$t_id}' AND tenant_id = '{$tenant_id}'");
            }
            return json_encode(['status' => 'success', 'msg' => 'Reply posted successfully.']);
        }
        return json_encode(['status' => 'failed', 'msg' => 'Failed to post reply.']);
    }

    /* Dolibarr Inspired Contract Methods */

}
