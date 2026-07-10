<?php
require_once __DIR__ . '/../includes/security.php';
security_require_login_redirect('../Index.php');
header('Content-Type: text/html; charset=UTF-8');

require_once __DIR__ . '/../includes/config/database.php';
require_once __DIR__ . '/../includes/environment.php';
require_once __DIR__ . '/../includes/config/chamados_v2_config.php';
require_once __DIR__ . '/../includes/classes/Permissions.php';
require_once __DIR__ . '/../includes/classes/ConfidentialTickets.php';
require_once __DIR__ . '/../includes/classes/AppSettings.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['csrf_token'];

$db   = new Database();
$conn = $db->getConnection();

$userId  = (int)($_SESSION['user_id'] ?? 0);
$userNome  = 'Usuário';
$userEmail = '';
$userCargo = '';
$userNivel = 'usuario';
$userFoto  = '../includes/logos/profile-img.png';
$userLogin = '-';
$userGrupo = '';

if ($conn && $userId > 0) {
    try {
        $stU = $conn->prepare("SELECT nome, email, usuario, nivel, cargo, foto, grupo FROM usuarios WHERE id = :id LIMIT 1");
        $stU->bindValue(':id', $userId, PDO::PARAM_INT);
        $stU->execute();
        $ud = $stU->fetch(PDO::FETCH_ASSOC);
        if ($ud) {
            $userNome  = $ud['nome']    ?? $userNome;
            $userEmail = $ud['email']   ?? $userEmail;
            $userCargo = $ud['cargo']   ?? $userCargo;
            $userNivel = $ud['nivel']   ?? $userNivel;
            $userFoto  = !empty($ud['foto']) ? '../' . $ud['foto'] : $userFoto;
            $userLogin = $ud['usuario'] ?? $userLogin;
            $userGrupo = $ud['grupo']   ?? $userGrupo;
        }
    } catch (Throwable $e) {}
}

$isAdmin         = Permissions::isAdminLevel($userNivel);
$isDeveloper     = Permissions::isDeveloperLevel($userNivel);
$canConfidential = ConfidentialTickets::groupAllowsAccess($userGrupo);

// Tipos visíveis para o usuário
$tipos = [];
try {
    $cols = $conn->query("SHOW COLUMNS FROM ticket_types")->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('visibility_mode', $cols, true)) {
        $conn->exec("ALTER TABLE ticket_types ADD COLUMN visibility_mode VARCHAR(20) NOT NULL DEFAULT 'all'");
    }
    $stT = $conn->query("
        SELECT tt.id, tt.name, tt.icon, tt.color, tt.form_type,
               tt.visibility_mode, tt.visibility_groups, tt.allow_confidential,
               tm.id AS motive_id, tm.name AS motive_name
        FROM ticket_types tt
        LEFT JOIN ticket_motives tm ON tm.ticket_type_id = tt.id AND tm.is_active = 1
        WHERE tt.is_active = 1
        ORDER BY tt.sort_order ASC, tt.name ASC, tm.sort_order ASC, tm.name ASC
    ");
    foreach ($stT->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $mode = strtolower(trim($row['visibility_mode'] ?? 'all'));
        if ($mode !== 'all' && $mode !== '' && !$isAdmin && !$isDeveloper) {
            if ($mode === 'groups' || $mode === 'groups_users') {
                $allowed = strtoupper($row['visibility_groups'] ?? '');
                $ug = strtoupper($userGrupo . ' ' . $userNivel);
                $match = false;
                foreach (preg_split('/[,;\s]+/', $allowed) as $g) {
                    if ($g !== '' && strpos($ug, $g) !== false) { $match = true; break; }
                }
                if (!$match) continue;
            }
        }
        $tid = (int)$row['id'];
        if (!isset($tipos[$tid])) {
            $tipos[$tid] = [
                'id'                => $tid,
                'name'              => $row['name'],
                'icon'              => $row['icon'] ?: 'help',
                'color'             => $row['color'] ?: '#6c757d',
                'form_type'         => $row['form_type'] ?: 'standard',
                'allow_confidential'=> (int)($row['allow_confidential'] ?? 1),
                'motivos'           => [],
            ];
        }
        if (!empty($row['motive_name'])) {
            $tipos[$tid]['motivos'][] = ['id' => (int)$row['motive_id'], 'name' => $row['motive_name']];
        }
    }
    $tipos = array_values($tipos);
} catch (Throwable $e) { $tipos = []; }

// Usuários para autocomplete
$usuariosAC = [];
try {
    $stAC = $conn->query("SELECT id, nome, email, usuario, foto FROM usuarios WHERE ativo = 1 ORDER BY nome ASC LIMIT 500");
    $usuariosAC = $stAC->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}

// Acessos para fluxo Usuário Novo
$acessosNovo = [];
try {
    $stAcessos = $conn->query("SELECT id, nome, exige_perfil FROM novo_usuario_acessos WHERE ativo = 1 ORDER BY ordem ASC, id ASC");
    $acessosNovo = $stAcessos->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}
?>
<!DOCTYPE html>
<html lang="pt-BR" <?= app_user_theme_html_attrs() ?>>
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Abrir Chamado — GLPI</title>

    <link rel="stylesheet" href="../includes/css/fonts-local.css">
    <link rel="stylesheet" href="../includes/css/material-icons-local.css">
    <link rel="stylesheet" href="../<?= css_min('includes/css/app.css') ?>">
    <link rel="stylesheet" href="includes/css/theme-dark.css" media="print" onload="this.media='all'" />
    <link rel="stylesheet" href="../includes/css/custom-colors.css?v=<?= ver('includes/css/custom-colors.css') ?>">
    <style>
    /* Override: reduz padding do main nesta página para maximizar espaço do formulário */
    main { padding: 12px 8px !important; }
    </style>

    <style>
    /* ── Campos dinâmicos ── */
    .dyn-section { margin: 18px 0 0; }
    .dyn-section-title {
        font-size: 12px; font-weight: 700; color: #94a3b8;
        text-transform: uppercase; letter-spacing: .5px;
        margin-bottom: 10px; padding-bottom: 6px;
        border-bottom: 1.5px solid #f1f5f9;
    }
    .dyn-field-wrap { margin-bottom: 14px; }
    .dyn-label {
        display: block; font-size: 13px; font-weight: 600;
        color: #374151; margin-bottom: 5px;
    }
    .dyn-label .req { color: #ef4444; }
    .dyn-help { font-size: 11px; color: #94a3b8; margin-top: 3px; }
    .dyn-input {
        width: 100%; padding: 9px 13px;
        border: 1.5px solid #e2e8f0; border-radius: 9px;
        font-size: 13px; outline: none; background: #f8fafc; color: #1e293b;
        font-family: 'Poppins',sans-serif; transition: border-color .2s;
    }
    .dyn-input:focus { border-color: var(--custom-primary,#2f86d3); background: #fff; }
    .dyn-checks { display: flex; flex-wrap: wrap; gap: 8px; }
    .dyn-check-label {
        display: inline-flex; align-items: center; gap: 6px;
        font-size: 13px; cursor: pointer; padding: 6px 10px;
        border: 1.5px solid #e2e8f0; border-radius: 8px; background: #fff;
        transition: border-color .15s;
    }
    .dyn-check-label:has(input:checked) { border-color: var(--custom-primary,#2f86d3); background: rgba(47,134,211,.05); }
    .dyn-my-row { display: flex; gap: 8px; }
    .dyn-my-row select { flex: 1; }

    /* ── Grids dinâmicos ── */
    .dyn-grid-wrap { border: 1.5px solid #e2e8f0; border-radius: 10px; overflow: hidden; }
    .dyn-grid-head {
        display: flex; align-items: center; justify-content: space-between;
        padding: 10px 14px; background: #f8fafc; border-bottom: 1.5px solid #e2e8f0;
    }
    .dyn-grid-title { font-size: 13px; font-weight: 600; color: #374151; }
    .dyn-grid-add {
        padding: 5px 12px; border: none; border-radius: 7px;
        background: var(--custom-gradient,linear-gradient(135deg,#2f86d3,#1e5a8c)) !important;
        color: #fff !important; font-size: 12px; font-weight: 600;
        cursor: pointer; font-family: 'Poppins',sans-serif;
    }
    .dyn-grid-table { overflow-x: auto; }
    .dyn-grid-header {
        display: flex; gap: 4px; padding: 6px 8px; background: #f1f5f9;
        font-size: 11px; font-weight: 700; color: #64748b; text-transform: uppercase;
    }
    .dyn-grid-row {
        display: flex; gap: 4px; padding: 6px 8px;
        border-top: 1px solid #f1f5f9; align-items: center;
    }
    .dyn-grid-row:hover { background: #fafafa; }
    .dyn-grid-cell { flex: 1; min-width: 90px; }
    .dyn-grid-cell-sm { flex: 0 0 70px; }
    .dyn-grid-cell-xs { flex: 0 0 32px; }
    .dyn-grid-input {
        width: 100%; padding: 5px 7px; border: 1.5px solid #e2e8f0; border-radius: 6px;
        font-size: 12px; background: #fff; font-family: 'Poppins',sans-serif;
    }
    .dyn-grid-input:focus { border-color: var(--custom-primary,#2f86d3); outline: none; }
    .dyn-grid-input[readonly] { background: #f8fafc; color: #64748b; }
    .dyn-grid-del {
        width: 26px; height: 26px; border: none; background: #fee2e2;
        color: #dc2626; border-radius: 6px; cursor: pointer; font-size: 14px;
        display: flex; align-items: center; justify-content: center;
    }
    .dyn-grid-empty { padding: 16px; text-align: center; font-size: 12px; color: #94a3b8; }
    .dyn-ac-list {
        position: absolute; top: calc(100% + 2px); left: 0; right: 0; z-index: 200;
        background: #fff; border: 1.5px solid #e2e8f0; border-radius: 8px;
        box-shadow: 0 6px 20px rgba(0,0,0,.1); max-height: 160px; overflow-y: auto;
    }
    .dyn-ac-item { padding: 7px 10px; font-size: 12px; cursor: pointer; }
    .dyn-ac-item:hover { background: #f1f5f9; }

    /* ── Fluxo Usuário Novo ── */
    .nu-section { display: none; }
    .nu-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 0 20px; }
    .nu-full { grid-column: 1/-1; }
    .nu-acessos { margin-top: 16px; }
    .nu-acesso-item {
        display: flex; flex-direction: column; gap: 6px;
        padding: 10px 12px; border: 1.5px solid #e2e8f0; border-radius: 9px;
        margin-bottom: 8px; background: #fff;
    }
    .nu-acesso-header { display: flex; align-items: center; gap: 8px; }
    .nu-acesso-header label { font-size: 13px; font-weight: 500; color: #374151; cursor: pointer; }
    .nu-acesso-perfil { display: none; margin-top: 6px; }
    .nu-acesso-perfil label { font-size: 12px; color: #64748b; margin-bottom: 4px; display: block; }
    .nu-termo {
        display: flex; align-items: flex-start; gap: 10px;
        padding: 12px 14px; background: #fef9c3; border: 1.5px solid #fde68a; border-radius: 9px;
        margin-top: 14px;
    }
    .nu-termo input { width: 16px; height: 16px; margin-top: 2px; accent-color: #d97706; flex-shrink: 0; cursor: pointer; }
    .nu-termo label { font-size: 13px; font-weight: 600; color: #92400e; cursor: pointer; }

    /* ── KB Sugestões ── */
    #kbSugPanel {
        display: none; margin-top: 10px; padding: 12px 14px;
        background: var(--custom-primary-soft,#eff6ff); border: 1.5px solid var(--custom-primary-border,#bfdbfe); border-radius: 10px;
    }

    /* ── Dark mode ── */
    [data-theme="dark"] .dyn-input,
    [data-theme="dark"] .dyn-grid-input { background: #0f172a; color: #e2e8f0; border-color: #334155; }
    [data-theme="dark"] .dyn-check-label,
    [data-theme="dark"] .nu-acesso-item { background: #0f172a; border-color: #334155; }
    [data-theme="dark"] .dyn-grid-head { background: #0f172a; border-color: #334155; }
    </style>

    <script>
        window.CSRF_TOKEN = <?= json_encode($csrfToken) ?>;
        window.OTV2 = {
            userId:          <?= $userId ?>,
            userNome:        <?= json_encode($userNome,   JSON_UNESCAPED_UNICODE) ?>,
            userEmail:       <?= json_encode($userEmail,  JSON_UNESCAPED_UNICODE) ?>,
            tipos:           <?= json_encode($tipos,      JSON_UNESCAPED_UNICODE) ?>,
            usuarios:        <?= json_encode($usuariosAC, JSON_UNESCAPED_UNICODE) ?>,
            acessosNovo:     <?= json_encode($acessosNovo,JSON_UNESCAPED_UNICODE) ?>,
            canConfidential: <?= $canConfidential ? 'true' : 'false' ?>,
            apiDynForm:      '../includes/api/formularios/dynamic_form_public.php',
            apiDynUsers:     '../includes/api/formularios/dynamic_form_users.php',
            apiDynAsset:     '../includes/api/formularios/dynamic_form_asset_grid_lookup.php',
            apiKB:           '../includes/api/kb/buscar_artigos.php',
        };
        (function(){
            var t='light'; try{t=localStorage.getItem('glpi-theme')||'light';}catch(e){}
            document.documentElement.setAttribute('data-theme',t);
        })();
    </script>
<script src="../includes/js/sidebar.js" defer></script>
</head>
<body class="<?= htmlspecialchars(function_exists('app_environment_body_class')?app_environment_body_class():'',ENT_QUOTES,'UTF-8') ?>">

<?php $basePath = '../'; require_once '../includes/components/sidebar.php'; ?>

<main>
    <div class="page-header">
        <div class="page-header-content">
            <span class="material-symbols-outlined" style="font-size:22px;">add_circle</span>
            <div><h1>Abrir Chamado</h1><p>Preencha as informações para registrar sua solicitação</p></div>
        </div>
        <div class="page-header-actions">
            <a href="index.php" class="btn-header"><span class="material-symbols-outlined">arrow_back</span>Voltar</a>
        </div>
    </div>

    <div class="content-area" style="padding:16px 12px;">
    <div class="open-form-card">

    <form id="openForm" method="POST" action="../openticket.php" enctype="multipart/form-data" novalidate>
        <!-- Campos ocultos -->
        <input type="hidden" name="csrf_token"       value="<?= htmlspecialchars($csrfToken,ENT_QUOTES,'UTF-8') ?>">
        <input type="hidden" name="redirect_after"   value="v2">
        <input type="hidden" name="status"           value="ABERTO">
        <input type="hidden" name="flow_type"        id="hidFlowType" value="normal">
        <input type="hidden" name="tipo_solicitacao" id="hidTipo">
        <input type="hidden" name="ticket_type_id"   id="hidTipoId">
        <input type="hidden" name="motivo"           id="hidMotivo">
        <input type="hidden" name="ticket_motive_id" id="hidMotiveId">
        <input type="hidden" name="urgencia"         id="hidUrgencia">
        <input type="hidden" name="is_confidential"  id="hidConfidencial" value="0">
        <input type="hidden" name="solicitante"      value="<?= htmlspecialchars($userNome,ENT_QUOTES,'UTF-8') ?>">
        <input type="hidden" name="dynamic_form_id"      id="hidDynFormId" value="0">
        <input type="hidden" name="dynamic_form_answers" id="hidDynAnswers" value="[]">

        <!-- ══ TIPO DE SOLICITAÇÃO (largura total) ══ -->
        <div class="form-section-title">Tipo de solicitação <span class="req">*</span></div>
        <div class="tipo-grid-inline" id="tipoGrid"></div>

        <!-- ══ LAYOUT 2 COLUNAS ══ -->
        <div class="form-two-col" style="margin-top:24px;">

            <!-- ── COLUNA ESQUERDA ── -->
            <div id="colEsquerda">

                <!-- Motivo -->
                <div class="fg" id="motivoWrap" style="display:none;">
                    <label for="selectMotivo">Motivo <span class="req">*</span></label>
                    <select id="selectMotivo" class="fc"
                        onchange="otv2SelectMotivo(this.value,this.options[this.selectedIndex].text,this.options[this.selectedIndex].dataset.id)">
                        <option value="">— Selecione o motivo —</option>
                    </select>
                </div>

                <!-- Campos dinâmicos (injetados pelo JS) -->
                <div id="dynSlot"></div>

                <!-- Urgência (standard + novo_usuario usam) -->
                <div id="urgWrap">
                    <div class="form-section-title" style="margin-top:20px;">Urgência <span class="req">*</span></div>
                    <div class="urgencia-row">
                        <div class="urg-opt baixa" onclick="otv2SelUrg('baixa',this)">
                            <span class="urg-emoji">🟢</span>
                            <div class="urg-title">Baixa</div>
                            <div class="urg-desc">Sem impacto imediato.</div>
                        </div>
                        <div class="urg-opt media" onclick="otv2SelUrg('media',this)">
                            <span class="urg-emoji">🟡</span>
                            <div class="urg-title">Média</div>
                            <div class="urg-desc">Dificulta, há alternativa.</div>
                        </div>
                        <div class="urg-opt alta" onclick="otv2SelUrg('alta',this)">
                            <span class="urg-emoji">🔴</span>
                            <div class="urg-title">Alta</div>
                            <div class="urg-desc">Impede as atividades.</div>
                        </div>
                    </div>
                </div>

                <!-- Anexo -->
                <div class="form-section-title" style="margin-top:20px;" data-section="anexo">Anexo <span style="color:#94a3b8;font-weight:400;font-size:12px;">(opcional)</span></div>
                <div class="upload-zone" id="uploadZone"
                    onclick="document.getElementById('fileInput').click()"
                    ondragover="event.preventDefault();this.classList.add('drag')"
                    ondragleave="this.classList.remove('drag')"
                    ondrop="otv2Drop(event)">
                    <svg style="width:30px;height:30px;color:#94a3b8" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12"/></svg>
                    <p>Clique ou arraste aqui</p>
                    <p style="font-size:11px;color:#94a3b8;">PDF, JPG, PNG, BMP, WEBP — máx. 10 MB</p>
                </div>
                <div class="upload-preview" id="uploadPreview" style="display:none;">
                    <svg style="width:18px;height:18px;color:#22c55e;flex-shrink:0" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/></svg>
                    <span class="fname" id="uploadFileName"></span>
                    <button type="button" onclick="otv2RemoveFile()" style="border:none;background:none;cursor:pointer;color:#94a3b8;font-size:18px;padding:0;">&times;</button>
                </div>
                <input type="file" id="fileInput" name="anexo" accept=".jpg,.jpeg,.png,.bmp,.webp,.pdf" style="display:none;" onchange="otv2SetFile(this)">

                <?php if ($canConfidential): ?>
                <div class="conf-wrap" id="confWrap" style="margin-top:14px;">
                    <input type="checkbox" id="chkConf" onchange="document.getElementById('hidConfidencial').value=this.checked?'1':'0'">
                    <div>
                        <label for="chkConf">🔒 Chamado confidencial</label>
                        <small>Apenas usuários do grupo CS poderão visualizar</small>
                    </div>
                </div>
                <?php endif; ?>

                <!-- ── Fluxo Usuário Novo (formulário especial) ── -->
                <div class="nu-section" id="nuSection">
                    <div class="form-section-title" style="margin-top:20px;">Dados do novo usuário</div>
                    <div class="nu-grid">
                        <div class="fg">
                            <label class="dyn-label">Nome completo <span class="req">*</span></label>
                            <input type="text" name="nu_nome" id="nuNome" class="fc" placeholder="Nome completo">
                        </div>
                        <div class="fg">
                            <label class="dyn-label">Cargo <span class="req">*</span></label>
                            <input type="text" name="nu_cargo" id="nuCargo" class="fc" placeholder="Cargo">
                        </div>
                        <div class="fg">
                            <label class="dyn-label">CPF <span class="req">*</span></label>
                            <input type="text" name="nu_cpf" id="nuCpf" class="fc" placeholder="000.000.000-00" maxlength="14" oninput="otv2MaskCpf(this)">
                        </div>
                        <div class="fg">
                            <label class="dyn-label">Matrícula</label>
                            <input type="text" name="nu_matricula" id="nuMatricula" class="fc" placeholder="Matrícula">
                        </div>
                        <div class="fg">
                            <label class="dyn-label">Setor / Lotação <span class="req">*</span></label>
                            <input type="text" name="nu_setor" id="nuSetor" class="fc" placeholder="Setor">
                        </div>
                        <div class="fg">
                            <label class="dyn-label">E-mail pessoal</label>
                            <input type="email" name="nu_email" id="nuEmail" class="fc" placeholder="email@pessoal.com">
                        </div>
                        <div class="fg">
                            <label class="dyn-label">Telefone</label>
                            <input type="text" name="nu_telefone" id="nuTel" class="fc" placeholder="(00) 00000-0000" maxlength="15" oninput="otv2MaskPhone(this)">
                        </div>
                        <div class="fg">
                            <label class="dyn-label">Tipo de vínculo <span class="req">*</span></label>
                            <select name="nu_tipo_funcionario" id="nuTipoFunc" class="fc">
                                <option value="empregado">Empregado</option>
                                <option value="estagiario">Estagiário</option>
                                <option value="terceirizado">Terceirizado</option>
                                <option value="servidor">Servidor público</option>
                                <option value="outro">Outro</option>
                            </select>
                        </div>
                        <div class="fg nu-full">
                            <label class="dyn-label">Trabalhou anteriormente no CAMG?</label>
                            <div style="display:flex;gap:16px;margin-top:4px;">
                                <label style="font-size:13px;cursor:pointer;display:flex;align-items:center;gap:6px;">
                                    <input type="radio" name="nu_trabalhou_camg" value="1" onchange="otv2ToggleNuField('nuCamgWrap',this.checked)"> Sim
                                </label>
                                <label style="font-size:13px;cursor:pointer;display:flex;align-items:center;gap:6px;">
                                    <input type="radio" name="nu_trabalhou_camg" value="0" checked> Não
                                </label>
                            </div>
                        </div>
                        <div class="fg nu-full" id="nuCamgWrap" style="display:none;">
                            <label class="dyn-label">Usuário CAMG anterior</label>
                            <input type="text" name="nu_usuario_camg" id="nuCamg" class="fc" placeholder="login.anterior">
                        </div>
                        <div class="fg nu-full">
                            <label class="dyn-label">Possui MASP?</label>
                            <div style="display:flex;gap:16px;margin-top:4px;">
                                <label style="font-size:13px;cursor:pointer;display:flex;align-items:center;gap:6px;">
                                    <input type="radio" name="nu_possui_masp" value="1" onchange="otv2ToggleNuField('nuMaspWrap',this.checked)"> Sim
                                </label>
                                <label style="font-size:13px;cursor:pointer;display:flex;align-items:center;gap:6px;">
                                    <input type="radio" name="nu_possui_masp" value="0" checked> Não
                                </label>
                            </div>
                        </div>
                        <div class="fg nu-full" id="nuMaspWrap" style="display:none;">
                            <label class="dyn-label">Número MASP</label>
                            <input type="text" name="nu_numero_masp" id="nuMasp" class="fc" placeholder="Número MASP">
                        </div>
                    </div>

                    <?php if (!empty($acessosNovo)): ?>
                    <div class="nu-acessos">
                        <div class="form-section-title">Acessos solicitados</div>
                        <?php foreach ($acessosNovo as $ac): ?>
                        <div class="nu-acesso-item">
                            <div class="nu-acesso-header">
                                <input type="checkbox" name="acessos[]" value="<?= (int)$ac['id'] ?>" id="ac<?= (int)$ac['id'] ?>"
                                    <?= $ac['exige_perfil'] ? 'onchange="otv2ToggleAcessoPerfil(this)"' : '' ?>>
                                <label for="ac<?= (int)$ac['id'] ?>"><?= htmlspecialchars($ac['nome'],ENT_QUOTES,'UTF-8') ?></label>
                            </div>
                            <?php if ($ac['exige_perfil']): ?>
                            <div class="nu-acesso-perfil" id="perfil_wrap_<?= (int)$ac['id'] ?>">
                                <label>Perfil desejado para este acesso:</label>
                                <input type="text" name="perfil_<?= (int)$ac['id'] ?>" class="fc" placeholder="Ex: Consulta, Edição…">
                            </div>
                            <?php endif; ?>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>

                    <div class="nu-termo">
                        <input type="checkbox" id="nuTermo" name="nu_termo_aceito" value="1">
                        <div>
                            <label for="nuTermo">Declaro que as informações acima são verdadeiras e estou ciente das políticas de acesso da organização.</label>
                        </div>
                    </div>
                </div>

            </div><!-- /colEsquerda -->

            <!-- ── COLUNA DIREITA ── -->
            <div id="colDireita">
                <div class="form-section-title">Detalhes da solicitação</div>

                <!-- Assunto -->
                <div class="fg" id="assuntoWrap">
                    <label for="fAssunto">Assunto <span class="req">*</span></label>
                    <div class="fc-wrap">
                        <input type="text" id="fAssunto" name="assunto" class="fc"
                            placeholder="Resuma o problema em uma linha"
                            maxlength="255" autocomplete="off"
                            oninput="document.getElementById('cntAssunto').textContent=this.value.length+'/255';otv2KbSearch(this.value)" required/>
                        <span class="cc" id="cntAssunto">0/255</span>
                    </div>
                    <!-- Sugestões KB -->
                    <div id="kbSugPanel"></div>
                </div>

                <!-- Descrição -->
                <div class="fg" id="descWrap">
                    <label for="fDescricao">Descrição <span class="req">*</span></label>
                    <div class="fc-wrap">
                        <textarea id="fDescricao" name="descricao" class="fc"
                            placeholder="O que acontece? Quando começou? Mensagens de erro?"
                            rows="5" oninput="document.getElementById('cntDesc').textContent=this.value.length" required></textarea>
                        <span class="cc" id="cntDesc">0</span>
                    </div>
                </div>

                <!-- Quem é afetado -->
                <div class="fg">
                    <label for="fQuem">Quem é o afetado? <span class="req">*</span></label>
                    <div class="ac-wrap">
                        <input type="text" id="fQuem" name="quem" class="fc"
                            placeholder="Nome ou login do usuário afetado"
                            autocomplete="off" oninput="otv2AC(this.value)"/>
                        <div class="ac-list" id="acList" style="display:none;"></div>
                    </div>
                </div>

                <!-- E-mail -->
                <div class="fg">
                    <label for="fEmail">E-mail para contato</label>
                    <input type="email" id="fEmail" name="email" class="fc"
                        placeholder="email@dominio.com"
                        value="<?= htmlspecialchars($userEmail,ENT_QUOTES,'UTF-8') ?>"/>
                </div>

                <!-- Botões -->
                <button type="submit" class="btn-submit-full" id="btnSubmit" onclick="return otv2Validate()">
                    <svg style="width:18px;height:18px" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"/></svg>
                    Enviar Chamado
                </button>
                <a href="index.php" class="btn-cancelar-form">
                    <span class="material-symbols-outlined" style="font-size:16px;">arrow_back</span>
                    Cancelar e voltar
                </a>
            </div>

        </div><!-- /form-two-col -->
    </form>

    </div><!-- /open-form-card -->
    </div><!-- /content-area -->
</main>

<script src="../includes/js/toast.js"></script>
<script>
(function(){
'use strict';

var cfg   = window.OTV2;
var state = {
    tipoId:0, tipoNome:'', flowType:'standard',
    motivoId:0, motivoNome:'', urgencia:'',
    dynForm: null, dynFields: []
};

/* ─── utils ─── */
function esc(s){ return String(s||'').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;'); }
function get(id){ return document.getElementById(id); }

/* ─── Render tipos ─── */
(function(){
    var g = get('tipoGrid'); if(!g) return;
    g.innerHTML = cfg.tipos.map(function(t){
        var bg = t.color||'#6c757d';
        return '<div class="tipo-card-inline" data-id="'+t.id+'" onclick="otv2SelTipo('+t.id+',this)">'
            +'<div class="tipo-icon" style="background:'+bg+'20;color:'+bg+'"><span class="material-symbols-outlined">'+esc(t.icon||'help')+'</span></div>'
            +'<div class="tipo-name">'+esc(t.name)+'</div>'
            +'</div>';
    }).join('') || '<p style="color:#94a3b8;font-size:13px;">Nenhum tipo disponível.</p>';
})();

/* ─── Seleção de tipo ─── */
window.otv2SelTipo = function(id, el){
    document.querySelectorAll('.tipo-card-inline').forEach(function(c){ c.classList.remove('selected'); });
    el.classList.add('selected');

    var tipo = cfg.tipos.find(function(t){ return t.id===id; });
    if(!tipo) return;

    state.tipoId   = id;
    state.tipoNome = tipo.name;
    state.flowType = tipo.form_type || 'standard';
    state.motivoId = 0; state.motivoNome = '';
    state.dynForm  = null; state.dynFields = [];

    get('hidTipo').value    = tipo.name;
    get('hidTipoId').value  = id;
    get('hidMotivo').value  = '';
    get('hidMotiveId').value= '';
    get('hidDynFormId').value = '0';
    get('hidDynAnswers').value = '[]';
    get('dynSlot').innerHTML = '';
    // Ao trocar de tipo: restaura campos padrão enquanto aguarda novo form
    otv2AplicarCamposPadrao(true, true, true);

    // Confidencial por tipo
    if(window.OTV2.canConfidential && get('confWrap')){
        get('confWrap').style.display = tipo.allow_confidential !== 0 ? '' : 'none';
        if(tipo.allow_confidential === 0){
            var chk = get('chkConf'); if(chk) chk.checked=false;
            get('hidConfidencial').value='0';
        }
    }

    // Fluxo Usuário Novo
    var isNovo = state.flowType === 'novo_usuario';
    get('nuSection').style.display  = isNovo ? 'block' : 'none';
    get('urgWrap').style.display    = isNovo ? 'none'  : '';
    get('assuntoWrap').style.display= isNovo ? 'none'  : '';
    get('descWrap').style.display   = isNovo ? 'none'  : '';
    get('fQuem').closest('.fg').style.display = isNovo ? 'none' : '';
    get('fEmail').closest('.fg').style.display= isNovo ? 'none' : '';
    if(isNovo){ get('hidFlowType').value='novo_usuario'; }
    else      { get('hidFlowType').value='normal'; }

    // Motivos
    var wrap = get('motivoWrap');
    var sel  = get('selectMotivo');
    if(tipo.motivos && tipo.motivos.length > 0){
        sel.innerHTML = '<option value="">— Selecione o motivo —</option>'
            + tipo.motivos.map(function(m){ return '<option value="'+esc(m.name)+'" data-id="'+m.id+'">'+esc(m.name)+'</option>'; }).join('');
        wrap.style.display = 'block';
    } else {
        wrap.style.display = 'none';
        // Sem motivos — tenta carregar form dinâmico direto
        if(!isNovo) otv2LoadDynForm(id, 0);
    }
};

/* ─── Seleção de motivo ─── */
window.otv2SelectMotivo = function(valor, texto, mid){
    state.motivoNome = valor;
    state.motivoId   = parseInt(mid||0,10);
    get('hidMotivo').value    = valor;
    get('hidMotiveId').value  = state.motivoId;
    if(!valor) return;
    otv2LoadDynForm(state.tipoId, state.motivoId);
};

/* ─── Carrega formulário dinâmico ─── */
function otv2LoadDynForm(tipoId, motiveId){
    get('dynSlot').innerHTML = '<div style="padding:12px;text-align:center;font-size:12px;color:#94a3b8;">Carregando campos…</div>';

    fetch(cfg.apiDynForm+'?ticket_type_id='+tipoId+'&ticket_motive_id='+motiveId, {credentials:'same-origin'})
    .then(function(r){ return r.json(); })
    .then(function(json){
        get('dynSlot').innerHTML = '';

        if(!json.success || !json.enabled || !json.form){
            // Sem formulário dinâmico → mostra todos os campos padrão
            otv2AplicarCamposPadrao(true, true, true);
            return;
        }

        state.dynForm   = json.form;
        state.dynFields = json.fields || [];
        get('hidDynFormId').value = json.form.id;

        // Respeita flags do formulário dinâmico
        // show_standard_* ausente = 1 (mostrar por padrão)
        var showSubject    = json.form.show_standard_subject     !== 0;
        var showDesc       = json.form.show_standard_description !== 0;
        var showAttachment = json.form.show_standard_attachment  !== 0;

        otv2AplicarCamposPadrao(showSubject, showDesc, showAttachment);
        renderDynForm(json.form, json.fields);
    })
    .catch(function(){
        get('dynSlot').innerHTML = '';
        otv2AplicarCamposPadrao(true, true, true);
    });
}

/* ─── Mostra/oculta campos padrão conforme formulário dinâmico ─── */
function otv2AplicarCamposPadrao(showSubject, showDesc, showAttachment){
    // Assunto
    var assuntoWrap = get('assuntoWrap');
    if(assuntoWrap) assuntoWrap.style.display = showSubject ? '' : 'none';

    // Descrição
    var descWrap = get('descWrap');
    if(descWrap) descWrap.style.display = showDesc ? '' : 'none';

    // Anexo
    var uploadZone    = get('uploadZone');
    var uploadPreview = get('uploadPreview');
    var uploadInput   = get('fileInput');
    var anexoTitle    = document.querySelector('.open-form-card .form-section-title[data-section="anexo"]');

    if(uploadZone)    uploadZone.style.display    = showAttachment ? '' : 'none';
    if(uploadPreview && !showAttachment) uploadPreview.style.display = 'none';
    if(uploadInput && !showAttachment)  uploadInput.value = '';
    if(anexoTitle)    anexoTitle.style.display    = showAttachment ? '' : 'none';
}

/* ─── Render formulário dinâmico ─── */
function renderDynForm(form, fields){
    var slot = get('dynSlot');
    var html = '<div class="dyn-section"><div class="dyn-section-title">Informações adicionais</div>';
    fields.forEach(function(f){
        html += renderDynField(f);
    });
    html += '</div>';
    slot.innerHTML = html;

    // Setup events
    fields.forEach(function(f){
        setupDynFieldEvents(f);
    });
    refreshDynConditions();
}

function renderDynField(f){
    var req = f.is_required ? '<span class="req">*</span>' : '';
    var help = f.help_text ? '<div class="dyn-help">'+esc(f.help_text)+'</div>' : '';
    var vis  = (!f.show_if_field_id) ? '' : ' style="display:none;"';

    var inner = '';
    switch(f.field_type){
        case 'text': case 'email': case 'phone': case 'number': case 'date':
            var itype = f.field_type === 'email' ? 'email'
                      : f.field_type === 'phone' ? 'tel'
                      : f.field_type === 'number' ? 'number'
                      : f.field_type === 'date' ? 'date' : 'text';
            inner = '<input type="'+itype+'" class="dyn-input" data-fid="'+f.id
                +'" data-field-key="'+esc(f.field_key)+'" placeholder="'+esc(f.placeholder||'')+'"'
                +(f.is_required?' data-required="1"':'')+' autocomplete="off">';
            break;

        case 'textarea':
            inner = '<textarea class="dyn-input" rows="3" data-fid="'+f.id
                +'" data-field-key="'+esc(f.field_key)+'" placeholder="'+esc(f.placeholder||'')+'"'
                +(f.is_required?' data-required="1"':'')+'></textarea>';
            break;

        case 'select':
            inner = '<select class="dyn-input" data-fid="'+f.id
                +'" data-field-key="'+esc(f.field_key)+'"'
                +(f.is_required?' data-required="1"':'')+'>'
                +'<option value="">Selecione</option>'
                +(f.options||[]).map(function(o){
                    return '<option value="'+esc(o.option_value)+'">'+esc(o.option_label)+'</option>';
                }).join('')
                +'</select>';
            break;

        case 'checkbox': case 'multiaccess':
            inner = '<div class="dyn-checks">'
                +(f.options||[]).map(function(o){
                    return '<label class="dyn-check-label">'
                        +'<input type="checkbox" data-fid="'+f.id+'" data-field-key="'+esc(f.field_key)+'" value="'+esc(o.option_value)+'">'
                        +esc(o.option_label)+'</label>';
                }).join('')+'</div>';
            break;

        case 'boolean':
            inner = '<label class="dyn-check-label">'
                +'<input type="checkbox" data-fid="'+f.id+'" data-field-key="'+esc(f.field_key)+'" data-boolean="1" value="Sim">'
                +'Sim</label>';
            break;

        case 'month_year':
            var months=['Janeiro','Fevereiro','Março','Abril','Maio','Junho',
                        'Julho','Agosto','Setembro','Outubro','Novembro','Dezembro'];
            var curYear = new Date().getFullYear();
            var yearOpts=''; for(var y=curYear-1;y<=curYear+2;y++) yearOpts+='<option value="'+String(y).padStart(2,'0')+('0'+y).slice(-2)+'">'+y+'</option>'.replace(String(y).padStart(2,'0')+('0'+y).slice(-2), y);
            var yOpts=''; for(var yi=curYear-1;yi<=curYear+2;yi++) yOpts+='<option value="'+yi+'">'+yi+'</option>';
            var mOpts=months.map(function(m,i){ var v=String(i+1).padStart(2,'0'); return '<option value="'+v+'">'+m+'</option>'; }).join('');
            inner = '<div class="dyn-my-row">'
                +'<select class="dyn-input dyn-my-month" data-my-fid="'+f.id+'">'+mOpts+'</select>'
                +'<select class="dyn-input dyn-my-year" data-my-fid="'+f.id+'">'+yOpts+'</select>'
                +'</div>'
                +'<input type="hidden" data-fid="'+f.id+'" data-field-key="'+esc(f.field_key)+'"'
                +(f.is_required?' data-required="1"':'')+' class="dyn-my-hidden">';
            break;

        case 'user_period_grid':
            inner = renderPeriodGrid(f);
            break;

        case 'asset_network_grid':
            inner = renderAssetGrid(f);
            break;

        default:
            inner = '<p style="font-size:12px;color:#94a3b8;">Campo "'+esc(f.field_type)+'" não suportado.</p>';
    }

    return '<div class="dyn-field-wrap" data-dynamic-field="'+f.id+'"'+vis+'>'
        +'<label class="dyn-label">'+esc(f.label)+' '+req+'</label>'
        +inner+help
        +'</div>';
}

/* ─── Grid Período/Usuário ─── */
function renderPeriodGrid(f){
    return '<div class="dyn-grid-wrap" data-grid-type="period" data-fid="'+f.id+'" data-fkey="'+esc(f.field_key)+'">'
        +'<div class="dyn-grid-head">'
        +  '<span class="dyn-grid-title">'+esc(f.label)+'</span>'
        +  '<button type="button" class="dyn-grid-add" onclick="otv2AddPeriodRow('+f.id+')">+ Adicionar usuário</button>'
        +'</div>'
        +'<div class="dyn-grid-table">'
        +  '<div class="dyn-grid-header">'
        +    '<div class="dyn-grid-cell">Usuário</div>'
        +    '<div class="dyn-grid-cell-sm">Início</div>'
        +    '<div class="dyn-grid-cell-sm">Dias</div>'
        +    '<div class="dyn-grid-cell-sm">Fim</div>'
        +    '<div class="dyn-grid-cell-xs"></div>'
        +  '</div>'
        +  '<div class="dyn-grid-rows" id="gridRows_'+f.id+'"><div class="dyn-grid-empty">Nenhum usuário adicionado.</div></div>'
        +'</div></div>';
}

window.otv2AddPeriodRow = function(fid){
    var container = get('gridRows_'+fid);
    if(!container) return;
    var empty = container.querySelector('.dyn-grid-empty');
    if(empty) empty.remove();

    var idx = container.children.length;
    var div = document.createElement('div');
    div.className = 'dyn-grid-row';
    div.dataset.rowIdx = idx;
    div.innerHTML = ''
        +'<div class="dyn-grid-cell" style="position:relative;">'
        +  '<input class="dyn-grid-input" placeholder="Nome ou login" autocomplete="off"'
        +         ' oninput="otv2PeriodUserSearch(this,'+fid+')">'
        +  '<div class="dyn-ac-list" style="display:none;"></div>'
        +  '<input type="hidden" class="dyn-period-uid">'
        +  '<input type="hidden" class="dyn-period-login">'
        +  '<input type="hidden" class="dyn-period-email">'
        +  '<input type="hidden" class="dyn-period-mat">'
        +  '<input type="hidden" class="dyn-period-setor">'
        +'</div>'
        +'<div class="dyn-grid-cell-sm"><input type="date" class="dyn-grid-input dyn-period-inicio" oninput="otv2CalcFim(this)"></div>'
        +'<div class="dyn-grid-cell-sm"><input type="number" class="dyn-grid-input dyn-period-dias" min="1" max="366" placeholder="Qtd" oninput="otv2CalcFim(this)"></div>'
        +'<div class="dyn-grid-cell-sm"><input type="date" class="dyn-grid-input dyn-period-fim" readonly></div>'
        +'<div class="dyn-grid-cell-xs"><button type="button" class="dyn-grid-del" onclick="this.closest(\'.dyn-grid-row\').remove()">&times;</button></div>';
    container.appendChild(div);
};

window.otv2PeriodUserSearch = function(input, fid){
    var q = input.value.trim();
    var acList = input.nextElementSibling;
    if(q.length < 2){ acList.style.display='none'; return; }
    fetch(cfg.apiDynUsers+'?q='+encodeURIComponent(q), {credentials:'same-origin'})
    .then(function(r){ return r.json(); })
    .then(function(json){
        if(!json.success||!json.items||!json.items.length){ acList.style.display='none'; return; }
        acList.innerHTML = json.items.slice(0,6).map(function(u){
            return '<div class="dyn-ac-item" onclick="otv2PeriodPickUser(this,'+JSON.stringify(u)+','+fid+')">'
                +esc(u.nome)+' <span style="color:#94a3b8;font-size:11px;">('+esc(u.usuario)+')</span></div>';
        }).join('');
        acList.style.display='block';
    });
};

window.otv2PeriodPickUser = function(el, u, fid){
    var row  = el.closest('.dyn-grid-row');
    var acList = el.parentNode;
    row.querySelector('.dyn-grid-input').value = u.nome;
    row.querySelector('.dyn-period-uid').value   = u.id;
    row.querySelector('.dyn-period-login').value = u.usuario;
    row.querySelector('.dyn-period-email').value = u.email||'';
    row.querySelector('.dyn-period-mat').value   = u.matricula||'';
    row.querySelector('.dyn-period-setor').value = u.setor||'';
    acList.style.display='none';
};

window.otv2CalcFim = function(input){
    var row = input.closest('.dyn-grid-row');
    var inicio = row.querySelector('.dyn-period-inicio').value;
    var dias   = parseInt(row.querySelector('.dyn-period-dias').value||'0',10);
    var fimEl  = row.querySelector('.dyn-period-fim');
    if(inicio && dias > 0){
        var d = new Date(inicio+'T00:00:00');
        d.setDate(d.getDate() + dias - 1);
        fimEl.value = d.toISOString().slice(0,10);
    } else {
        fimEl.value = '';
    }
};

/* ─── Grid Equipamento/Rede ─── */
function renderAssetGrid(f){
    return '<div class="dyn-grid-wrap" data-grid-type="asset" data-fid="'+f.id+'" data-fkey="'+esc(f.field_key)+'">'
        +'<div class="dyn-grid-head">'
        +  '<span class="dyn-grid-title">'+esc(f.label)+'</span>'
        +  '<button type="button" class="dyn-grid-add" onclick="otv2AddAssetRow('+f.id+')">+ Adicionar equipamento</button>'
        +'</div>'
        +'<div class="dyn-grid-table" style="overflow-x:auto;">'
        +  '<div class="dyn-grid-header" style="min-width:860px;">'
        +    '<div class="dyn-grid-cell">Usuário</div>'
        +    '<div class="dyn-grid-cell">Patrimônio</div>'
        +    '<div class="dyn-grid-cell">MAC</div>'
        +    '<div class="dyn-grid-cell">Orig. / Ponto</div>'
        +    '<div class="dyn-grid-cell">Dest. / Ponto</div>'
        +    '<div class="dyn-grid-cell-sm">Telefone</div>'
        +    '<div class="dyn-grid-cell-xs"></div>'
        +  '</div>'
        +  '<div class="dyn-grid-rows" id="assetRows_'+f.id+'"><div class="dyn-grid-empty">Nenhum equipamento adicionado.</div></div>'
        +'</div></div>';
}

window.otv2AddAssetRow = function(fid){
    var container = get('assetRows_'+fid);
    if(!container) return;
    var empty = container.querySelector('.dyn-grid-empty');
    if(empty) empty.remove();

    var div = document.createElement('div');
    div.className = 'dyn-grid-row';
    div.style.minWidth = '860px';
    div.innerHTML = ''
        /* Usuário com autocomplete */
        +'<div class="dyn-grid-cell" style="position:relative;">'
        +  '<input class="dyn-grid-input" placeholder="Nome ou login…" autocomplete="off"'
        +         ' oninput="otv2AssetUserSearch(this,'+fid+')">'
        +  '<div class="dyn-ac-list" style="display:none;"></div>'
        +  '<input type="hidden" class="dyn-asset-uid">'
        +  '<input type="hidden" class="dyn-asset-login">'
        +  '<input type="hidden" class="dyn-asset-email">'
        +'</div>'
        /* Patrimônio */
        +'<div class="dyn-grid-cell" style="position:relative;">'
        +  '<input class="dyn-grid-input dyn-asset-pat" placeholder="Patrimônio" autocomplete="off"'
        +         ' oninput="otv2AssetSearch(this)">'
        +'</div>'
        /* MAC (readonly, preenchido pelo patrimônio) */
        +'<div class="dyn-grid-cell">'
        +  '<input class="dyn-grid-input dyn-asset-mac" placeholder="MAC" readonly>'
        +'</div>'
        /* Estação origem + ponto de rede origem */
        +'<div class="dyn-grid-cell">'
        +  '<input class="dyn-grid-input dyn-asset-orig" placeholder="Estação origem" autocomplete="off"'
        +         ' oninput="otv2StationSearch(this,\'origem\')" style="margin-bottom:3px;">'
        +  '<input class="dyn-grid-input dyn-asset-ponto-orig" placeholder="Ponto de rede" readonly style="font-size:11px;">'
        +'</div>'
        /* Estação destino + ponto de rede destino */
        +'<div class="dyn-grid-cell">'
        +  '<input class="dyn-grid-input dyn-asset-dest" placeholder="Estação destino" autocomplete="off"'
        +         ' oninput="otv2StationSearch(this,\'destino\')" style="margin-bottom:3px;">'
        +  '<input class="dyn-grid-input dyn-asset-ponto-dest" placeholder="Ponto de rede" readonly style="font-size:11px;">'
        +'</div>'
        /* Telefone */
        +'<div class="dyn-grid-cell-sm">'
        +  '<input class="dyn-grid-input dyn-asset-tel" placeholder="Telefone" maxlength="20">'
        +'</div>'
        /* Remover */
        +'<div class="dyn-grid-cell-xs">'
        +  '<button type="button" class="dyn-grid-del" onclick="this.closest(\'.dyn-grid-row\').remove()">&times;</button>'
        +'</div>';
    container.appendChild(div);
};

/* ── Autocomplete usuário no grid de equipamento ── */
window.otv2AssetUserSearch = function(input, fid){
    var q = input.value.trim();
    var ac = input.nextElementSibling; // .dyn-ac-list
    if(q.length < 2){ ac.style.display='none'; return; }
    // Usa a API de lookup que retorna usuario_acesso (campo correto)
    fetch(cfg.apiDynAsset+'?action=user&q='+encodeURIComponent(q),{credentials:'same-origin'})
    .then(function(r){return r.json();})
    .then(function(json){
        if(!json.success||!json.items||!json.items.length){ac.style.display='none';return;}
        ac.innerHTML=json.items.slice(0,8).map(function(u){
            var login = u.usuario_acesso||u.usuario||'';
            return '<div class="dyn-ac-item" onclick="otv2AssetPickUser(this,'+JSON.stringify(u)+')">'
                +'<strong style="font-size:12px;">'+esc(u.nome)+'</strong>'
                +' <span style="color:#94a3b8;font-size:11px;">('+esc(login)+')</span></div>';
        }).join('');
        ac.style.display='block';
    })
    .catch(function(){ ac.style.display='none'; });
};

window.otv2AssetPickUser = function(el, u){
    var row   = el.closest('.dyn-grid-row');
    var login = u.usuario_acesso || u.usuario || '';
    row.querySelector('.dyn-grid-input').value   = u.nome;
    row.querySelector('.dyn-asset-uid').value    = u.id;
    row.querySelector('.dyn-asset-login').value  = login;
    row.querySelector('.dyn-asset-email').value  = u.email||'';
    el.parentNode.style.display='none';
};

/* ── Busca patrimônio com autocomplete ── */
window.otv2AssetSearch = function(input){
    var pat = input.value.trim();
    if(pat.length < 2) return;
    var row = input.closest('.dyn-grid-row');
    // Busca lista de sugestões de patrimônio
    fetch(cfg.apiDynAsset+'?action=asset&q='+encodeURIComponent(pat),{credentials:'same-origin'})
    .then(function(r){return r.json();})
    .then(function(json){
        if(!json.success||!json.items||!json.items.length) return;
        // Preenche MAC do primeiro resultado exato
        var exact = json.items.find(function(i){ return i.patrimonio===pat; }) || json.items[0];
        if(exact) row.querySelector('.dyn-asset-mac').value = exact.mac_address||'';
        // Mostra sugestões se houver mais de uma
        var ac = input.parentNode.querySelector('.dyn-ac-list');
        if(!ac){
            ac = document.createElement('div');
            ac.className = 'dyn-ac-list';
            input.parentNode.style.position='relative';
            input.parentNode.appendChild(ac);
        }
        if(json.items.length > 1){
            ac.innerHTML = json.items.slice(0,6).map(function(a){
                return '<div class="dyn-ac-item" onclick="otv2PickAsset(this,\''+esc(a.patrimonio)+'\',\''+esc(a.mac_address||'')+'\','+input.dataset.rowRef+')">'
                    +'<strong>'+esc(a.patrimonio)+'</strong>'
                    +(a.descricao?' <span style="color:#94a3b8;font-size:11px;">'+esc(a.descricao)+'</span>':'')
                    +'</div>';
            }).join('');
            ac.style.display='block';
        } else {
            ac.style.display='none';
        }
    })
    .catch(function(){});
};

window.otv2PickAsset = function(el, pat, mac){
    var row = el.closest('.dyn-grid-row');
    row.querySelector('.dyn-asset-pat').value = pat;
    row.querySelector('.dyn-asset-mac').value = mac;
    el.parentNode.style.display='none';
};

/* ── Busca estação com autocomplete e preenche ponto de rede ── */
window.otv2StationSearch = function(input, tipo){
    var val = input.value.trim().toUpperCase().replace(/[^A-Z0-9]/g,'');
    if(val.length < 3) return;
    fetch(cfg.apiDynAsset+'?action=station&q='+encodeURIComponent(val),{credentials:'same-origin'})
    .then(function(r){return r.json();})
    .then(function(json){
        if(!json.success) return;
        // Normaliza valor da estação
        if(json.normalized_station) input.value = json.normalized_station;
        // Preenche ponto de rede correspondente
        if(json.items && json.items.length > 0){
            var row  = input.closest('.dyn-grid-row');
            var exact = json.items.find(function(i){ return i.match_exato; }) || json.items[0];
            if(tipo === 'origem'){
                var pontoField = row.querySelector('.dyn-asset-ponto-orig');
                if(pontoField && exact.ponto_rede) pontoField.value = exact.ponto_rede;
            } else {
                var pontoFieldD = row.querySelector('.dyn-asset-ponto-dest');
                if(pontoFieldD && exact.ponto_rede) pontoFieldD.value = exact.ponto_rede;
            }
        }
    })
    .catch(function(){});
};

/* ─── Condicional ─── */
function setupDynFieldEvents(f){
    // month_year sync
    if(f.field_type === 'month_year'){
        var slot = get('dynSlot');
        var mSel = slot.querySelector('[data-my-fid="'+f.id+'"].dyn-my-month');
        var ySel = slot.querySelector('[data-my-fid="'+f.id+'"].dyn-my-year');
        var hid  = slot.querySelector('.dyn-my-hidden[data-fid="'+f.id+'"]');
        function syncMY(){ if(hid&&mSel&&ySel) hid.value=mSel.value+'/'+ySel.value; }
        if(mSel) mSel.addEventListener('change',function(){ syncMY(); refreshDynConditions(); });
        if(ySel) ySel.addEventListener('change',syncMY);
        syncMY();
        return;
    }
    // Para campos que podem disparar condicionais
    var inputs = get('dynSlot').querySelectorAll('[data-fid="'+f.id+'"]');
    inputs.forEach(function(inp){
        inp.addEventListener('change', refreshDynConditions);
        inp.addEventListener('input',  refreshDynConditions);
    });
}

function dynFieldValue(fieldId){
    var slot = get('dynSlot');
    var inputs = slot.querySelectorAll('[data-fid="'+fieldId+'"]:not([disabled])');
    if(!inputs.length) return '';
    var first = inputs[0];
    if(first.type==='checkbox'){
        var checked = [];
        inputs.forEach(function(i){ if(i.checked) checked.push(i.value); });
        if(first.dataset.boolean) return first.checked ? 'Sim' : 'Não';
        return checked.join(', ');
    }
    return first.value||'';
}

function refreshDynConditions(){
    state.dynFields.forEach(function(f){
        if(!f.show_if_field_id) return;
        var wrap    = get('dynSlot').querySelector('[data-dynamic-field="'+f.id+'"]');
        if(!wrap) return;
        var depVal  = dynFieldValue(f.show_if_field_id);
        var visible = depVal.trim() === String(f.show_if_value||'').trim();
        wrap.style.display = visible ? '' : 'none';
        wrap.querySelectorAll('input,select,textarea').forEach(function(i){ i.disabled = !visible; });
    });
}

/* ─── Urgência ─── */
window.otv2SelUrg = function(urg, el){
    document.querySelectorAll('.urg-opt').forEach(function(c){ c.classList.remove('sel-baixa','sel-media','sel-alta'); });
    el.classList.add('sel-'+urg);
    state.urgencia = urg;
    get('hidUrgencia').value = urg;
};

/* ─── Autocomplete quem ─── */
var acTimer=null;
window.otv2AC = function(q){
    clearTimeout(acTimer);
    var list = get('acList');
    if(q.length<2){ list.style.display='none'; return; }
    acTimer=setTimeout(function(){
        var q2=q.toLowerCase();
        var m=cfg.usuarios.filter(function(u){ return (u.nome||'').toLowerCase().indexOf(q2)>=0||(u.usuario||'').toLowerCase().indexOf(q2)>=0; }).slice(0,8);
        if(!m.length){ list.style.display='none'; return; }
        list.innerHTML=m.map(function(u){
            var foto=u.foto?'../'+u.foto:'../includes/logos/profile-img.png';
            return '<div class="ac-item" onclick="otv2Pick(\''+esc(u.nome)+'\')">'
                +'<img src="'+esc(foto)+'" onerror="this.src=\'../includes/logos/profile-img.png\'">'
                +'<div><strong>'+esc(u.nome)+'</strong><small>'+esc(u.usuario||u.email||'')+'</small></div></div>';
        }).join('');
        list.style.display='block';
    },200);
};
window.otv2Pick=function(nome){ get('fQuem').value=nome; get('acList').style.display='none'; };
document.addEventListener('click',function(e){ var l=get('acList'); if(l&&!l.contains(e.target)&&e.target.id!=='fQuem') l.style.display='none'; });
// Fecha autocomplete grids ao clicar fora
document.addEventListener('click',function(e){
    document.querySelectorAll('.dyn-ac-list').forEach(function(ac){
        if(!ac.contains(e.target)) ac.style.display='none';
    });
});

/* ─── Upload ─── */
window.otv2SetFile=function(i){ if(i.files&&i.files[0]) showPrev(i.files[0]); };
window.otv2Drop=function(e){ e.preventDefault(); get('uploadZone').classList.remove('drag'); var f=e.dataTransfer.files; if(!f||!f[0]) return; get('fileInput').files=f; showPrev(f[0]); };
function showPrev(f){ if(f.size>10*1024*1024){ showToast('Arquivo maior que 10MB.','error'); return; } get('uploadZone').style.display='none'; get('uploadFileName').textContent=f.name+' ('+(f.size/1024/1024).toFixed(2)+' MB)'; get('uploadPreview').style.display='flex'; }
window.otv2RemoveFile=function(){ get('fileInput').value=''; get('uploadZone').style.display=''; get('uploadPreview').style.display='none'; };

/* ─── Usuário Novo helpers ─── */
window.otv2ToggleNuField=function(wrapId, show){ var el=get(wrapId); if(el) el.style.display=show?'block':'none'; };
window.otv2ToggleAcessoPerfil=function(chk){ var wid='perfil_wrap_'+chk.value; var el=get(wid); if(el) el.style.display=chk.checked?'block':'none'; };
window.otv2MaskCpf=function(el){ var v=el.value.replace(/\D/g,'').slice(0,11); v=v.replace(/(\d{3})(\d)/,'$1.$2').replace(/(\d{3})(\d)/,'$1.$2').replace(/(\d{3})(\d{1,2})$/,'$1-$2'); el.value=v; };
window.otv2MaskPhone=function(el){ var v=el.value.replace(/\D/g,'').slice(0,11); v=v.length<=10?v.replace(/(\d{2})(\d{4})(\d)/,'($1) $2-$3'):v.replace(/(\d{2})(\d{5})(\d)/,'($1) $2-$3'); el.value=v; };

/* ─── KB Sugestões ─── */
var kbTimer=null;
window.otv2KbSearch=function(q){
    clearTimeout(kbTimer);
    var panel=get('kbSugPanel'); if(!panel) return;
    if(q.length<4){ panel.style.display='none'; return; }
    kbTimer=setTimeout(function(){
        fetch(cfg.apiKB+'?search='+encodeURIComponent(q)+'&limit=3',{credentials:'same-origin'})
        .then(function(r){return r.json();})
        .then(function(json){
            if(!json.success||!json.data||!json.data.length){ panel.style.display='none'; return; }
            panel.innerHTML='<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px;">'
                +'<span style="font-size:12px;font-weight:700;color:var(--custom-primary-text,#2563eb);">💡 Artigos relacionados — talvez resolva sem abrir chamado</span>'
                +'<button type="button" onclick="get(\'kbSugPanel\').style.display=\'none\'" style="border:none;background:none;cursor:pointer;font-size:16px;color:#94a3b8;">&times;</button>'
                +'</div>'
                +json.data.map(function(a){
                    return '<a href="../kb_v2.php?article='+a.id+'" target="_blank" rel="noopener"'
                        +' style="display:flex;align-items:center;gap:8px;padding:7px 10px;border-radius:8px;text-decoration:none;background:#fff;border:1px solid var(--custom-primary-border,#e0f2fe);margin-bottom:4px;"'
                        +' onmouseover="this.style.background=\'var(--custom-primary-soft,#dbeafe)\'" onmouseout="this.style.background=\'#fff\'">'
                        +'<span style="font-size:14px;">📄</span>'
                        +'<span style="font-size:13px;font-weight:500;color:#1e293b;flex:1;">'+esc(a.title||'Artigo')+'</span>'
                        +'<span style="font-size:11px;color:var(--custom-primary,#3b82f6);">Ver →</span></a>';
                }).join('')
                +'<p style="font-size:11px;color:#64748b;margin-top:6px;text-align:center;">Se encontrou a solução, não precisa abrir chamado ✓</p>';
            panel.style.display='block';
        })
        .catch(function(){ panel.style.display='none'; });
    },500);
};

/* ─── Coleta respostas dinâmicas ─── */
function collectDynAnswers(){
    if(!state.dynForm || !state.dynFields.length) return true;
    var answers = [];
    var ok = true;

    state.dynFields.forEach(function(f){
        var wrap = get('dynSlot').querySelector('[data-dynamic-field="'+f.id+'"]');
        if(!wrap || wrap.style.display==='none') return; // campo oculto = skip

        var value;

        if(f.field_type === 'user_period_grid'){
            var rows = collectPeriodRows(f);
            if(f.is_required && !rows.length){ showToast('Adicione ao menos um usuário em: '+f.label,'error'); ok=false; return; }
            answers.push({field_id:f.id, field_key:f.field_key, label:f.label, value:rows, rows:rows});
            return;
        }

        if(f.field_type === 'asset_network_grid'){
            var arows = collectAssetRows(f);
            if(f.is_required && !arows.length){ showToast('Adicione ao menos um equipamento em: '+f.label,'error'); ok=false; return; }
            answers.push({field_id:f.id, field_key:f.field_key, label:f.label, value:arows, rows:arows});
            return;
        }

        if(f.field_type === 'boolean'){
            var bchk = wrap.querySelector('[data-fid="'+f.id+'"]');
            value = (bchk && bchk.checked) ? 'Sim' : 'Não';
        } else if(f.field_type === 'checkbox' || f.field_type === 'multiaccess'){
            var checked = [];
            wrap.querySelectorAll('[data-fid="'+f.id+'"]:checked').forEach(function(i){ checked.push(i.value); });
            value = checked.join(', ');
        } else {
            var inp = wrap.querySelector('[data-fid="'+f.id+'"]');
            value = inp ? (inp.value||'') : '';
        }

        if(f.is_required && String(value).trim()===''){
            showToast('Campo obrigatório: '+f.label,'error'); ok=false; return;
        }
        if(String(value).trim()) answers.push({field_id:f.id, field_key:f.field_key, label:f.label, value:value});
    });

    if(!ok) return false;
    get('hidDynAnswers').value = JSON.stringify(answers);
    return true;
}

function collectPeriodRows(f){
    var rows=[];
    var container = get('gridRows_'+f.id); if(!container) return rows;
    container.querySelectorAll('.dyn-grid-row').forEach(function(row){
        var nome  = row.querySelector('.dyn-grid-input').value.trim();
        var login = row.querySelector('.dyn-period-login').value.trim();
        var uid   = parseInt(row.querySelector('.dyn-period-uid').value||'0',10);
        var ini   = row.querySelector('.dyn-period-inicio').value;
        var dias  = parseInt(row.querySelector('.dyn-period-dias').value||'0',10);
        var fim   = row.querySelector('.dyn-period-fim').value;
        if((!nome&&!login) || !ini || !dias) return;
        rows.push({
            usuario_id: uid, usuario_acesso: login, usuario_nome: nome,
            usuario_email: row.querySelector('.dyn-period-email').value,
            usuario_matricula: row.querySelector('.dyn-period-mat').value,
            usuario_setor: row.querySelector('.dyn-period-setor').value,
            tipo_registro: 'OUTRO', data_inicio: ini,
            quantidade_dias: dias, data_final: fim, observacao: ''
        });
    });
    return rows;
}

function collectAssetRows(f){
    var rows=[];
    var container = get('assetRows_'+f.id); if(!container) return rows;
    container.querySelectorAll('.dyn-grid-row').forEach(function(row){
        var login = row.querySelector('.dyn-asset-login').value.trim();
        var pat   = row.querySelector('.dyn-asset-pat').value.trim();
        if(!login || !pat) return;
        rows.push({
            usuario_id:        parseInt(row.querySelector('.dyn-asset-uid').value||'0',10),
            usuario_nome:      row.querySelector('.dyn-grid-input').value.trim(),
            usuario_acesso:    login,
            usuario_email:     row.querySelector('.dyn-asset-email').value,
            patrimonio:        pat,
            mac_address:       row.querySelector('.dyn-asset-mac').value,
            estacao_origem:    row.querySelector('.dyn-asset-orig').value.trim().toUpperCase(),
            ponto_rede_origem: (row.querySelector('.dyn-asset-ponto-orig')||{value:''}).value,
            estacao_destino:   row.querySelector('.dyn-asset-dest').value.trim().toUpperCase(),
            ponto_rede_destino:(row.querySelector('.dyn-asset-ponto-dest')||{value:''}).value,
            telefone:          row.querySelector('.dyn-asset-tel').value
        });
    });
    return rows;
}

/* ─── Validação e submit ─── */
window.otv2Validate = function(){
    if(!state.tipoId){ showToast('Selecione o tipo de solicitação.','error'); return false; }

    if(state.flowType === 'novo_usuario'){
        if(!get('nuNome').value.trim()){ showToast('Informe o nome do usuário.','error'); return false; }
        if(!get('nuCargo').value.trim()){ showToast('Informe o cargo.','error'); return false; }
        if(!get('nuCpf').value.trim()){ showToast('Informe o CPF.','error'); return false; }
        if(!get('nuSetor').value.trim()){ showToast('Informe o setor.','error'); return false; }
        if(!get('nuTermo').checked){ showToast('Aceite o termo para continuar.','error'); return false; }
    } else {
        var tipo = cfg.tipos.find(function(t){ return t.id===state.tipoId; });
        if(tipo && tipo.motivos && tipo.motivos.length > 0 && !state.motivoNome){
            showToast('Selecione o motivo.','error'); return false;
        }
        if(!state.urgencia){ showToast('Selecione a urgência.','error'); return false; }

        var showSubj = !state.dynForm || state.dynForm.show_standard_subject !== 0;
        var showDesc = !state.dynForm || state.dynForm.show_standard_description !== 0;
        if(showSubj && !get('fAssunto').value.trim()){ showToast('Informe o assunto.','error'); get('fAssunto').focus(); return false; }
        if(showDesc && !get('fDescricao').value.trim()){ showToast('Informe a descrição.','error'); get('fDescricao').focus(); return false; }
        if(!get('fQuem').value.trim()){ showToast('Informe quem é o afetado.','error'); get('fQuem').focus(); return false; }

        if(!collectDynAnswers()) return false;
    }

    var btn = get('btnSubmit');
    btn.disabled=true;
    btn.innerHTML='<span class="material-symbols-outlined" style="font-size:18px;animation:spin 1s linear infinite">progress_activity</span> Enviando…';
    return true;
};

var s=document.createElement('style'); s.textContent='@keyframes spin{from{transform:rotate(0)}to{transform:rotate(360deg)}}';
document.head.appendChild(s);

/* ─── Sidebar ─── */
var stBtn=get('sidebar-toggle'), sb=document.querySelector('.sidebar');
if(stBtn&&sb){
    var fixa=localStorage.getItem('sidebar-fixa')==='true';
    if(fixa){sb.classList.add('fixa');get('sidebar-toggle-icon').textContent='chevron_left';}
    stBtn.addEventListener('click',function(){ sb.classList.toggle('fixa'); var f=sb.classList.contains('fixa'); localStorage.setItem('sidebar-fixa',f); get('sidebar-toggle-icon').textContent=f?'chevron_left':'chevron_right'; });
}
document.querySelectorAll('.submenu-toggle').forEach(function(btn){ btn.addEventListener('click',function(e){ e.preventDefault(); var li=btn.closest('.has-submenu'); if(li) li.classList.toggle('open'); }); });

})();
</script>
<script src="../includes/js/custom-colors.js?v=<?= ver('includes/js/custom-colors.js') ?>"></script>
<script src="../includes/js/theme.js?v=<?= ver('includes/js/theme.js') ?>"></script>

</body>
</html>
