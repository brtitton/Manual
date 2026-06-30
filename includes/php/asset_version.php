<?php
/**
 * Retorna versão baseada em filemtime — bust automático quando o arquivo muda.
 * Uso: href="<?= css_min('includes/css/app.css') ?>"
 */
function ver(string $path): string {
    $abs = rtrim($_SERVER['DOCUMENT_ROOT'] ?? '', '/\\') . '/' . ltrim($path, '/\\');
    // fallback: resolve relativo à raiz do projeto (GLPI em /glpi/)
    if (!file_exists($abs)) {
        $abs = __DIR__ . '/../../' . ltrim($path, '/\\');
    }
    return file_exists($abs) ? (string)filemtime($abs) : '0';
}
