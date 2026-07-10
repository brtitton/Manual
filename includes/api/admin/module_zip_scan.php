<?php
/**
 * Detecta IDs de accordion nos arquivos PHP do painel de Automação
 * e compara com o manifesto — retorna os não catalogados.
 */
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../classes/Permissions.php';

header('Content-Type: application/json; charset=utf-8');

security_require_login_redirect('../../../Index.php');
if (!Permissions::isAdmin()) {
    http_response_code(403);
    exit(json_encode(['success' => false, 'message' => 'Acesso negado.']));
}

// Arquivos PHP do painel para escanear
$root       = realpath(__DIR__ . '/../../..');
$scanFiles  = [
    'includes/partials/admin_automation_panel.php',
    'includes/partials/admin_contratos_envio_panel.php',
    'includes/partials/admin_webhook_manager_panel.php',
    'includes/partials/admin_module_zip_panel.php',
];

// Extrair IDs de <details id="..."> e data-automation-panel="..."
$encontrados = [];
foreach ($scanFiles as $rel) {
    $abs = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
    if (!is_file($abs)) continue;
    $html = file_get_contents($abs);

    // <details ... id="accordionXxx">
    preg_match_all('/<details[^>]+\bid=["\']([^"\']+)["\']/', $html, $m1);
    foreach ($m1[1] as $id) {
        $encontrados[$id] = ['fonte' => $rel, 'tipo' => 'details#id'];
    }

    // data-automation-panel="xxx"
    preg_match_all('/data-automation-panel=["\']([^"\']+)["\']/', $html, $m2);
    foreach ($m2[1] as $id) {
        $encontrados[$id] = ['fonte' => $rel, 'tipo' => 'automation-panel'];
    }
}

// Excluir IDs de painéis de aba (não são módulos individuais)
$excluir = ['overview','builder','connectors','integrations','ops','envio-lote','modulos'];
foreach ($excluir as $ex) unset($encontrados[$ex]);

// IDs já catalogados no manifesto
$manifestPath = $root . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'module_zip_manifest.json';
$manifest     = is_file($manifestPath) ? json_decode(file_get_contents($manifestPath), true) : [];
$catalogados  = array_column($manifest['modulos'] ?? [], 'id');

// Não catalogados
$naoCatalogados = [];
foreach ($encontrados as $id => $meta) {
    if (!in_array($id, $catalogados, true)) {
        $naoCatalogados[] = array_merge(['id' => $id], $meta);
    }
}

// Template de entrada para o editor
$templateNovo = [
    'id'       => '__novo_id__',
    'nome'     => '__Nome do Módulo__',
    'tab'      => '__tab__',
    'descricao'=> '__Descrição__',
    'arquivos' => [],
];

echo json_encode([
    'success'          => true,
    'total_encontrados' => count($encontrados),
    'total_catalogados' => count($catalogados),
    'nao_catalogados'  => $naoCatalogados,
    'template_novo'    => $templateNovo,
]);
