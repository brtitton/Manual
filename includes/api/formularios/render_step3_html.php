<?php
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../classes/AppSettings.php';

security_start_session();
security_require_login_json();

function rs3_table_exists(PDO $conn, $table)
{
    $stmt = $conn->prepare("SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t");
    $stmt->execute(array(':t' => $table));
    return ((int)$stmt->fetchColumn()) > 0;
}

function rs3_column_exists(PDO $conn, $table, $column)
{
    $stmt = $conn->prepare("SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND COLUMN_NAME = :c");
    $stmt->execute(array(':t' => $table, ':c' => $column));
    return ((int)$stmt->fetchColumn()) > 0;
}

function rs3_empty(PDO $conn)
{
    security_json(array('success' => true, 'enabled' => false, 'form' => null, 'fields' => array(), 'html' => ''));
}

function rs3_user_level(PDO $conn)
{
    $uid = (int)($_SESSION['user_id'] ?? 0);
    if ($uid <= 0) return '';
    $s = $conn->prepare("SELECT nivel FROM usuarios WHERE id = ? LIMIT 1");
    $s->execute(array($uid));
    return (string)$s->fetchColumn();
}

function rs3_user_group(PDO $conn)
{
    $uid = (int)($_SESSION['user_id'] ?? 0);
    if ($uid <= 0) return '';
    $s = $conn->prepare("SELECT grupo FROM usuarios WHERE id = ? LIMIT 1");
    $s->execute(array($uid));
    return (string)$s->fetchColumn();
}

function rs3_user_identifiers(PDO $conn)
{
    $uid = (int)($_SESSION['user_id'] ?? 0);
    if ($uid <= 0) return array();
    $s = $conn->prepare("SELECT id, usuario, email FROM usuarios WHERE id = ? LIMIT 1");
    $s->execute(array($uid));
    $row = $s->fetch(PDO::FETCH_ASSOC) ?: array();
    return array_filter(array_unique(array(
        strtolower(trim((string)($row['id'] ?? $uid))),
        strtolower(trim((string)($row['usuario'] ?? ''))),
        strtolower(trim((string)($row['email'] ?? ''))),
    )));
}

function rs3_ticket_type_allowed(PDO $conn, $ticketTypeId)
{
    if (!rs3_column_exists($conn, 'ticket_types', 'visibility_mode')
        || !rs3_column_exists($conn, 'ticket_types', 'visibility_groups')) {
        return true;
    }

    $hasUsers = rs3_column_exists($conn, 'ticket_types', 'visibility_users');
    $userSel  = $hasUsers ? ', visibility_users' : '';
    $stmt = $conn->prepare("SELECT visibility_mode, visibility_groups $userSel FROM ticket_types WHERE id = ? AND is_active = 1 LIMIT 1");
    $stmt->execute(array($ticketTypeId));
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) return false;

    $mode = (string)($row['visibility_mode'] ?? 'all');
    if ($mode === 'all' || $mode === '') return true;

    $level = Permissions::normalizeLevel(rs3_user_level($conn));
    if (Permissions::isDeveloperLevel($level)) return true;

    if ($mode === 'groups' || $mode === 'groups_users') {
        $ug = strtoupper(rs3_user_group($conn) . ' ' . $level);
        if (Permissions::isAdminLevel($level)) $ug .= ' ADMIN';
        if (Permissions::isDeveloperLevel($level)) $ug .= ' DEV DESENVOLVEDOR';
        $groups = preg_split('/[,\s;]+/', strtoupper((string)($row['visibility_groups'] ?? '')), -1, PREG_SPLIT_NO_EMPTY);
        foreach ($groups ?: array() as $g) {
            if ($g !== '' && strpos($ug, $g) !== false) return true;
        }
    }

    if ($hasUsers && ($mode === 'users' || $mode === 'groups_users')) {
        $allowed = preg_split('/[,\s;]+/', strtolower((string)($row['visibility_users'] ?? '')), -1, PREG_SPLIT_NO_EMPTY);
        foreach (rs3_user_identifiers($conn) as $id) {
            if (in_array(strtolower(trim($id)), $allowed, true)) return true;
        }
    }

    return false;
}

function rs3_render_field(array $field)
{
    $id          = (int)($field['id'] ?? 0);
    $fieldType   = (string)($field['field_type'] ?? 'text');
    $name        = "dynamic_field_{$id}";
    $label       = htmlspecialchars((string)($field['label'] ?? 'Campo'), ENT_QUOTES, 'UTF-8');
    $placeholder = htmlspecialchars((string)($field['placeholder'] ?? ''), ENT_QUOTES, 'UTF-8');
    $mask        = $fieldType === 'month_year' ? '' : htmlspecialchars((string)($field['input_mask'] ?? ''), ENT_QUOTES, 'UTF-8');
    $lw          = (string)($field['layout_width'] ?? 'half');
    $width       = in_array($lw, array('full','half','third'), true) ? $lw : 'half';
    $cls         = "dynamic-ticket-field dynamic-ticket-field-{$width}";
    $help        = !empty($field['help_text']) ? '<small>' . htmlspecialchars((string)$field['help_text'], ENT_QUOTES, 'UTF-8') . '</small>' : '';
    $req         = (int)($field['is_required'] ?? 0);
    $reqSpan     = $req ? '<span class="dynamic-required">*</span>' : '';
    $reqAttr     = $req ? ' data-required="1"' : '';
    $common      = 'name="' . $name . '" data-field-id="' . $id . '" data-mask="' . $mask . '"' . $reqAttr;

    switch ($fieldType) {

        case 'textarea':
            return '<label class="' . $cls . '" data-dynamic-field="' . $id . '"><span>' . $label . $reqSpan . '</span>'
                 . '<textarea ' . $common . ' placeholder="' . $placeholder . '" rows="3"></textarea>' . $help . '</label>';

        case 'select':
            $opts = '<option value="">Selecione</option>';
            foreach ($field['options'] as $opt) {
                $v = htmlspecialchars((string)($opt['option_value'] ?? ''), ENT_QUOTES, 'UTF-8');
                $l = htmlspecialchars((string)($opt['option_label'] ?? ''), ENT_QUOTES, 'UTF-8');
                $opts .= '<option value="' . $v . '">' . $l . '</option>';
            }
            return '<label class="' . $cls . '" data-dynamic-field="' . $id . '"><span>' . $label . $reqSpan . '</span>'
                 . '<select ' . $common . '>' . $opts . '</select>' . $help . '</label>';

        case 'multiaccess':
            $checks = '';
            foreach ($field['options'] as $opt) {
                $v = htmlspecialchars((string)($opt['option_value'] ?? ''), ENT_QUOTES, 'UTF-8');
                $l = htmlspecialchars((string)($opt['option_label'] ?? ''), ENT_QUOTES, 'UTF-8');
                $checks .= '<label class="dynamic-ticket-check"><input type="checkbox" ' . $common . ' value="' . $v . '"><span>' . $l . '</span></label>';
            }
            if (!$checks) $checks = '<em>Nenhuma opção cadastrada.</em>';
            return '<div class="' . $cls . '" data-dynamic-field="' . $id . '"><span>' . $label . $reqSpan . '</span>'
                 . '<div class="dynamic-ticket-checks">' . $checks . '</div>' . $help . '</div>';

        case 'boolean':
            return '<label class="' . $cls . ' dynamic-ticket-toggle" data-dynamic-field="' . $id . '"><span>' . $label . $reqSpan . '</span>'
                 . '<label class="dynamic-ticket-check"><input type="checkbox" ' . $common . ' value="Sim"><span>Sim</span></label>' . $help . '</label>';

        case 'file':
            return '<div class="' . $cls . ' is-disabled" data-dynamic-field="' . $id . '"><span>' . $label . $reqSpan . '</span>'
                 . '<p>Anexo em formulário dinâmico será tratado em uma próxima etapa. Use o anexo padrão do chamado.</p>' . $help . '</div>';

        case 'user_period_grid':
            $helpHtml = $help ?: '<small>Adicione usuários da tabela de usuários e informe o período para leitura posterior pelo n8n.</small>';
            return '<div class="dynamic-ticket-field dynamic-ticket-field-full dynamic-user-period-grid" data-dynamic-field="' . $id . '" data-grid-field-id="' . $id . '">'
                 . '<div class="dynamic-grid-head"><div><span>' . $label . $reqSpan . '</span>' . $helpHtml . '</div>'
                 . '<button type="button" class="dynamic-grid-add-row" data-grid-add="' . $id . '"><span class="material-symbols-outlined">add</span> Adicionar usuário</button></div>'
                 . '<div class="dynamic-grid-table" role="table" aria-label="' . $label . '">'
                 . '<div class="dynamic-grid-header" role="row"><span>Nome</span><span>Usuário de acesso</span><span>Início</span><span>Dias</span><span>Final</span><span></span></div>'
                 . '<div class="dynamic-grid-rows" data-grid-rows="' . $id . '"></div>'
                 . '</div></div>';

        case 'asset_network_grid':
            $helpHtml = $help ?: '<small>Adicione usuários, patrimônio do equipamento, origem, destino e telefone para leitura posterior pelo n8n.</small>';
            return '<div class="dynamic-ticket-field dynamic-ticket-field-full dynamic-asset-network-grid" data-dynamic-field="' . $id . '" data-asset-field-id="' . $id . '">'
                 . '<div class="dynamic-grid-head"><div><span>' . $label . $reqSpan . '</span>' . $helpHtml . '</div>'
                 . '<button type="button" class="dynamic-grid-add-row" data-asset-grid-add="' . $id . '"><span class="material-symbols-outlined">add</span> Adicionar linha</button></div>'
                 . '<div class="dynamic-grid-table dynamic-asset-grid-table" role="table" aria-label="' . $label . '">'
                 . '<div class="dynamic-grid-header dynamic-asset-grid-header" role="row">'
                 . '<span>Nome</span><span>Acesso</span><span>Patrimônio</span><span>MAC</span>'
                 . '<span>Origem</span><span>Ponto origem</span><span>Destino</span><span>Ponto destino</span><span>Telefone</span><span></span>'
                 . '</div>'
                 . '<div class="dynamic-grid-rows" data-asset-grid-rows="' . $id . '"></div>'
                 . '</div></div>';

        case 'month_year':
            $curYear = (int)date('Y');
            $months  = array('01'=>'Janeiro','02'=>'Fevereiro','03'=>'Março','04'=>'Abril','05'=>'Maio','06'=>'Junho',
                             '07'=>'Julho','08'=>'Agosto','09'=>'Setembro','10'=>'Outubro','11'=>'Novembro','12'=>'Dezembro');
            $mOpts = '';
            foreach ($months as $v => $l) $mOpts .= '<option value="' . $v . '">' . $l . '</option>';
            $yOpts = '';
            for ($y = $curYear - 1; $y <= $curYear + 3; $y++) $yOpts .= '<option value="' . $y . '">' . $y . '</option>';
            return '<div class="' . $cls . ' dynamic-ticket-field-month-year" data-dynamic-field="' . $id . '">'
                 . '<span>' . $label . $reqSpan . '</span>'
                 . '<div class="dynamic-my-wrap">'
                 . '<select class="dynamic-my-month" data-my-field="' . $id . '"><option value="">Mês</option>' . $mOpts . '</select>'
                 . '<select class="dynamic-my-year" data-my-field="' . $id . '"><option value="">Ano</option>' . $yOpts . '</select>'
                 . '</div>'
                 . '<input type="hidden" name="' . $name . '" data-field-id="' . $id . '"' . $reqAttr . '>'
                 . $help . '</div>';

        case 'emails_cc':
            $ccLabel = $label ?: 'E-mails extras para receber cópia (opcional):';
            return '<div class="dynamic-ticket-field dynamic-ticket-field-full dynamic-emails-cc-field" data-dynamic-field="' . $id . '">'
                 . '<span>' . $ccLabel . '</span>'
                 . '<div class="emails-cc-container">'
                 . '<button type="button" class="emails-cc-add-btn" id="emails-cc-add-btn">'
                 . '<span class="material-symbols-outlined">add</span> Adicionar e-mail para cópia</button>'
                 . '<div class="emails-cc-input-box" id="emails-cc-input-box" style="display:none;">'
                 . '<input type="email" id="emails-cc-input" placeholder="Digite o e-mail e pressione Enter">'
                 . '<button type="button" id="emails-cc-cancel" class="emails-cc-cancel"><span class="material-symbols-outlined">close</span></button>'
                 . '</div>'
                 . '<div class="emails-cc-list" id="emails-cc-list"></div>'
                 . '<small class="emails-cc-help">Esses endereços receberão uma cópia do e-mail de confirmação quando o chamado for criado.</small>'
                 . '</div></div>';

        default:
            $inputType = $fieldType === 'email' ? 'email' : ($fieldType === 'phone' ? 'tel' : ($fieldType === 'number' ? 'number' : ($fieldType === 'date' ? 'date' : 'text')));
            return '<label class="' . $cls . '" data-dynamic-field="' . $id . '"><span>' . $label . $reqSpan . '</span>'
                 . '<input type="' . $inputType . '" ' . $common . ' placeholder="' . $placeholder . '">' . $help . '</label>';
    }
}

/* ============ main ============ */

$ticketTypeId  = filter_input(INPUT_GET, 'ticket_type_id',  FILTER_VALIDATE_INT);
$ticketMotiveId = filter_input(INPUT_GET, 'ticket_motive_id', FILTER_VALIDATE_INT);

if (!$ticketTypeId || $ticketTypeId <= 0) {
    rs3_empty(null);
}

try {
    $db   = new Database();
    $conn = $db->getConnection();

    if (!$conn instanceof PDO) {
        security_json(array('success' => false, 'message' => 'Erro de conexão.'), 500);
    }

    $enabled = AppSettings::getBool($conn, 'dynamic_forms_open_ticket_enabled', false);
    if (!$enabled) {
        rs3_empty($conn);
    }

    foreach (array('dynamic_forms', 'dynamic_form_fields', 'dynamic_form_field_options') as $tbl) {
        if (!rs3_table_exists($conn, $tbl)) {
            rs3_empty($conn);
        }
    }

    if (!rs3_ticket_type_allowed($conn, (int)$ticketTypeId)) {
        rs3_empty($conn);
    }

    $hasMultiMotive = rs3_table_exists($conn, 'dynamic_form_motives');

    if ($ticketMotiveId && $ticketMotiveId > 0) {
        if ($hasMultiMotive) {
            $stmt = $conn->prepare("
                SELECT f.* FROM dynamic_forms f
                WHERE f.is_active = 1 AND f.ticket_type_id = :tid
                  AND (
                    EXISTS (SELECT 1 FROM dynamic_form_motives dfm WHERE dfm.form_id = f.id AND dfm.ticket_motive_id = :mid)
                    OR f.ticket_motive_id = :mid2
                    OR (f.ticket_motive_id IS NULL AND NOT EXISTS (SELECT 1 FROM dynamic_form_motives dfm2 WHERE dfm2.form_id = f.id))
                  )
                ORDER BY CASE
                    WHEN EXISTS (SELECT 1 FROM dynamic_form_motives d3 WHERE d3.form_id = f.id AND d3.ticket_motive_id = :mid3) THEN 0
                    WHEN f.ticket_motive_id = :mid4 THEN 1 ELSE 2 END, f.id DESC
                LIMIT 1
            ");
            $stmt->execute(array(':tid'=>$ticketTypeId,':mid'=>$ticketMotiveId,':mid2'=>$ticketMotiveId,':mid3'=>$ticketMotiveId,':mid4'=>$ticketMotiveId));
        } else {
            $stmt = $conn->prepare("
                SELECT * FROM dynamic_forms
                WHERE is_active = 1 AND ticket_type_id = :tid
                  AND (ticket_motive_id = :mid OR ticket_motive_id IS NULL)
                ORDER BY CASE WHEN ticket_motive_id = :mid2 THEN 0 ELSE 1 END, id DESC
                LIMIT 1
            ");
            $stmt->execute(array(':tid'=>$ticketTypeId,':mid'=>$ticketMotiveId,':mid2'=>$ticketMotiveId));
        }
    } else {
        if ($hasMultiMotive) {
            $stmt = $conn->prepare("
                SELECT f.* FROM dynamic_forms f
                WHERE f.is_active = 1 AND f.ticket_type_id = :tid AND f.ticket_motive_id IS NULL
                  AND NOT EXISTS (SELECT 1 FROM dynamic_form_motives dfm WHERE dfm.form_id = f.id)
                ORDER BY f.id DESC LIMIT 1
            ");
            $stmt->execute(array(':tid'=>$ticketTypeId));
        } else {
            $stmt = $conn->prepare("
                SELECT * FROM dynamic_forms
                WHERE is_active = 1 AND ticket_type_id = :tid AND ticket_motive_id IS NULL
                ORDER BY id DESC LIMIT 1
            ");
            $stmt->execute(array(':tid'=>$ticketTypeId));
        }
    }

    $form = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$form) {
        rs3_empty($conn);
    }

    $stmt = $conn->prepare("SELECT * FROM dynamic_form_fields WHERE form_id = :fid AND is_active = 1 ORDER BY sort_order ASC, id ASC");
    $stmt->execute(array(':fid' => (int)$form['id']));
    $fields = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $fieldIds = array_map(function($f) { return (int)$f['id']; }, $fields);
    $optionsByField = array();
    if ($fieldIds) {
        $ph = implode(',', array_fill(0, count($fieldIds), '?'));
        $s2 = $conn->prepare("SELECT id, field_id, option_label, option_value, sort_order FROM dynamic_form_field_options WHERE field_id IN ($ph) AND is_active = 1 ORDER BY field_id ASC, sort_order ASC, id ASC");
        $s2->execute($fieldIds);
        while ($row = $s2->fetch(PDO::FETCH_ASSOC)) {
            $fid = (int)$row['field_id'];
            if (!isset($optionsByField[$fid])) $optionsByField[$fid] = array();
            $optionsByField[$fid][] = $row;
        }
    }

    foreach ($fields as &$field) {
        $fid = (int)$field['id'];
        $field['options'] = isset($optionsByField[$fid]) ? $optionsByField[$fid] : array();
    }
    unset($field);

    /* render HTML */
    $hasGrid = false;
    $hasAsset = false;
    foreach ($fields as $f) {
        if ($f['field_type'] === 'user_period_grid')    $hasGrid  = true;
        if ($f['field_type'] === 'asset_network_grid')  $hasAsset = true;
    }
    $containerCls = 'dynamic-ticket-fields';
    if ($hasGrid)  $containerCls .= ' has-dynamic-grid';
    if ($hasAsset) $containerCls .= ' has-asset-network-grid';

    $formName  = htmlspecialchars((string)($form['name'] ?? 'Formulário dinâmico'), ENT_QUOTES, 'UTF-8');
    $fieldsHtml = '';
    foreach ($fields as $f) {
        $fieldsHtml .= rs3_render_field($f);
    }
    if (!$fieldsHtml) $fieldsHtml = '<p class="dynamic-ticket-empty">Este formulário ainda não possui campos ativos.</p>';

    $html = '<div class="dynamic-form-integration-card">'
          . '<span class="material-symbols-outlined">dynamic_form</span>'
          . '<div><strong>' . $formName . '</strong><p>Preencha os campos específicos desta solicitação.</p></div>'
          . '</div>'
          . '<div class="' . $containerCls . '">' . $fieldsHtml . '</div>';

    security_json(array(
        'success' => true,
        'enabled' => true,
        'html'    => $html,
        'form'    => $form,
        'fields'  => $fields,
    ));

} catch (Throwable $e) {
    error_log('render_step3_html: ' . $e->getMessage());
    security_json(array('success' => false, 'message' => 'Erro ao renderizar formulário.'), 500);
}
