<?php

declare(strict_types=1);

namespace App\Services;

/** Custom extra fields. Moved verbatim out of Master. */
class ExtrafieldService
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

    /** Entities that can carry extra fields: element_type => name shown in Settings. */
    public const ELEMENTS = ['invoice' => 'Invoice', 'party' => 'Customer / supplier', 'asset' => 'Fixed asset', 'ticket' => 'Support ticket'];
    public const TYPES = ['text', 'number', 'date', 'select'];

    public function save_extrafield()
    {
        return $this->saveField($_POST);
    }

    /** @param array<string,mixed> $p */
    public function saveField(array $p): string
    {
        foreach (['element_type', 'field_label', 'field_type', 'field_code', 'field_options', 'is_required'] as $k) {
            if (isset($p[$k]) && !is_scalar($p[$k])) {
                return json_encode(['status' => 'failed', 'msg' => 'Some of the details are not in a valid form. Check them and try again.']);
            }
        }
        $tenant_id = (int)$this->settings->active_tenant_id();
        $element_type = (string)($p['element_type'] ?? '');
        $field_label = trim((string)($p['field_label'] ?? ''));
        $field_type = (string)($p['field_type'] ?? 'text');
        $code = trim((string)preg_replace('/[^a-z0-9_]/', '', str_replace([' ', '-'], '_', strtolower(trim((string)($p['field_code'] ?? ''))))), '_');
        $options = implode(',', array_values(array_filter(array_map('trim', explode(',', (string)($p['field_options'] ?? ''))), fn ($o) => $o !== '')));
        $req = !empty($p['is_required']) ? 1 : 0;

        if ($element_type === '' || $code === '' || $field_label === '') {
            return json_encode(['status' => 'failed', 'msg' => 'Target entity, field code, and field label are required. The code can use letters, digits and underscores.']);
        }
        if (!isset(self::ELEMENTS[$element_type]) || !in_array($field_type, self::TYPES, true)) {
            return json_encode(['status' => 'failed', 'msg' => 'Choose one of the listed entities and field types.']);
        }
        if ($field_type === 'select' && $options === '') {
            return json_encode(['status' => 'failed', 'msg' => 'A choice field needs its choices, separated by commas.']);
        }
        if (mb_strlen($code) > 100) {
            return json_encode(['status' => 'failed', 'msg' => 'The field code can be at most 100 characters.']);
        }
        if (mb_strlen($field_label) > 200) {
            return json_encode(['status' => 'failed', 'msg' => 'The field label can be at most 200 characters.']);
        }
        if (mb_strlen($options) > 2000) {
            return json_encode(['status' => 'failed', 'msg' => 'The choices can be at most 2000 characters in all.']);
        }
        $elem = $this->conn->real_escape_string($element_type);
        $f_code = $this->conn->real_escape_string($code);
        $dup = $this->conn->query("SELECT id FROM `custom_extrafields` WHERE tenant_id = '{$tenant_id}' AND element_type = '{$elem}' AND field_code = '{$f_code}' LIMIT 1");
        if ($dup && $dup->num_rows > 0) {
            return json_encode(['status' => 'failed', 'msg' => "There is already a field with the code \"{$code}\" on " . self::ELEMENTS[$element_type] . 's. Use another code.']);
        }
        $f_label = $this->conn->real_escape_string($field_label);
        $f_type = $this->conn->real_escape_string($field_type);
        $f_opts = $this->conn->real_escape_string($field_type === 'select' ? $options : '');

        $save = $this->conn->query("
            INSERT INTO `custom_extrafields`
            (`tenant_id`, `element_type`, `field_code`, `field_label`, `field_type`, `field_options`, `is_required`, `status`)
            VALUES ('{$tenant_id}', '{$elem}', '{$f_code}', '{$f_label}', '{$f_type}', '{$f_opts}', '{$req}', 1)
        ");

        if ($save) {
            $this->settings->log_audit("Added Custom Extrafield", "Custom Fields", "Target: {$element_type}, Code: {$code}");
            return json_encode(['status' => 'success', 'id' => $this->conn->insert_id, 'msg' => 'Custom extrafield created successfully.']);
        }
        return \App\Support\Db::fail($this->conn, 'Failed to save custom extrafield.');
    }

    /** Active fields for one entity, oldest first. @return array<int,array<string,mixed>> */
    public function fieldsFor(string $type): array
    {
        $tenant_id = (int)$this->settings->active_tenant_id();
        $t = $this->conn->real_escape_string($type);
        $q = $this->conn->query("SELECT * FROM `custom_extrafields` WHERE tenant_id = '{$tenant_id}' AND element_type = '{$t}' AND status = 1 ORDER BY id ASC");
        return $q ? $q->fetch_all(MYSQLI_ASSOC) : [];
    }

    /** @return string[] */
    private function choices(array $f): array
    {
        return array_values(array_filter(array_map('trim', explode(',', (string)($f['field_options'] ?? ''))), fn ($o) => $o !== ''));
    }

    /** What is wrong with the extra fields in a submitted form, or null. @param array<string,mixed> $post */
    public function validate(string $type, array $post): ?string
    {
        $sent = is_array($post['extra'] ?? null) ? $post['extra'] : [];
        foreach ($this->fieldsFor($type) as $f) {
            $label = (string)$f['field_label'];
            if (is_array($sent[$f['field_code']] ?? '')) {
                return "{$label} must be a single value.";
            }
            $v = trim((string)($sent[$f['field_code']] ?? ''));
            if (mb_strlen($v) > 2000) {
                return "{$label} can be at most 2000 characters.";
            }
            if ($v === '') {
                if ((int)$f['is_required'] === 1) {
                    return "{$label} is required.";
                }
                continue;
            }
            if ($f['field_type'] === 'number' && !preg_match('/^-?(\d+\.?\d*|\.\d+)$/', $v)) {
                return "{$label} must be a number.";
            }
            if ($f['field_type'] === 'date') {
                $d = \DateTime::createFromFormat('Y-m-d', $v);
                if (!$d || $d->format('Y-m-d') !== $v) {
                    return "{$label} must be a date.";
                }
            }
            if ($f['field_type'] === 'select' && !in_array($v, $this->choices($f), true)) {
                return "{$label} must be one of the listed choices.";
            }
        }
        return null;
    }

    /** Store the submitted values for a record. Only defined fields that were sent are touched. @param array<string,mixed> $post */
    public function saveValues(string $type, int $id, array $post): void
    {
        if (!is_array($post['extra'] ?? null) || $id <= 0) {
            return;
        }
        $tenant_id = (int)$this->settings->active_tenant_id();
        $t = $this->conn->real_escape_string($type);
        foreach ($this->fieldsFor($type) as $f) {
            if (!array_key_exists($f['field_code'], $post['extra'])) {
                continue;
            }
            $code = $this->conn->real_escape_string((string)$f['field_code']);
            if (!is_scalar($post['extra'][$f['field_code']] ?? '')) {
                continue;
            }
            $v = trim((string)$post['extra'][$f['field_code']]);
            $this->conn->query("DELETE FROM `custom_extrafield_values` WHERE tenant_id = '{$tenant_id}' AND element_type = '{$t}' AND element_id = '{$id}' AND field_code = '{$code}'");
            if ($v !== '') {
                $ve = $this->conn->real_escape_string($v);
                $this->conn->query("INSERT INTO `custom_extrafield_values` (`tenant_id`, `element_type`, `element_id`, `field_code`, `field_value`) VALUES ('{$tenant_id}', '{$t}', '{$id}', '{$code}', '{$ve}')");
            }
        }
    }

    /** @return array<string,string> field_code => value */
    public function valuesFor(string $type, int $id): array
    {
        $tenant_id = (int)$this->settings->active_tenant_id();
        $t = $this->conn->real_escape_string($type);
        $out = [];
        $q = $this->conn->query("SELECT field_code, field_value FROM `custom_extrafield_values` WHERE tenant_id = '{$tenant_id}' AND element_type = '{$t}' AND element_id = '{$id}'");
        while ($q && ($r = $q->fetch_assoc())) {
            $out[(string)$r['field_code']] = (string)$r['field_value'];
        }
        return $out;
    }

    /** Label and value for each field that has a value, for read-only pages. @return array<int,array{label:string,value:string}> */
    public function displayRows(string $type, int $id): array
    {
        $vals = $this->valuesFor($type, $id);
        $rows = [];
        foreach ($this->fieldsFor($type) as $f) {
            $v = $vals[$f['field_code']] ?? '';
            if ($v !== '') {
                if ($f['field_type'] === 'date' && ($ts = strtotime($v)) !== false) {
                    $v = date('d M Y', $ts);   // shown like every other date; stored and edited as YYYY-MM-DD
                }
                $rows[] = ['label' => (string)$f['field_label'], 'value' => $v];
            }
        }
        return $rows;
    }

    /** Form inputs for an entity's fields, named extra[code]; '' when there are none. @param array<string,string> $values */
    public function inputsHtml(string $type, array $values = []): string
    {
        $h = static fn ($x) => htmlspecialchars((string)$x, ENT_QUOTES, 'UTF-8');
        $html = '';
        foreach ($this->fieldsFor($type) as $f) {
            $code = (string)$f['field_code'];
            $name = 'extra[' . $h($code) . ']';
            $val = (string)($values[$code] ?? '');
            $req = (int)$f['is_required'] === 1;
            $r = $req ? ' required' : '';
            if ($f['field_type'] === 'select') {
                $in = '<select name="' . $name . '" class="form-control"' . $r . '><option value="">—</option>';
                foreach ($this->choices($f) as $o) {
                    $in .= '<option value="' . $h($o) . '"' . ($o === $val ? ' selected' : '') . '>' . $h($o) . '</option>';
                }
                $in .= '</select>';
            } else {
                $t = $f['field_type'] === 'number' ? 'number" step="any' : ($f['field_type'] === 'date' ? 'date' : 'text');
                $in = '<input type="' . $t . '" name="' . $name . '" class="form-control" value="' . $h($val) . '"' . $r . '>';
            }
            $html .= '<div class="form-group nv-extrafield"><label class="control-label">' . $h($f['field_label']) . ($req ? ' <span class="text-danger">*</span>' : '') . '</label>' . $in . '</div>';
        }
        return $html;
    }

    /** Inputs block for a form (pages pass their own $conn and $_settings), or '' when the entity has no extra fields. */
    public static function formBlock(string $type, int $id, \mysqli $conn, \SystemSettings $settings): string
    {
        $svc = new self($conn, $settings);
        $html = $svc->inputsHtml($type, $id > 0 ? $svc->valuesFor($type, $id) : []);
        return $html === '' ? '' : '<div class="nv-extrafields border-top pt-3 mt-3"><h6 class="font-weight-bold text-muted mb-3">Additional details</h6>' . $html . '</div>';
    }

    /** Read-only block for a view page, or '' when nothing has been filled in. */
    public static function viewBlock(string $type, int $id, \mysqli $conn, \SystemSettings $settings): string
    {
        $rows = (new self($conn, $settings))->displayRows($type, $id);
        if (!$rows) {
            return '';
        }
        $h = static fn ($x) => htmlspecialchars((string)$x, ENT_QUOTES, 'UTF-8');
        $out = '<div class="nv-extrafields border p-3 rounded mb-3 bg-light"><h6 class="font-weight-bold mb-2">Additional details</h6><dl class="row mb-0 small">';
        foreach ($rows as $r) {
            $out .= '<dt class="col-sm-5 text-muted">' . $h($r['label']) . '</dt><dd class="col-sm-7 mb-1">' . $h($r['value']) . '</dd>';
        }
        return $out . '</dl></div>';
    }

    /**
     * Run a save with the extra fields around it: check them first, and store them once the save has worked.
     * Only a form that sent the extra fields is checked: pop-ups that cannot show them (quick add) are never blocked by them.
     * @param array<string,mixed> $post @param callable():string $save
     */
    public function around(string $type, array $post, callable $save): string
    {
        $formShowedFields = is_array($post['extra'] ?? null);
        if ($formShowedFields && ($problem = $this->validate($type, $post)) !== null) {
            return json_encode(['status' => 'failed', 'msg' => $problem]);
        }
        $out = $save();
        $resp = json_decode($out, true);
        if (is_array($resp) && ($resp['status'] ?? '') === 'success' && !empty($resp['id'])) {
            $this->saveValues($type, (int)$resp['id'], $post);
        }
        return $out;
    }

    public function delete_extrafield()
    {
        $tenant_id = $this->settings->active_tenant_id();
        $id = \App\Support\Input::int($_POST['id'] ?? 0);

        $del = $id > 0 && $this->conn->query("DELETE FROM `custom_extrafields` WHERE id = '{$id}' AND tenant_id = '{$tenant_id}'");
        if ($del && $this->conn->affected_rows === 0) {
            return json_encode(['status' => 'failed', 'msg' => 'Custom field not found.']);
        }
        if ($del) {
            $this->settings->log_audit("Deleted Custom Extrafield", "Custom Fields", "ID #{$id}");
            return json_encode(['status' => 'success', 'msg' => 'Custom extrafield deleted.']);
        }
        return json_encode(['status' => 'failed', 'msg' => 'Failed to delete custom extrafield.']);
    }

}
