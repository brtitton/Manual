<?php
require_once __DIR__ . '/includes/security.php';
security_require_login_redirect('Index.php');
header('Content-Type: text/html; charset=UTF-8');

require_once __DIR__ . '/includes/config/database.php';
require_once __DIR__ . '/includes/classes/Permissions.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['csrf_token'];

$db   = new Database();
$conn = $db->getConnection();

$userId    = (int)($_SESSION['user_id'] ?? 0);
$userNome  = 'Usuário';
$userNivel = 'usuario';
$userCargo = '';
$userFoto  = 'includes/logos/profile-img.png';

if ($conn && $userId > 0) {
    try {
        $st = $conn->prepare("SELECT nome, nivel, cargo, foto FROM usuarios WHERE id = ? LIMIT 1");
        $st->execute(array($userId));
        $ud = $st->fetch(PDO::FETCH_ASSOC);
        if ($ud) {
            $userNome  = $ud['nome']  ?? $userNome;
            $userNivel = $ud['nivel'] ?? $userNivel;
            $userCargo = $ud['cargo'] ?? $userCargo;
            $userFoto  = !empty($ud['foto']) ? $ud['foto'] : $userFoto;
        }
    } catch (Throwable $e) {}
}

$isAdmin   = Permissions::isAdminLevel($userNivel);
$canManage = Permissions::canManageTicketsFor($userNivel, $userCargo);
if (!$canManage) { header('Location: home.php'); exit; }

// ---- Filtros da URL ----
$filtroMes   = trim($_GET['mes']   ?? date('Y-m'));   // ex: 2026-06
$filtroSetor = trim($_GET['setor'] ?? '');
$filtroTipo  = trim($_GET['tipo']  ?? '');
$filtroTech  = (int)($_GET['tech'] ?? 0);

// ---- KPIs ----
$kpis = array('total'=>0,'abertos'=>0,'resolvidos'=>0,'cancelados'=>0,'tempo_medio_h'=>null,'sem_tecnico'=>0);
try {
    $mStart = $filtroMes . '-01';
    $mEnd   = date('Y-m-t', strtotime($mStart));

    $st = $conn->prepare("
        SELECT
            COUNT(*) AS total,
            SUM(status = 'ABERTO' OR status = 'EM ANDAMENTO' OR status = 'AGUARDANDO') AS abertos,
            SUM(status = 'RESOLVIDO') AS resolvidos,
            SUM(status = 'CANCELADO') AS cancelados,
            AVG(CASE WHEN completed_at IS NOT NULL THEN TIMESTAMPDIFF(HOUR, data_criacao, completed_at) END) AS tempo_medio,
            SUM(atendente_id IS NULL OR atendente_id = 0) AS sem_tecnico
        FROM chamados
        WHERE data_criacao BETWEEN ? AND ?
    ");
    $st->execute(array($mStart . ' 00:00:00', $mEnd . ' 23:59:59'));
    $r = $st->fetch(PDO::FETCH_ASSOC);
    if ($r) {
        $kpis['total']         = (int)$r['total'];
        $kpis['abertos']       = (int)$r['abertos'];
        $kpis['resolvidos']    = (int)$r['resolvidos'];
        $kpis['cancelados']    = (int)$r['cancelados'];
        $kpis['sem_tecnico']   = (int)$r['sem_tecnico'];
        $kpis['tempo_medio_h'] = $r['tempo_medio'] !== null ? round((float)$r['tempo_medio'], 1) : null;
    }
} catch (Throwable $e) {}

// ---- Por Setor ----
$porSetor = array();
try {
    $st = $conn->query("
        SELECT COALESCE(NULLIF(TRIM(u.setor),''),'Sem setor') AS setor,
               COUNT(*) AS total,
               SUM(c.status='RESOLVIDO') AS resolvidos,
               SUM(c.status NOT IN ('RESOLVIDO','CANCELADO')) AS abertos
        FROM chamados c
        LEFT JOIN usuarios u ON u.id = c.usuario_id
        GROUP BY setor
        ORDER BY total DESC
        LIMIT 20
    ");
    $porSetor = $st->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}

// ---- Por Tipo ----
$porTipo = array();
try {
    $st = $conn->query("
        SELECT COALESCE(tt.name, c.tipo_solicitacao, 'Sem tipo') AS tipo,
               COUNT(*) AS total,
               SUM(c.status='RESOLVIDO') AS resolvidos,
               AVG(CASE WHEN c.completed_at IS NOT NULL THEN TIMESTAMPDIFF(HOUR, c.data_criacao, c.completed_at) END) AS tempo_medio
        FROM chamados c
        LEFT JOIN ticket_types tt ON tt.id = c.ticket_type_id
        GROUP BY tipo
        ORDER BY total DESC
        LIMIT 20
    ");
    $porTipo = $st->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}

// ---- Por Técnico ----
$porTecnico = array();
try {
    $st = $conn->query("
        SELECT COALESCE(ua.nome,'Sem técnico') AS tecnico,
               COUNT(*) AS total,
               SUM(c.status='RESOLVIDO') AS resolvidos,
               SUM(c.status NOT IN ('RESOLVIDO','CANCELADO')) AS abertos,
               AVG(CASE WHEN c.completed_at IS NOT NULL THEN TIMESTAMPDIFF(HOUR, c.data_criacao, c.completed_at) END) AS tempo_medio
        FROM chamados c
        LEFT JOIN usuarios ua ON ua.id = c.atendente_id
        GROUP BY c.atendente_id
        ORDER BY resolvidos DESC
        LIMIT 20
    ");
    $porTecnico = $st->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}

// ---- Volume diário (mês atual) ----
$volumeDiario = array();
try {
    $mStart = $filtroMes . '-01';
    $mEnd   = date('Y-m-t', strtotime($mStart));
    $st = $conn->prepare("
        SELECT DATE(data_criacao) AS dia, COUNT(*) AS total
        FROM chamados
        WHERE data_criacao BETWEEN ? AND ?
        GROUP BY dia
        ORDER BY dia ASC
    ");
    $st->execute(array($mStart . ' 00:00:00', $mEnd . ' 23:59:59'));
    $volumeDiario = $st->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}

// ---- Meses disponíveis para filtro ----
$mesesDisponiveis = array();
try {
    $st = $conn->query("SELECT DATE_FORMAT(data_criacao,'%Y-%m') AS mes FROM chamados GROUP BY mes ORDER BY mes DESC LIMIT 24");
    $mesesDisponiveis = $st->fetchAll(PDO::FETCH_COLUMN);
} catch (Throwable $e) {}
?>
<!DOCTYPE html>
<html lang="pt-BR" <?= app_user_theme_html_attrs() ?>>
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Relatórios — GLPI</title>

    <link rel="stylesheet" href="includes/css/fonts-local.css?v=<?= ver('includes/css/fonts-local.css') ?>">
    <link rel="stylesheet" href="includes/css/material-icons-local.css">
    <link rel="stylesheet" href="<?= css_min('includes/css/app.css') ?>">
    <link rel="stylesheet" href="includes/css/theme-dark.css" media="print" onload="this.media='all'" />
    <link rel="stylesheet" href="includes/css/custom-colors.css?v=<?= ver('includes/css/custom-colors.css') ?>">

    <script>
        window.CSRF_TOKEN = <?= json_encode($csrfToken) ?>;
        window.REL_DATA = {
            porSetor:    <?= json_encode($porSetor,   JSON_UNESCAPED_UNICODE) ?>,
            porTipo:     <?= json_encode($porTipo,    JSON_UNESCAPED_UNICODE) ?>,
            porTecnico:  <?= json_encode($porTecnico, JSON_UNESCAPED_UNICODE) ?>,
            volumeDiario:<?= json_encode($volumeDiario, JSON_UNESCAPED_UNICODE) ?>,
        };
        (function(){
            var t='light'; try{t=localStorage.getItem('glpi-theme')||'light';}catch(e){}
            document.documentElement.setAttribute('data-theme',t);
        })();
    </script>

    <style>
        .rel-page { padding: 24px 16px 60px; width: 100%; }

        /* ---- Filtro bar ---- */
        .rel-filter-bar {
            display: flex;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
            margin-bottom: 24px;
            background: var(--surface,#fff);
            border: 1px solid var(--border,#e5e7eb);
            border-radius: 12px;
            padding: 14px 18px;
        }
        .rel-filter-bar label { font-size: 12px; font-weight: 600; color: var(--text-secondary,#6b7280); }
        .rel-filter-bar select,
        .rel-filter-bar input[type=month] {
            padding: 6px 10px;
            border: 1px solid var(--border,#d1d5db);
            border-radius: 8px;
            font-size: 13px;
            background: var(--surface,#fff);
            color: var(--text-primary,#111);
        }
        .rel-filter-apply {
            padding: 7px 16px;
            background: var(--custom-gradient, linear-gradient(135deg,#10b981,#059669)) !important;
            color: #fff !important;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            font-size: 13px;
            font-weight: 600;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 5px;
            font-family: inherit;
            transition: opacity .15s;
        }
        .rel-filter-apply:hover { opacity: .88; }
        .rel-export-btns { margin-left: auto; display: flex; gap: 8px; }
        .rel-export-btn {
            padding: 7px 14px;
            border: 1.5px solid var(--border,#d1d5db);
            border-radius: 8px;
            background: var(--surface,#fff);
            cursor: pointer;
            font-size: 12px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 5px;
            color: var(--custom-primary, #10b981);
            text-decoration: none;
            transition: .15s;
            font-family: inherit;
        }
        .rel-export-btn:hover { background: var(--custom-primary,#10b981); color: #fff !important; border-color: transparent; }

        /* ---- KPIs ---- */
        .rel-kpi-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(170px, 1fr));
            gap: 14px;
            margin-bottom: 24px;
        }
        .rel-kpi {
            background: var(--surface,#fff);
            border: 1px solid var(--border,#e5e7eb);
            border-radius: 14px;
            padding: 18px 20px;
            display: flex;
            align-items: center;
            gap: 14px;
        }
        .rel-kpi-icon {
            width: 44px; height: 44px;
            border-radius: 11px;
            display: flex; align-items: center; justify-content: center;
            font-size: 22px; color: #fff;
        }
        .kc-blue   { background: var(--custom-gradient,linear-gradient(135deg,#10b981,#059669)); }
        .kc-amber  { background: linear-gradient(135deg,#f59e0b,#d97706); }
        .kc-green  { background: linear-gradient(135deg,#10b981,#059669); }
        .kc-red    { background: linear-gradient(135deg,#ef4444,#dc2626); }
        .kc-purple { background: linear-gradient(135deg,#8b5cf6,#6d28d9); }
        .kc-cyan   { background: linear-gradient(135deg,#06b6d4,#0e7490); }
        .rel-kpi-val   { font-size: 26px; font-weight: 700; color: var(--text-primary,#111827); line-height: 1; }
        .rel-kpi-label { font-size: 11px; color: var(--text-secondary,#6b7280); margin-top: 3px; }

        /* ---- Layout 2 colunas ---- */
        .rel-grid2 { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 20px; }
        .rel-grid3 { display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 20px; margin-bottom: 20px; }
        @media(max-width:1100px){ .rel-grid3{grid-template-columns:1fr 1fr;} }
        @media(max-width:750px) { .rel-grid2,.rel-grid3{grid-template-columns:1fr;} }

        /* ---- Card genérico ---- */
        .rel-card {
            background: var(--surface,#fff);
            border: 1px solid var(--border,#e5e7eb);
            border-radius: 14px;
            overflow: hidden;
        }
        .rel-card-head {
            padding: 13px 18px;
            border-bottom: 1px solid var(--border,#e5e7eb);
            background: var(--surface-2,#f9fafb);
            display: flex;
            align-items: center;
            gap: 8px;
            font-size: 14px;
            font-weight: 700;
            color: var(--text-primary,#111827);
        }
        .rel-card-head .material-icons { font-size: 18px; color: var(--custom-primary,#10b981); }

        /* ---- Tabelas ---- */
        .rel-table { width: 100%; border-collapse: collapse; font-size: 13px; }
        .rel-table th { padding: 9px 14px; text-align: left; font-weight: 700; background: var(--surface-2,#f9fafb); border-bottom: 1px solid var(--border,#e5e7eb); white-space: nowrap; }
        .rel-table td { padding: 9px 14px; border-bottom: 1px solid var(--border,#f3f4f6); }
        .rel-table tr:last-child td { border-bottom: none; }
        .rel-table tr:hover td { background: color-mix(in srgb, var(--custom-primary,#10b981) 5%, white); }
        [data-theme="dark"] .rel-table tr:hover td { background: rgba(255,255,255,.03); }

        /* ---- Bar chart canvas ---- */
        .rel-chart-wrap { padding: 16px 18px 10px; }
        canvas.rel-chart { width: 100%; height: 180px; display: block; }

        /* ---- Progress bar ---- */
        .rel-bar-wrap { padding: 4px 14px 4px 0; }
        .rel-bar { height: 7px; border-radius: 4px; background: var(--custom-gradient, linear-gradient(135deg,#10b981,#059669)); min-width: 4px; transition: width .4s; }

        /* ---- Print ---- */
        @media print {
            .sidebar, button, .rel-filter-bar, .page-header, .rel-export-btns { display: none !important; }
            main { margin: 0 !important; padding: 0 !important; }
            .rel-page { padding: 0; }
            .rel-card, .rel-kpi { break-inside: avoid; }
        }
    </style>
    <script src="includes/js/sidebar.js" defer></script>
</head>
<body>
<?php require_once 'includes/components/sidebar.php'; ?>

<main>
    <div class="page-header">
        <div class="page-header-content">
            <h1>Relatórios Gerenciais</h1>
            <p>Análise de chamados por período, setor, tipo e técnico</p>
        </div>
        <div class="page-header-actions">
            <a href="home.php" class="btn-back">
                <span class="material-icons">arrow_back</span>
                Voltar
            </a>
        </div>
    </div>

    <div class="rel-page" id="relPage">

        <!-- Filtro -->
        <form class="rel-filter-bar" method="get" action="">
            <label>Período</label>
            <input type="month" name="mes" value="<?= htmlspecialchars($filtroMes) ?>">

            <label style="margin-left:10px">Setor</label>
            <select name="setor">
                <option value="">Todos</option>
                <?php foreach ($porSetor as $s): ?>
                <option value="<?= htmlspecialchars($s['setor'],ENT_QUOTES) ?>"<?= $filtroSetor===$s['setor']?' selected':'' ?>>
                    <?= htmlspecialchars($s['setor']) ?>
                </option>
                <?php endforeach; ?>
            </select>

            <button type="submit" class="rel-filter-apply">
                <span class="material-icons" style="font-size:15px">filter_list</span>
                Filtrar
            </button>

            <div class="rel-export-btns">
                <a class="rel-export-btn" href="includes/api/admin/analytics_export.php?mes=<?= urlencode($filtroMes) ?>&chamado_setor=<?= urlencode($filtroSetor) ?>&csrf_token=<?= urlencode($csrfToken) ?>" title="Exportar CSV">
                    <span class="material-icons" style="font-size:15px">table_chart</span> CSV
                </a>
                <button class="rel-export-btn" id="btnExcelExport" type="button" title="Exportar Excel">
                    <span class="material-icons" style="font-size:15px">grid_on</span> Excel
                </button>
                <button class="rel-export-btn" onclick="window.print()" type="button" title="Imprimir / PDF">
                    <span class="material-icons" style="font-size:15px">print</span> PDF
                </button>
            </div>
        </form>

        <!-- KPIs -->
        <div class="rel-kpi-grid">
            <div class="rel-kpi">
                <div class="rel-kpi-icon kc-blue"><span class="material-icons">confirmation_number</span></div>
                <div><div class="rel-kpi-val"><?= $kpis['total'] ?></div><div class="rel-kpi-label">Total de chamados</div></div>
            </div>
            <div class="rel-kpi">
                <div class="rel-kpi-icon kc-amber"><span class="material-icons">pending</span></div>
                <div><div class="rel-kpi-val"><?= $kpis['abertos'] ?></div><div class="rel-kpi-label">Em aberto</div></div>
            </div>
            <div class="rel-kpi">
                <div class="rel-kpi-icon kc-green"><span class="material-icons">check_circle</span></div>
                <div><div class="rel-kpi-val"><?= $kpis['resolvidos'] ?></div><div class="rel-kpi-label">Resolvidos</div></div>
            </div>
            <div class="rel-kpi">
                <div class="rel-kpi-icon kc-red"><span class="material-icons">cancel</span></div>
                <div><div class="rel-kpi-val"><?= $kpis['cancelados'] ?></div><div class="rel-kpi-label">Cancelados</div></div>
            </div>
            <div class="rel-kpi">
                <div class="rel-kpi-icon kc-cyan"><span class="material-icons">schedule</span></div>
                <div>
                    <div class="rel-kpi-val"><?= $kpis['tempo_medio_h'] !== null ? $kpis['tempo_medio_h'].'h' : '—' ?></div>
                    <div class="rel-kpi-label">Tempo médio resolução</div>
                </div>
            </div>
            <div class="rel-kpi">
                <div class="rel-kpi-icon kc-purple"><span class="material-icons">person_off</span></div>
                <div><div class="rel-kpi-val"><?= $kpis['sem_tecnico'] ?></div><div class="rel-kpi-label">Sem técnico</div></div>
            </div>
        </div>

        <!-- Gráfico volume diário (full width) -->
        <div class="rel-card" style="margin-bottom:20px;">
            <div class="rel-card-head">
                <span class="material-icons">bar_chart</span>
                Volume diário — <?= htmlspecialchars($filtroMes) ?>
            </div>
            <div class="rel-chart-wrap">
                <canvas id="chartDiario" class="rel-chart" style="height:160px"></canvas>
            </div>
        </div>

        <!-- Grade: Setor + Tipo -->
        <div class="rel-grid2">

            <!-- Por Setor -->
            <div class="rel-card">
                <div class="rel-card-head">
                    <span class="material-icons">apartment</span>
                    Por Setor
                </div>
                <table class="rel-table" id="tableSetor">
                    <thead><tr><th>Setor</th><th>Total</th><th>Resolvidos</th><th>Abertos</th><th style="width:120px">% Resolvidos</th></tr></thead>
                    <tbody>
                    <?php
                    $maxSetor = max(1, ...array_column($porSetor, 'total'));
                    foreach ($porSetor as $s):
                        $pct = $s['total'] > 0 ? round($s['resolvidos']/$s['total']*100) : 0;
                    ?>
                    <tr>
                        <td><?= htmlspecialchars($s['setor']) ?></td>
                        <td><strong><?= (int)$s['total'] ?></strong></td>
                        <td style="color:#10b981"><?= (int)$s['resolvidos'] ?></td>
                        <td style="color:#f59e0b"><?= (int)$s['abertos'] ?></td>
                        <td>
                            <div style="display:flex;align-items:center;gap:8px">
                                <div class="rel-bar-wrap" style="flex:1">
                                    <div class="rel-bar" style="width:<?= e($pct) ?>%"></div>
                                </div>
                                <span style="font-size:11px;color:#9ca3af;width:32px;text-align:right"><?= e($pct) ?>%</span>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- Por Tipo -->
            <div class="rel-card">
                <div class="rel-card-head">
                    <span class="material-icons">category</span>
                    Por Tipo de Chamado
                </div>
                <table class="rel-table" id="tableTipo">
                    <thead><tr><th>Tipo</th><th>Total</th><th>Resolvidos</th><th>Tempo médio</th></tr></thead>
                    <tbody>
                    <?php foreach ($porTipo as $t): ?>
                    <tr>
                        <td><?= htmlspecialchars($t['tipo']) ?></td>
                        <td><strong><?= (int)$t['total'] ?></strong></td>
                        <td style="color:#10b981"><?= (int)$t['resolvidos'] ?></td>
                        <td style="color:#6b7280"><?= $t['tempo_medio'] !== null ? round($t['tempo_medio'],1).'h' : '—' ?></td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Por Técnico (full) -->
        <div class="rel-card">
            <div class="rel-card-head">
                <span class="material-icons">support_agent</span>
                Desempenho por Técnico
            </div>
            <table class="rel-table" id="tableTecnico">
                <thead><tr><th>Técnico</th><th>Total atribuídos</th><th>Resolvidos</th><th>Em aberto</th><th>Tempo médio</th><th style="width:140px">Taxa resolução</th></tr></thead>
                <tbody>
                <?php foreach ($porTecnico as $t):
                    $pct = $t['total'] > 0 ? round($t['resolvidos']/$t['total']*100) : 0;
                ?>
                <tr>
                    <td><strong><?= htmlspecialchars($t['tecnico']) ?></strong></td>
                    <td><?= (int)$t['total'] ?></td>
                    <td style="color:#10b981"><?= (int)$t['resolvidos'] ?></td>
                    <td style="color:#f59e0b"><?= (int)$t['abertos'] ?></td>
                    <td style="color:#6b7280"><?= $t['tempo_medio'] !== null ? round($t['tempo_medio'],1).'h' : '—' ?></td>
                    <td>
                        <div style="display:flex;align-items:center;gap:8px">
                            <div class="rel-bar-wrap" style="flex:1">
                                <div class="rel-bar" style="width:<?= e($pct) ?>%"></div>
                            </div>
                            <span style="font-size:11px;color:#9ca3af;width:32px;text-align:right"><?= e($pct) ?>%</span>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

    </div><!-- /rel-page -->
</main>

<script>
(function(){
    // ---- Gráfico de barras (volume diário) — canvas puro, sem lib externa ----
    var data = window.REL_DATA.volumeDiario || [];
    var canvas = document.getElementById('chartDiario');
    if (!canvas || !data.length) return;

    var ctx = canvas.getContext('2d');
    var W = canvas.offsetWidth;
    var H = 160;
    canvas.width  = W;
    canvas.height = H;

    var maxVal = 0;
    data.forEach(function(d){ if(+d.total > maxVal) maxVal = +d.total; });
    maxVal = maxVal || 1;

    var barW   = Math.max(4, Math.floor((W - 40) / data.length) - 3);
    var padL   = 30;
    var padB   = 24;
    var chartH = H - padB - 10;

    // Y lines
    ctx.strokeStyle = getComputedStyle(document.documentElement).getPropertyValue('--border') || '#e5e7eb';
    ctx.lineWidth   = 1;
    for (var i = 0; i <= 4; i++) {
        var y = 10 + (chartH / 4) * i;
        ctx.beginPath();
        ctx.moveTo(padL, y);
        ctx.lineTo(W, y);
        ctx.stroke();
        ctx.fillStyle = '#9ca3af';
        ctx.font = '10px sans-serif';
        ctx.textAlign = 'right';
        ctx.fillText(Math.round(maxVal * (1 - i/4)), padL - 4, y + 3);
    }

    // Barras
    var accent = getComputedStyle(document.documentElement).getPropertyValue('--custom-primary') || '#2f86d3';
    data.forEach(function(d, i){
        var barH  = Math.round((+d.total / maxVal) * chartH);
        var x     = padL + i * (barW + 3);
        var y     = 10 + chartH - barH;

        ctx.fillStyle = accent;
        ctx.beginPath();
        ctx.roundRect ? ctx.roundRect(x, y, barW, barH, [3, 3, 0, 0]) : ctx.rect(x, y, barW, barH);
        ctx.fill();

        // Label dia (só a cada ~7)
        if (i % Math.max(1, Math.round(data.length / 10)) === 0) {
            ctx.fillStyle = '#9ca3af';
            ctx.font = '9px sans-serif';
            ctx.textAlign = 'center';
            ctx.fillText(d.dia.slice(8), x + barW/2, H - 8);
        }
    });

    // ---- Export Excel (HTML table trick) ----
    document.getElementById('btnExcelExport').addEventListener('click', function(){
        var tables = ['tableSetor','tableTipo','tableTecnico'];
        var html = '<html><head><meta charset="UTF-8"></head><body>';
        tables.forEach(function(id){
            var el = document.getElementById(id);
            if (el) html += el.outerHTML + '<br>';
        });
        html += '</body></html>';
        var blob = new Blob([html], {type:'application/vnd.ms-excel;charset=utf-8'});
        var url  = URL.createObjectURL(blob);
        var a    = document.createElement('a');
        a.href     = url;
        a.download = 'relatorio_' + new Date().toISOString().slice(0,10) + '.xls';
        a.click();
        URL.revokeObjectURL(url);
    });
})();
</script>
<script src="includes/js/toast.js"></script>
</body>
</html>
