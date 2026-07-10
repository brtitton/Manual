<?php
require_once __DIR__ . '/includes/security.php';
security_require_login_redirect('Index.php');
header('Content-Type: text/html; charset=UTF-8');

require_once __DIR__ . '/includes/config/database.php';
require_once __DIR__ . '/includes/environment.php';

$db = new Database();
$conn = $db->getConnection();

$userId = (int) ($_SESSION['user_id'] ?? 0);

$userNome  = 'Usuário';
$userEmail = 'Sem email';
$userCargo = 'Cargo';
$userNivel = 'usuario';
$userGrupo = 'Grupo';
$userFoto  = 'includes/logos/profile-img.png';
$userLogin = '-';

$totalChamados = 0;
$abertos = 0;
$fechados = 0;
$alta = 0;
$media = 0;
$baixa = 0;
$chamadosHoje = 0;
$tempoMedioAtendimentoHoras = 0;

$percentualFechados = 0;
$mediaFechadosPorDia = 0;

$tiposChamados = [];
$statusChamados = [];
$chamadosPorDia = [];
$labelsChamadosPorDia = [];
$valoresChamadosPorDia = [];
$chamadoSetorFiltro = trim((string)($_GET['chamado_setor'] ?? ''));
$chamadoTipoFiltro = trim((string)($_GET['chamado_tipo'] ?? ''));
$chamadoUsuarioFiltro = (int)($_GET['chamado_usuario'] ?? 0);
$chamadoSetoresFiltroOptions = [];
$chamadoTiposFiltroOptions = [];
$chamadoUsuariosFiltroOptions = [];
$chamadosPorSetorTipo = [];
$chamadosPorSetorTipoDisponivel = false;
$dashboardPerfil = 'usuario';
$comparativoMensal = [];
$tendenciaTiposRecorrentes = [];
$labelsComparativoMensal = [];
$valoresMensaisAbertos = [];
$valoresMensaisFechados = [];
$valoresMensaisTempoMedio = [];
$labelsTiposRecorrentes = [];
$valoresTiposRecorrentes = [];

$solucoesPorTecnico = [];
$solucoesPorTecnicoDisponivel = false;
$kbTipoFiltro = trim((string)($_GET['kb_tipo'] ?? ''));
$kbUsuarioFiltro = (int)($_GET['kb_usuario'] ?? 0);
$kbTiposFiltroOptions = [];
$kbUsuariosFiltroOptions = [];
$kbOportunidades = [];
$kbOportunidadesDisponivel = false;
$isAdminAnalytics = false;
$analyticsExtractionGroupLetter = 'X';
$analyticsAccordionGroupLetter = 'XC';
$canViewAnalyticsExtraction = false;
$canViewAnalyticsAccordions = false;

if ($conn && $userId > 0) {
    try {
        $stmtUser = $conn->prepare("
            SELECT nome, email, usuario, nivel, grupo, cargo, foto
            FROM usuarios
            WHERE id = :id
            LIMIT 1
        ");
        $stmtUser->bindValue(':id', $userId, PDO::PARAM_INT);
        $stmtUser->execute();

        $result = $stmtUser->fetch(PDO::FETCH_ASSOC);

        if ($result) {
            $userNome  = $result['nome'] ?? $userNome;
            $userEmail = $result['email'] ?? $userEmail;
            $userCargo = $result['cargo'] ?? $userCargo;
			$userGrupo = $result['grupo'] ?? $userGrupo;
            $userNivel = $result['nivel'] ?? $userNivel;
            $userFoto  = !empty($result['foto']) ? $result['foto'] : $userFoto;
            $userLogin = $result['usuario'] ?? $userLogin;
        }

        $analyticsLevel = Permissions::normalizeLevel($userNivel);
        $isAdminAnalytics = Permissions::isAdminLevel($userNivel);
        $canViewAnalyticsExtraction = $isAdminAnalytics || Permissions::groupHasToken($userGrupo, $analyticsExtractionGroupLetter);
        $canViewAnalyticsAccordions = $isAdminAnalytics || Permissions::groupHasToken($userGrupo, $analyticsAccordionGroupLetter);
        $isTecnicoAnalytics = Permissions::isTechnicianLevel($userNivel);
        $dashboardPerfil = $isAdminAnalytics ? 'admin' : ($isTecnicoAnalytics ? 'tecnico' : 'usuario');
        if (!$isAdminAnalytics) {
            $kbUsuarioFiltro = $userId;
            $chamadoUsuarioFiltro = $userId;
        }

        $ticketScopeSql = $isAdminAnalytics ? '' : ' AND c.usuario_id = :scope_user_id';
        $ticketScopeParams = $isAdminAnalytics ? [] : [':scope_user_id' => $userId];

        // Total de chamados
        $stmtTotal = $conn->prepare("
            SELECT COUNT(*) 
            FROM chamados c
            WHERE 1 = 1
            {$ticketScopeSql}
        ");
        $stmtTotal->execute($ticketScopeParams);
        $totalChamados = (int) $stmtTotal->fetchColumn();

        // Chamados abertos
        $stmtAbertos = $conn->prepare("
            SELECT COUNT(*)
            FROM chamados c
            WHERE UPPER(COALESCE(c.status, '')) IN ('ABERTO', 'AGUARDANDO', 'EM ANDAMENTO')
            {$ticketScopeSql}
        ");
        $stmtAbertos->execute($ticketScopeParams);
        $abertos = (int) $stmtAbertos->fetchColumn();

        // Chamados resolvidos
        $stmtFechados = $conn->prepare("
            SELECT COUNT(*)
            FROM chamados c
            WHERE UPPER(COALESCE(c.status, '')) = 'RESOLVIDO'
            {$ticketScopeSql}
        ");
        $stmtFechados->execute($ticketScopeParams);
        $fechados = (int) $stmtFechados->fetchColumn();

        // Percentual resolvido
        if ($totalChamados > 0) {
            $percentualFechados = round(($fechados / $totalChamados) * 100, 1);
        }

        // Chamados hoje
        $stmtHoje = $conn->prepare("
            SELECT COUNT(*)
            FROM chamados c
            WHERE DATE(c.data_criacao) = CURDATE()
            {$ticketScopeSql}
        ");
        $stmtHoje->execute($ticketScopeParams);
        $chamadosHoje = (int) $stmtHoje->fetchColumn();

        // Média de fechados por dia (últimos 30 dias, usando completed_at)
        $stmtMediaFechados = $conn->prepare("
            SELECT AVG(total_dia)
            FROM (
                SELECT DATE(c.completed_at) AS dia, COUNT(*) AS total_dia
                FROM chamados c
                WHERE c.completed_at IS NOT NULL
                  AND c.completed_at >= DATE_SUB(CURDATE(), INTERVAL 29 DAY)
                  {$ticketScopeSql}
                GROUP BY DATE(c.completed_at)
            ) AS dias_fechados
        ");
        $stmtMediaFechados->execute($ticketScopeParams);
        $mediaFechadosPorDia = (float) ($stmtMediaFechados->fetchColumn() ?? 0);

        $stmtTempoMedio = $conn->prepare("
            SELECT AVG(TIMESTAMPDIFF(HOUR, c.data_criacao, COALESCE(c.completed_at, c.data_atualizacao)))
            FROM chamados c
            WHERE c.data_criacao IS NOT NULL
              AND COALESCE(c.completed_at, c.data_atualizacao) IS NOT NULL
              AND UPPER(COALESCE(c.status, '')) IN ('FECHADO', 'RESOLVIDO', 'CLOSED')
              {$ticketScopeSql}
        ");
        $stmtTempoMedio->execute($ticketScopeParams);
        $tempoMedioAtendimentoHoras = (float)($stmtTempoMedio->fetchColumn() ?? 0);

        // Prioridades
        $stmtPrioridade = $conn->prepare("
            SELECT UPPER(COALESCE(c.prioridade, c.urgencia, 'SEM PRIORIDADE')) AS prioridade_nome, COUNT(*) AS total
            FROM chamados c
            WHERE 1 = 1
            {$ticketScopeSql}
            GROUP BY UPPER(COALESCE(c.prioridade, c.urgencia, 'SEM PRIORIDADE'))
        ");
        $stmtPrioridade->execute($ticketScopeParams);

        while ($row = $stmtPrioridade->fetch(PDO::FETCH_ASSOC)) {
            $prioridade = trim((string) ($row['prioridade_nome'] ?? ''));
            $total = (int) ($row['total'] ?? 0);

            if (in_array($prioridade, ['ALTA', 'HIGH'], true)) {
                $alta += $total;
            } elseif (in_array($prioridade, ['MEDIA', 'MÉDIA', 'MEDIUM'], true)) {
                $media += $total;
            } elseif (in_array($prioridade, ['BAIXA', 'LOW'], true)) {
                $baixa += $total;
            }
        }

        // Chamados por tipo
        $stmtTipos = $conn->prepare("
            SELECT
                COALESCE(tt.name, c.tipo_solicitacao, 'Sem tipo') AS nome,
                COUNT(*) AS total
            FROM chamados c
            LEFT JOIN ticket_types tt
                ON tt.id = c.ticket_type_id
            WHERE 1 = 1
            {$ticketScopeSql}
            GROUP BY COALESCE(tt.name, c.tipo_solicitacao, 'Sem tipo')
            ORDER BY total DESC, nome ASC
        ");
        $stmtTipos->execute($ticketScopeParams);
        $tiposChamados = $stmtTipos->fetchAll(PDO::FETCH_ASSOC);

        // Chamados por setor e tipo, usando o setor cadastrado no usuário solicitante.
        $stmtSetoresFiltro = $conn->prepare("
            SELECT DISTINCT COALESCE(NULLIF(TRIM(u.setor), ''), 'Sem setor') AS setor_nome
            FROM chamados c
            LEFT JOIN usuarios u
                ON u.id = c.usuario_id
            WHERE 1 = 1
            {$ticketScopeSql}
            ORDER BY setor_nome ASC
        ");
        $stmtSetoresFiltro->execute($ticketScopeParams);
        $chamadoSetoresFiltroOptions = $stmtSetoresFiltro->fetchAll(PDO::FETCH_COLUMN);

        $stmtTiposFiltroChamados = $conn->prepare("
            SELECT DISTINCT COALESCE(tt.name, c.tipo_solicitacao, 'Sem tipo') AS tipo_nome
            FROM chamados c
            LEFT JOIN ticket_types tt
                ON tt.id = c.ticket_type_id
            WHERE 1 = 1
            {$ticketScopeSql}
            ORDER BY tipo_nome ASC
        ");
        $stmtTiposFiltroChamados->execute($ticketScopeParams);
        $chamadoTiposFiltroOptions = $stmtTiposFiltroChamados->fetchAll(PDO::FETCH_COLUMN);

        $stmtUsuariosFiltroChamados = $conn->prepare("
            SELECT DISTINCT
                c.usuario_id AS id,
                COALESCE(u.nome, c.solicitante, 'Sem usuário') AS nome
            FROM chamados c
            LEFT JOIN usuarios u
                ON u.id = c.usuario_id
            WHERE 1 = 1
            {$ticketScopeSql}
            ORDER BY nome ASC
        ");
        $stmtUsuariosFiltroChamados->execute($ticketScopeParams);
        $chamadoUsuariosFiltroOptions = $stmtUsuariosFiltroChamados->fetchAll(PDO::FETCH_ASSOC);

        $setorTipoWhere = $ticketScopeSql;
        $setorTipoParams = $ticketScopeParams;

        if ($chamadoSetorFiltro !== '') {
            $setorTipoWhere .= " AND COALESCE(NULLIF(TRIM(u.setor), ''), 'Sem setor') = :chamado_setor";
            $setorTipoParams[':chamado_setor'] = $chamadoSetorFiltro;
        }

        if ($chamadoTipoFiltro !== '') {
            $setorTipoWhere .= " AND COALESCE(tt.name, c.tipo_solicitacao, 'Sem tipo') = :chamado_tipo";
            $setorTipoParams[':chamado_tipo'] = $chamadoTipoFiltro;
        }

        if ($isAdminAnalytics && $chamadoUsuarioFiltro > 0) {
            $setorTipoWhere .= " AND c.usuario_id = :chamado_usuario";
            $setorTipoParams[':chamado_usuario'] = $chamadoUsuarioFiltro;
        }

        $stmtSetorTipo = $conn->prepare("
            SELECT
                COALESCE(NULLIF(TRIM(u.setor), ''), 'Sem setor') AS setor_nome,
                COALESCE(tt.name, c.tipo_solicitacao, 'Sem tipo') AS tipo_nome,
                COUNT(*) AS total_chamados,
                SUM(CASE WHEN UPPER(COALESCE(c.status, '')) IN ('ABERTO', 'ATENDIMENTO', 'EM ATENDIMENTO', 'EM ANDAMENTO', 'AGUARDANDO', 'AGENDADO') THEN 1 ELSE 0 END) AS total_abertos,
                SUM(CASE WHEN UPPER(COALESCE(c.status, '')) IN ('FECHADO', 'RESOLVIDO', 'CLOSED') THEN 1 ELSE 0 END) AS total_resolvidos,
                MAX(c.data_criacao) AS ultima_abertura
            FROM chamados c
            LEFT JOIN usuarios u
                ON u.id = c.usuario_id
            LEFT JOIN ticket_types tt
                ON tt.id = c.ticket_type_id
            WHERE 1 = 1
            {$setorTipoWhere}
            GROUP BY
                COALESCE(NULLIF(TRIM(u.setor), ''), 'Sem setor'),
                COALESCE(tt.name, c.tipo_solicitacao, 'Sem tipo')
            ORDER BY total_chamados DESC, setor_nome ASC, tipo_nome ASC
            LIMIT 30
        ");
        $stmtSetorTipo->execute($setorTipoParams);
        $chamadosPorSetorTipo = $stmtSetorTipo->fetchAll(PDO::FETCH_ASSOC);
        $chamadosPorSetorTipoDisponivel = !empty($chamadosPorSetorTipo);

        // Chamados por status
        $stmtStatus = $conn->prepare("
            SELECT
                UPPER(COALESCE(c.status, 'SEM STATUS')) AS nome,
                COUNT(*) AS total
            FROM chamados c
            WHERE 1 = 1
            {$ticketScopeSql}
            GROUP BY UPPER(COALESCE(c.status, 'SEM STATUS'))
            ORDER BY total DESC, nome ASC
        ");
        $stmtStatus->execute($ticketScopeParams);
        $statusChamados = $stmtStatus->fetchAll(PDO::FETCH_ASSOC);

        // Chamados fechados por dia (últimos 30 dias, usando completed_at)
        $stmtPorDia = $conn->prepare("
            SELECT
                DATE(c.completed_at) AS dia,
                COUNT(*) AS total
            FROM chamados c
            WHERE c.completed_at IS NOT NULL
              AND c.completed_at >= DATE_SUB(CURDATE(), INTERVAL 29 DAY)
              {$ticketScopeSql}
            GROUP BY DATE(c.completed_at)
            ORDER BY DATE(c.completed_at) ASC
        ");
        $stmtPorDia->execute($ticketScopeParams);
        $chamadosPorDia = $stmtPorDia->fetchAll(PDO::FETCH_ASSOC);

        foreach ($chamadosPorDia as $item) {
            $dia = $item['dia'] ?? null;
            $total = (int)($item['total'] ?? 0);

            if ($dia) {
                $labelsChamadosPorDia[] = date('d/m', strtotime($dia));
                $valoresChamadosPorDia[] = $total;
            }
        }

        $stmtComparativoMensal = $conn->prepare("
            SELECT
                DATE_FORMAT(c.data_criacao, '%Y-%m') AS mes,
                COUNT(*) AS abertos,
                SUM(CASE WHEN UPPER(COALESCE(c.status, '')) IN ('FECHADO', 'RESOLVIDO', 'CLOSED') THEN 1 ELSE 0 END) AS fechados,
                AVG(CASE
                    WHEN UPPER(COALESCE(c.status, '')) IN ('FECHADO', 'RESOLVIDO', 'CLOSED')
                     AND COALESCE(c.completed_at, c.data_atualizacao) IS NOT NULL
                    THEN TIMESTAMPDIFF(HOUR, c.data_criacao, COALESCE(c.completed_at, c.data_atualizacao))
                    ELSE NULL
                END) AS tempo_medio_horas
            FROM chamados c
            WHERE c.data_criacao >= DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL 5 MONTH), '%Y-%m-01')
              {$ticketScopeSql}
            GROUP BY DATE_FORMAT(c.data_criacao, '%Y-%m')
            ORDER BY mes ASC
        ");
        $stmtComparativoMensal->execute($ticketScopeParams);
        $comparativoMensal = $stmtComparativoMensal->fetchAll(PDO::FETCH_ASSOC);

        foreach ($comparativoMensal as $item) {
            $mes = (string)($item['mes'] ?? '');
            $labelsComparativoMensal[] = $mes ? date('m/Y', strtotime($mes . '-01')) : '-';
            $valoresMensaisAbertos[] = (int)($item['abertos'] ?? 0);
            $valoresMensaisFechados[] = (int)($item['fechados'] ?? 0);
            $valoresMensaisTempoMedio[] = round((float)($item['tempo_medio_horas'] ?? 0), 1);
        }

        $stmtTiposTrend = $conn->prepare("
            SELECT
                COALESCE(tt.name, c.tipo_solicitacao, 'Sem tipo') AS tipo_nome,
                COUNT(*) AS total
            FROM chamados c
            LEFT JOIN ticket_types tt
                ON tt.id = c.ticket_type_id
            WHERE c.data_criacao >= DATE_SUB(CURDATE(), INTERVAL 90 DAY)
              {$ticketScopeSql}
            GROUP BY COALESCE(tt.name, c.tipo_solicitacao, 'Sem tipo')
            ORDER BY total DESC, tipo_nome ASC
            LIMIT 8
        ");
        $stmtTiposTrend->execute($ticketScopeParams);
        $tendenciaTiposRecorrentes = $stmtTiposTrend->fetchAll(PDO::FETCH_ASSOC);

        foreach ($tendenciaTiposRecorrentes as $item) {
            $labelsTiposRecorrentes[] = (string)($item['tipo_nome'] ?? 'Sem tipo');
            $valoresTiposRecorrentes[] = (int)($item['total'] ?? 0);
        }

        // Tipos solucionados por técnico / admin
        $stmtTecnicosTipos = $conn->prepare("
            SELECT
                u.id AS usuario_id,
                u.nome AS usuario_nome,
                u.nivel AS usuario_nivel,
                COALESCE(tt.name, c.tipo_solicitacao, 'Sem tipo') AS tipo_nome,
                COUNT(*) AS total_resolvidos
            FROM chamados c
            INNER JOIN usuarios u
                ON u.id = c.atendente_id
            LEFT JOIN ticket_types tt
                ON tt.id = c.ticket_type_id
            WHERE c.atendente_id IS NOT NULL
              AND c.atendente_id > 0
              AND c.completed_at IS NOT NULL
              AND UPPER(COALESCE(c.status, '')) = 'RESOLVIDO'
              {$ticketScopeSql}
              AND (
                LOWER(COALESCE(u.nivel, '')) IN ('admin', 'técnico', 'tecnico')
                OR LOWER(REPLACE(COALESCE(u.cargo, ''), '.', '')) IN ('admin', 'ti', 'técnico', 'tecnico')
            )
            GROUP BY
                u.id,
                u.nome,
                u.nivel,
                COALESCE(tt.name, c.tipo_solicitacao, 'Sem tipo')
            ORDER BY
                u.nome ASC,
                total_resolvidos DESC,
                tipo_nome ASC
        ");

        $stmtTecnicosTipos->execute($ticketScopeParams);
        $dadosTecnicosTipos = $stmtTecnicosTipos->fetchAll(PDO::FETCH_ASSOC);

        foreach ($dadosTecnicosTipos as $item) {
            $usuarioId = (int)($item['usuario_id'] ?? 0);
            if ($usuarioId <= 0) {
                continue;
            }

            if (!isset($solucoesPorTecnico[$usuarioId])) {
                $solucoesPorTecnico[$usuarioId] = [
                    'usuario_id' => $usuarioId,
                    'usuario_nome' => $item['usuario_nome'] ?? 'Sem nome',
                    'usuario_nivel' => $item['usuario_nivel'] ?? 'Técnico',
                    'tipos' => []
                ];
            }

            $solucoesPorTecnico[$usuarioId]['tipos'][] = [
                'tipo_nome' => $item['tipo_nome'] ?? 'Sem tipo',
                'total_resolvidos' => (int)($item['total_resolvidos'] ?? 0)
            ];
        }

        if (!empty($solucoesPorTecnico)) {
            $solucoesPorTecnicoDisponivel = true;
        }

        // Oportunidades para Gestão do Conhecimento
        $stmtKbTipos = $conn->prepare("
            SELECT DISTINCT COALESCE(tt.name, c.tipo_solicitacao, 'Sem tipo') AS nome
            FROM chamados c
            LEFT JOIN ticket_types tt
                ON tt.id = c.ticket_type_id
            WHERE 1 = 1
            {$ticketScopeSql}
            ORDER BY nome ASC
        ");
        $stmtKbTipos->execute($ticketScopeParams);
        $kbTiposFiltroOptions = $stmtKbTipos->fetchAll(PDO::FETCH_COLUMN);

        $stmtKbUsuarios = $conn->prepare("
            SELECT DISTINCT
                c.usuario_id AS id,
                COALESCE(u.nome, c.solicitante, 'Sem usuário') AS nome
            FROM chamados c
            LEFT JOIN usuarios u
                ON u.id = c.usuario_id
            WHERE 1 = 1
            {$ticketScopeSql}
            ORDER BY nome ASC
        ");
        $stmtKbUsuarios->execute($ticketScopeParams);
        $kbUsuariosFiltroOptions = $stmtKbUsuarios->fetchAll(PDO::FETCH_ASSOC);

        $kbWhere = $ticketScopeSql;
        $kbParams = $ticketScopeParams;

        if ($kbTipoFiltro !== '') {
            $kbWhere .= " AND COALESCE(tt.name, c.tipo_solicitacao, 'Sem tipo') = :kb_tipo";
            $kbParams[':kb_tipo'] = $kbTipoFiltro;
        }

        if ($kbUsuarioFiltro > 0) {
            $kbWhere .= " AND c.usuario_id = :kb_usuario";
            $kbParams[':kb_usuario'] = $kbUsuarioFiltro;
        }

        $stmtKbOportunidades = $conn->prepare("
            SELECT
                COALESCE(tt.name, c.tipo_solicitacao, 'Sem tipo') AS tipo_nome,
                c.usuario_id,
                COALESCE(u.nome, c.solicitante, 'Sem usuário') AS usuario_nome,
                COALESCE(u.email, c.email, '') AS usuario_email,
                COUNT(*) AS total_chamados,
                SUM(CASE WHEN UPPER(COALESCE(c.status, '')) IN ('ABERTO', 'ATENDIMENTO', 'EM ATENDIMENTO', 'AGUARDANDO', 'AGENDADO') THEN 1 ELSE 0 END) AS total_abertos,
                SUM(CASE WHEN UPPER(COALESCE(c.status, '')) IN ('FECHADO', 'RESOLVIDO', 'CLOSED') THEN 1 ELSE 0 END) AS total_fechados,
                MAX(c.data_criacao) AS ultima_abertura,
                COALESCE(kb.total_artigos, 0) AS total_artigos_kb
            FROM chamados c
            LEFT JOIN usuarios u
                ON u.id = c.usuario_id
            LEFT JOIN ticket_types tt
                ON tt.id = c.ticket_type_id
            LEFT JOIN (
                SELECT
                    LOWER(TRIM(kc.name)) AS categoria_norm,
                    COUNT(*) AS total_artigos
                FROM kb_articles ka
                INNER JOIN kb_categories kc ON kc.id = ka.category_id
                WHERE ka.status = 'published'
                GROUP BY LOWER(TRIM(kc.name))
            ) kb
                ON kb.categoria_norm = LOWER(TRIM(COALESCE(tt.name, c.tipo_solicitacao, 'Sem tipo')))
            WHERE 1 = 1
            {$kbWhere}
            GROUP BY
                COALESCE(tt.name, c.tipo_solicitacao, 'Sem tipo'),
                c.usuario_id,
                COALESCE(u.nome, c.solicitante, 'Sem usuário'),
                COALESCE(u.email, c.email, ''),
                COALESCE(kb.total_artigos, 0)
            ORDER BY total_chamados DESC, ultima_abertura DESC
            LIMIT 20
        ");
        $stmtKbOportunidades->execute($kbParams);
        $kbOportunidades = $stmtKbOportunidades->fetchAll(PDO::FETCH_ASSOC);
        $kbOportunidadesDisponivel = !empty($kbOportunidades);

    } catch (Exception $e) {
        // Mantém os valores padrão em caso de erro
    }
}

$analyticsCountTipos = count($tiposChamados);
$analyticsCountStatus = count($statusChamados);
$analyticsCountSetorTipo = count($chamadosPorSetorTipo);
$analyticsCountKbOportunidades = count($kbOportunidades);
$analyticsCountSolucoes = count($solucoesPorTecnico);
$analyticsTotalTipo = array_sum(array_map(function ($item) {
    return (int)($item['total'] ?? 0);
}, $tiposChamados));
$analyticsTotalStatus = array_sum(array_map(function ($item) {
    return (int)($item['total'] ?? 0);
}, $statusChamados));
$analyticsTotalSetorTipo = array_sum(array_map(function ($item) {
    return (int)($item['total_chamados'] ?? 0);
}, $chamadosPorSetorTipo));
$analyticsTotalKbChamados = array_sum(array_map(function ($item) {
    return (int)($item['total_chamados'] ?? 0);
}, $kbOportunidades));
$analyticsTotalSolucoes = 0;
foreach ($solucoesPorTecnico as $tecnicoResumo) {
    foreach (($tecnicoResumo['tipos'] ?? []) as $tipoResumo) {
        $analyticsTotalSolucoes += (int)($tipoResumo['total_resolvidos'] ?? 0);
    }
}
?>
<!DOCTYPE html>
<html lang="pt-BR" <?= app_user_theme_html_attrs() ?>>
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Analytics - GLPI</title>

    <link rel="stylesheet" href="includes/css/fonts-local.css?v=<?= ver('includes/css/fonts-local.css') ?>" />
    <link rel="stylesheet" href="includes/css/material-icons-local.css" />
    <script src="includes/debug_console.php?page=analytic.php&v=20260509_debug"></script>
    <link rel="stylesheet" href="<?= css_min('includes/css/app.css') ?>" />
    <link rel="stylesheet" href="includes/css/theme-dark.css" media="print" onload="this.media='all'" />
    <script>
        (function() {
            if (document.documentElement.hasAttribute('data-theme')) return;
            var temaSalvo = 'light';
            try { temaSalvo = localStorage.getItem('glpi-theme') || 'light'; } catch (e) {}
            document.documentElement.setAttribute('data-theme', temaSalvo);
        })();
    </script>
<script src="includes/js/sidebar.js" defer></script>
</head>
<body class="<?= htmlspecialchars(function_exists('app_environment_body_class') ? app_environment_body_class() : '', ENT_QUOTES, 'UTF-8') ?>">

    <?php require_once 'includes/components/sidebar.php'; ?>

    <main class="analytics-page">
        <div class="page-header">
            <div class="page-header-content">
                <h1>
                    <span class="material-icons">insights</span>
                    Analytics
                </h1>
                <p class="page-header-subtitle"><?= $isAdminAnalytics ? 'Visão geral dos chamados do sistema' : 'Visão dos seus chamados e atendimentos no sistema' ?></p>
            </div>
            <div class="page-header-actions">
                <a href="home.php" class="page-header-back-btn">
                    <span class="material-icons">arrow_back</span>
                    Voltar
                </a>
            </div>
        </div>

        <section class="card analytics-profile-card">
            <div class="profile-dashboard-header">
                <div>
                    <span class="profile-badge"><?= htmlspecialchars(strtoupper($dashboardPerfil), ENT_QUOTES, 'UTF-8') ?></span>
                    <h2>Dashboard por perfil</h2>
                    <p>
                        <?php if ($dashboardPerfil === 'admin'): ?>
                            Visão ampla do ambiente, com filtros por usuário, setor e tipo de solicitação.
                        <?php elseif ($dashboardPerfil === 'tecnico'): ?>
                            Visão operacional focada nos chamados do seu escopo e produtividade de atendimento.
                        <?php else: ?>
                            Visão individual dos seus chamados, recorrência e evolução de atendimento.
                        <?php endif; ?>
                    </p>
                </div>
                <a class="btn-bi-primary" href="includes/api/admin/analytics_export.php?tipo=dashboard&chamado_setor=<?= urlencode($chamadoSetorFiltro) ?>&chamado_tipo=<?= urlencode($chamadoTipoFiltro) ?>&chamado_usuario=<?= (int)$chamadoUsuarioFiltro ?>">
                    <span class="material-icons">download</span>
                    Exportar dashboard
                </a>
            </div>
        </section>

        <section class="analytics-cards analytics-cards-top">
            <div class="card stat-card">
                <div class="stat-card-top">
                    <span class="material-icons">confirmation_number</span>
                    <h3>Total de Chamados</h3>
                </div>
                <p class="stat-number"><?= (int) $totalChamados ?></p>
            </div>

            <div class="card stat-card">
                <div class="stat-card-top">
                    <span class="material-icons">folder_open</span>
                    <h3>Chamados Abertos</h3>
                </div>
                <p class="stat-number"><?= (int) $abertos ?></p>
            </div>

            <div class="card stat-card">
                <div class="stat-card-top">
                    <span class="material-icons">task_alt</span>
                    <h3>% Resolvidos</h3>
                </div>
                <p class="stat-number"><?= number_format($percentualFechados, 1, ',', '.') ?>%</p>
            </div>

            <div class="card stat-card">
                <div class="stat-card-top">
                    <span class="material-icons">priority_high</span>
                    <h3>Alta Prioridade</h3>
                </div>
                <p class="stat-number"><?= (int) $alta ?></p>
            </div>

            <div class="card stat-card">
                <div class="stat-card-top">
                    <span class="material-icons">calendar_view_day</span>
                    <h3>Média Fechados/Dia</h3>
                </div>
                <p class="stat-number"><?= number_format($mediaFechadosPorDia, 1, ',', '.') ?></p>
            </div>

            <div class="card stat-card">
                <div class="stat-card-top">
                    <span class="material-icons">timer</span>
                    <h3>Tempo Médio</h3>
                </div>
                <p class="stat-number"><?= number_format($tempoMedioAtendimentoHoras, 1, ',', '.') ?>h</p>
            </div>
        </section>

        <section class="analytics-highlight-grid">
            <div class="card chart-card chart-card-large">
                <div class="card-header">
                    <span class="material-icons">monitoring</span>
                    <h3>Chamados Fechados por Dia</h3>
                </div>

                <div class="chart-placeholder">
                    <canvas id="chartChamadosPorDia"></canvas>
                </div>

                <?php if (empty($labelsChamadosPorDia)): ?>
                    <div class="empty-state">
                        <p>Nenhum dado encontrado para os últimos dias.</p>
                    </div>
                <?php endif; ?>
            </div>

            <div class="card">
                <div class="card-header">
                    <span class="material-icons">priority_high</span>
                    <h3>Chamados por Prioridade</h3>
                </div>

                <div class="simple-stats-list">
                    <div class="simple-stat-item">
                        <span>Alta</span>
                        <strong><?= (int) $alta ?></strong>
                    </div>
                    <div class="simple-stat-item">
                        <span>Média</span>
                        <strong><?= (int) $media ?></strong>
                    </div>
                    <div class="simple-stat-item">
                        <span>Baixa</span>
                        <strong><?= (int) $baixa ?></strong>
                    </div>
                </div>
            </div>
        </section>

        <section class="analytics-trends-grid">
            <div class="card chart-card">
                <div class="card-header">
                    <span class="material-icons">stacked_line_chart</span>
                    <h3>Comparativo Mensal</h3>
                </div>
                <div class="chart-placeholder chart-placeholder-compact">
                    <canvas id="chartComparativoMensal"></canvas>
                </div>
            </div>

            <div class="card chart-card">
                <div class="card-header">
                    <span class="material-icons">bar_chart</span>
                    <h3>Tipos mais recorrentes</h3>
                </div>
                <div class="chart-placeholder chart-placeholder-compact">
                    <canvas id="chartTiposRecorrentes"></canvas>
                </div>
            </div>
        </section>

        <?php if ($canViewAnalyticsAccordions): ?>
        <section class="analytics-grid">
            <div class="card analytics-accordion is-collapsed" data-analytics-accordion data-accordion-id="chamados-tipo">
                <button class="analytics-accordion-trigger" type="button" aria-expanded="false">
                    <span class="material-icons">category</span>
                    <span class="analytics-accordion-title">
                        <strong>Chamados por Tipo</strong>
                        <small>Distribuição dos chamados por tipo de solicitação.</small>
                    </span>
                    <span class="analytics-accordion-meta">
                        <strong><?= (int)$analyticsTotalTipo ?></strong>
                        <small><?= (int)$analyticsCountTipos ?> tipos</small>
                    </span>
                    <span class="material-icons analytics-accordion-chevron">expand_more</span>
                </button>

                <div class="analytics-accordion-content" hidden>
                    <div class="card-header">
                        <span class="material-icons">category</span>
                        <h3>Chamados por Tipo</h3>
                    </div>

                    <div class="table-list">
                        <?php if (!empty($tiposChamados)): ?>
                            <?php foreach ($tiposChamados as $tipo): ?>
                                <div class="table-row">
                                    <span><?= htmlspecialchars((string) ($tipo['nome'] ?? 'Sem tipo')) ?></span>
                                    <strong><?= (int) ($tipo['total'] ?? 0) ?></strong>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="empty-state">
                                <p>Nenhum dado encontrado.</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <div class="card analytics-accordion is-collapsed" data-analytics-accordion data-accordion-id="chamados-status">
                <button class="analytics-accordion-trigger" type="button" aria-expanded="false">
                    <span class="material-icons">pending_actions</span>
                    <span class="analytics-accordion-title">
                        <strong>Chamados por Status</strong>
                        <small>Distribuição dos chamados por situação atual.</small>
                    </span>
                    <span class="analytics-accordion-meta">
                        <strong><?= (int)$analyticsTotalStatus ?></strong>
                        <small><?= (int)$analyticsCountStatus ?> status</small>
                    </span>
                    <span class="material-icons analytics-accordion-chevron">expand_more</span>
                </button>

                <div class="analytics-accordion-content" hidden>
                    <div class="card-header">
                        <span class="material-icons">pending_actions</span>
                        <h3>Chamados por Status</h3>
                    </div>

                    <div class="table-list">
                        <?php if (!empty($statusChamados)): ?>
                            <?php foreach ($statusChamados as $status): ?>
                                <div class="table-row">
                                    <span><?= htmlspecialchars((string) ($status['nome'] ?? 'SEM STATUS')) ?></span>
                                    <strong><?= (int) ($status['total'] ?? 0) ?></strong>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="empty-state">
                                <p>Nenhum dado encontrado.</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </section>

        <section class="card sector-type-card analytics-accordion is-collapsed" data-analytics-accordion data-accordion-id="setor-tipo">
            <button class="analytics-accordion-trigger" type="button" aria-expanded="false">
                <span class="material-icons">corporate_fare</span>
                <span class="analytics-accordion-title">
                    <strong>Chamados por Setor e Tipo</strong>
                    <small>Classifique os chamados por setor, tipo e usuário.</small>
                </span>
                <span class="analytics-accordion-meta">
                    <strong><?= (int)$analyticsTotalSetorTipo ?></strong>
                    <small><?= (int)$analyticsCountSetorTipo ?> linhas</small>
                </span>
                <span class="material-icons analytics-accordion-chevron">expand_more</span>
            </button>

            <div class="analytics-accordion-content" hidden>
                <div class="sector-type-header">
                    <div class="card-header">
                        <span class="material-icons">corporate_fare</span>
                        <div>
                            <h3>Chamados por Setor e Tipo</h3>
                            <p>Classifique os chamados pelo setor do usuário solicitante e pelo tipo de solicitação.</p>
                        </div>
                    </div>

                    <form method="get" class="sector-type-filters">
                        <label>
                            Setor
                            <select name="chamado_setor">
                                <option value="">Todos os setores</option>
                                <?php foreach ($chamadoSetoresFiltroOptions as $setorFiltro): ?>
                                    <?php $setorFiltro = (string)$setorFiltro; ?>
                                    <option value="<?= htmlspecialchars($setorFiltro, ENT_QUOTES, 'UTF-8') ?>" <?= $chamadoSetorFiltro === $setorFiltro ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($setorFiltro, ENT_QUOTES, 'UTF-8') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </label>

                        <label>
                            Tipo de solicitação
                            <select name="chamado_tipo">
                                <option value="">Todos os tipos</option>
                                <?php foreach ($chamadoTiposFiltroOptions as $tipoFiltro): ?>
                                    <?php $tipoFiltro = (string)$tipoFiltro; ?>
                                    <option value="<?= htmlspecialchars($tipoFiltro, ENT_QUOTES, 'UTF-8') ?>" <?= $chamadoTipoFiltro === $tipoFiltro ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($tipoFiltro, ENT_QUOTES, 'UTF-8') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </label>

                        <label>
                            Usuário
                            <select name="chamado_usuario" <?= $isAdminAnalytics ? '' : 'disabled' ?>>
                                <?php if ($isAdminAnalytics): ?>
                                    <option value="0">Todos os usuários</option>
                                <?php endif; ?>
                                <?php foreach ($chamadoUsuariosFiltroOptions as $usuarioFiltro): ?>
                                    <?php
                                        $usuarioFiltroId = (int)($usuarioFiltro['id'] ?? 0);
                                        $usuarioFiltroNome = (string)($usuarioFiltro['nome'] ?? 'Sem usuário');
                                    ?>
                                    <option value="<?= $usuarioFiltroId ?>" <?= $chamadoUsuarioFiltro === $usuarioFiltroId ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($usuarioFiltroNome, ENT_QUOTES, 'UTF-8') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <?php if (!$isAdminAnalytics): ?>
                                <input type="hidden" name="chamado_usuario" value="<?= (int)$userId ?>">
                            <?php endif; ?>
                        </label>

                        <div class="sector-type-actions">
                            <button type="submit" class="btn-bi-primary">
                                <span class="material-icons">filter_alt</span>
                                Filtrar
                            </button>
                            <a href="analytic.php" class="btn-bi-secondary">
                                <span class="material-icons">filter_alt_off</span>
                                Limpar
                            </a>
                        </div>
                    </form>
                </div>

                <?php if ($chamadosPorSetorTipoDisponivel): ?>
                    <div class="sector-type-table">
                        <div class="sector-type-row sector-type-row-head">
                            <span>Setor</span>
                            <span>Tipo</span>
                            <span>Total</span>
                            <span>Abertos</span>
                            <span>Resolvidos</span>
                            <span>Último chamado</span>
                        </div>

                        <?php foreach ($chamadosPorSetorTipo as $item): ?>
                            <?php
                                $ultimaAberturaSetor = !empty($item['ultima_abertura'])
                                    ? date('d/m/Y H:i', strtotime((string)$item['ultima_abertura']))
                                    : '-';
                            ?>
                            <div class="sector-type-row">
                                <strong><?= htmlspecialchars((string)($item['setor_nome'] ?? 'Sem setor'), ENT_QUOTES, 'UTF-8') ?></strong>
                                <span><?= htmlspecialchars((string)($item['tipo_nome'] ?? 'Sem tipo'), ENT_QUOTES, 'UTF-8') ?></span>
                                <span class="sector-type-count"><?= (int)($item['total_chamados'] ?? 0) ?></span>
                                <span><?= (int)($item['total_abertos'] ?? 0) ?></span>
                                <span><?= (int)($item['total_resolvidos'] ?? 0) ?></span>
                                <span><?= htmlspecialchars($ultimaAberturaSetor, ENT_QUOTES, 'UTF-8') ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="empty-state">
                        <p>Nenhum chamado encontrado para os filtros selecionados.</p>
                    </div>
                <?php endif; ?>
            </div>
        </section>

        <section class="card kb-opportunities-card analytics-accordion is-collapsed" data-analytics-accordion data-accordion-id="kb-oportunidades">
            <button class="analytics-accordion-trigger" type="button" aria-expanded="false">
                <span class="material-icons">school</span>
                <span class="analytics-accordion-title">
                    <strong>Oportunidades para Gestão do Conhecimento</strong>
                    <small>Encontre chamados recorrentes que podem virar artigos.</small>
                </span>
                <span class="analytics-accordion-meta">
                    <strong><?= (int)$analyticsTotalKbChamados ?></strong>
                    <small><?= (int)$analyticsCountKbOportunidades ?> oportunidades</small>
                </span>
                <span class="material-icons analytics-accordion-chevron">expand_more</span>
            </button>

            <div class="analytics-accordion-content" hidden>
                <div class="kb-opportunities-header">
                    <div class="card-header">
                        <span class="material-icons">school</span>
                        <div>
                            <h3>Oportunidades para Gestão do Conhecimento</h3>
                            <p>Identifique chamados recorrentes por tipo de solicitação e usuário para criar ou melhorar artigos.</p>
                        </div>
                    </div>

                    <form method="get" class="kb-opportunities-filters">
                        <label>
                            Tipo de solicitação
                            <select name="kb_tipo">
                                <option value="">Todos os tipos</option>
                                <?php foreach ($kbTiposFiltroOptions as $tipoFiltro): ?>
                                    <?php $tipoFiltro = (string)$tipoFiltro; ?>
                                    <option value="<?= htmlspecialchars($tipoFiltro, ENT_QUOTES, 'UTF-8') ?>" <?= $kbTipoFiltro === $tipoFiltro ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($tipoFiltro, ENT_QUOTES, 'UTF-8') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </label>

                        <label>
                            Usuário
                            <select name="kb_usuario" <?= $isAdminAnalytics ? '' : 'disabled' ?>>
                                <?php if ($isAdminAnalytics): ?>
                                    <option value="0">Todos os usuários</option>
                                <?php endif; ?>
                                <?php foreach ($kbUsuariosFiltroOptions as $usuarioFiltro): ?>
                                    <?php
                                        $usuarioFiltroId = (int)($usuarioFiltro['id'] ?? 0);
                                        $usuarioFiltroNome = (string)($usuarioFiltro['nome'] ?? 'Sem usuário');
                                    ?>
                                    <option value="<?= $usuarioFiltroId ?>" <?= $kbUsuarioFiltro === $usuarioFiltroId ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($usuarioFiltroNome, ENT_QUOTES, 'UTF-8') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <?php if (!$isAdminAnalytics): ?>
                                <input type="hidden" name="kb_usuario" value="<?= (int)$userId ?>">
                            <?php endif; ?>
                        </label>

                        <div class="kb-opportunities-actions">
                            <button type="submit" class="btn-bi-primary">
                                <span class="material-icons">filter_alt</span>
                                Filtrar
                            </button>
                            <a href="analytic.php" class="btn-bi-secondary">
                                <span class="material-icons">filter_alt_off</span>
                                Limpar
                            </a>
                        </div>
                    </form>
                </div>

                <?php if ($kbOportunidadesDisponivel): ?>
                    <div class="kb-opportunities-grid">
                        <?php foreach ($kbOportunidades as $item): ?>
                            <?php
                                $totalChamadosKb = (int)($item['total_chamados'] ?? 0);
                                $totalArtigosKb = (int)($item['total_artigos_kb'] ?? 0);
                                $criticidadeKb = $totalArtigosKb === 0 ? 'Sem artigo' : 'Com artigo';
                                $criticidadeClasseKb = $totalArtigosKb === 0 ? 'kb-risk-high' : 'kb-risk-ok';
                                $ultimaAberturaKb = !empty($item['ultima_abertura'])
                                    ? date('d/m/Y H:i', strtotime((string)$item['ultima_abertura']))
                                    : '-';
                            ?>
                            <article class="kb-opportunity-item">
                                <div class="kb-opportunity-main">
                                    <span class="kb-opportunity-type">
                                        <?= htmlspecialchars((string)($item['tipo_nome'] ?? 'Sem tipo'), ENT_QUOTES, 'UTF-8') ?>
                                    </span>
                                    <strong><?= htmlspecialchars((string)($item['usuario_nome'] ?? 'Sem usuário'), ENT_QUOTES, 'UTF-8') ?></strong>
                                    <small><?= htmlspecialchars((string)($item['usuario_email'] ?? ''), ENT_QUOTES, 'UTF-8') ?></small>
                                </div>

                                <div class="kb-opportunity-metrics">
                                    <div>
                                        <span>Chamados</span>
                                        <strong><?= $totalChamadosKb ?></strong>
                                    </div>
                                    <div>
                                        <span>Abertos</span>
                                        <strong><?= (int)($item['total_abertos'] ?? 0) ?></strong>
                                    </div>
                                    <div>
                                        <span>Artigos KB</span>
                                        <strong><?= $totalArtigosKb ?></strong>
                                    </div>
                                </div>

                                <div class="kb-opportunity-footer">
                                    <span class="kb-risk-badge <?= $criticidadeClasseKb ?>"><?= $criticidadeKb ?></span>
                                    <span>Último chamado: <?= htmlspecialchars($ultimaAberturaKb, ENT_QUOTES, 'UTF-8') ?></span>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="empty-state">
                        <p>Nenhuma oportunidade encontrada para os filtros selecionados.</p>
                    </div>
                <?php endif; ?>
            </div>
        </section>

        <section class="analytics-tech-grid">
            <div class="card analytics-accordion is-collapsed" data-analytics-accordion data-accordion-id="tipos-solucionados">
                <button class="analytics-accordion-trigger" type="button" aria-expanded="false">
                    <span class="material-icons">engineering</span>
                    <span class="analytics-accordion-title">
                        <strong>Tipos solucionados</strong>
                        <small>Tipos resolvidos por técnico e administrador.</small>
                    </span>
                    <span class="analytics-accordion-meta">
                        <strong><?= (int)$analyticsTotalSolucoes ?></strong>
                        <small><?= (int)$analyticsCountSolucoes ?> técnicos</small>
                    </span>
                    <span class="material-icons analytics-accordion-chevron">expand_more</span>
                </button>

                <div class="analytics-accordion-content" hidden>
                    <div class="card-header">
                        <span class="material-icons">engineering</span>
                        <h3>Tipos solucionados por técnico / admin</h3>
                    </div>

                    <?php if ($solucoesPorTecnicoDisponivel): ?>
                        <div class="tech-solution-list">
                            <?php foreach ($solucoesPorTecnico as $tecnico): ?>
                                <div class="tech-solution-card">
                                    <div class="tech-solution-header">
                                        <div>
                                            <h4><?= htmlspecialchars($tecnico['usuario_nome']) ?></h4>
                                            <span><?= htmlspecialchars($tecnico['usuario_nivel']) ?></span>
                                        </div>
                                    </div>

                                    <div class="tech-solution-types">
                                        <?php foreach ($tecnico['tipos'] as $tipo): ?>
                                            <div class="tech-type-row">
                                                <span><?= htmlspecialchars($tipo['tipo_nome']) ?></span>
                                                <strong><?= (int)$tipo['total_resolvidos'] ?></strong>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <div class="empty-state">
                            <p>Nenhum dado de solução por técnico encontrado.</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </section>
        <?php endif; ?>
		<?php if ($canViewAnalyticsExtraction): ?>
			<section class="card analytics-extraction-card analytics-accordion is-collapsed" id="extracaoDados" data-analytics-accordion data-accordion-id="extracao-dados">
                <button class="analytics-accordion-trigger" type="button" aria-expanded="false">
                    <span class="material-icons">query_stats</span>
                    <span class="analytics-accordion-title">
                        <strong>Extração de Dados</strong>
                        <small>Consulte e exporte dados administrativos.</small>
                    </span>
                    <span class="analytics-accordion-meta">
                        <strong>Excel</strong>
                        <small>grupo <?= htmlspecialchars($analyticsExtractionGroupLetter, ENT_QUOTES, 'UTF-8') ?></small>
                    </span>
                    <span class="material-icons analytics-accordion-chevron">expand_more</span>
                </button>

                <div class="analytics-accordion-content" hidden>
				<div class="extraction-header">
					<div class="extraction-title">
						<span class="material-icons">query_stats</span>
						<div>
							<h3>Extração de Dados</h3>
							<p>Consulte tabelas administrativas por período, status e texto livre, com exportação para Excel.</p>
						</div>
					</div>

					<div class="extraction-actions">
						<button type="button" class="btn-bi-secondary" id="btnBiLimpar">
							<span class="material-icons">filter_alt_off</span>
							Limpar
						</button>
						<button type="button" class="btn-bi-primary" id="btnBiBuscar">
							<span class="material-icons">search</span>
							Buscar
						</button>
						<button type="button" class="btn-bi-success" id="btnBiExcel">
							<span class="material-icons">download</span>
							Excel
						</button>
					</div>
				</div>

				<div class="bi-filter-panel">
					<label>
						Base de dados
						<select id="biTabela"></select>
					</label>

					<label class="bi-field-wide">
						Busca
						<input type="text" id="biBusca" placeholder="ID, assunto, solicitante, e-mail ou motivo">
					</label>

					<label>
						Data inicial
						<input type="date" id="dataInicio">
					</label>

					<label>
						Data final
						<input type="date" id="dataFim">
					</label>

					<label>
						Status
						<select id="statusSelect"></select>
					</label>

					<label>
						Técnico
						<select id="tecnicoSelect"></select>
					</label>
				</div>

				<div class="bi-summary-bar">
					<div>
						<span>Registros</span>
						<strong id="biTotalRegistros">0</strong>
					</div>
					<div>
						<span>Período</span>
						<strong id="biPeriodoResumo">Todos</strong>
					</div>
					<div>
						<span>Última consulta</span>
						<strong id="biUltimaConsulta">-</strong>
					</div>
				</div>

				<div class="bi-tabela-container">
					<table id="biResultado" class="bi-tabela"></table>
					<div id="biEmptyState" class="bi-empty-state">
						<span class="material-icons">manage_search</span>
						<p>Use os filtros acima para consultar os dados.</p>
					</div>
				</div>
                </div>
			</section>
		<?php endif; ?>			

    </main>

    <script>
        const chamadosPorDiaLabels = <?= json_encode($labelsChamadosPorDia, JSON_UNESCAPED_UNICODE) ?>;
        const chamadosPorDiaValores = <?= json_encode($valoresChamadosPorDia, JSON_UNESCAPED_UNICODE) ?>;
        const comparativoMensalLabels = <?= json_encode($labelsComparativoMensal, JSON_UNESCAPED_UNICODE) ?>;
        const comparativoMensalAbertos = <?= json_encode($valoresMensaisAbertos, JSON_UNESCAPED_UNICODE) ?>;
        const comparativoMensalFechados = <?= json_encode($valoresMensaisFechados, JSON_UNESCAPED_UNICODE) ?>;
        const comparativoMensalTempoMedio = <?= json_encode($valoresMensaisTempoMedio, JSON_UNESCAPED_UNICODE) ?>;
        const tiposRecorrentesLabels = <?= json_encode($labelsTiposRecorrentes, JSON_UNESCAPED_UNICODE) ?>;
        const tiposRecorrentesValores = <?= json_encode($valoresTiposRecorrentes, JSON_UNESCAPED_UNICODE) ?>;
        const analyticsPerfil = <?= json_encode($dashboardPerfil, JSON_UNESCAPED_UNICODE) ?>;
        const analyticsCanViewExtraction = <?= $canViewAnalyticsExtraction ? 'true' : 'false' ?>;
        const analyticsCanViewAccordions = <?= $canViewAnalyticsAccordions ? 'true' : 'false' ?>;
    </script>
	<script src="includes/bi/bi.js?v=<?= ver('includes/bi/bi.js') ?>"></script>
	<script src="includes/js/chart.js?v=<?= ver('includes/js/chart.js') ?>"></script>
	<script src="includes/js/analytics.js?v=<?= ver('includes/js/analytics.js') ?>"></script>
    <script src="includes/js/custom-colors.js?v=<?= ver('includes/js/custom-colors.js') ?>"></script>
    <script src="includes/js/theme.js?v=<?= ver('includes/js/theme.js') ?>"></script>

</body>
</html>

















