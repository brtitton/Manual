<?php
/**
 * Migração: organiza anexos da KB em subpastas por aplicação.
 * Move uploads/kb_attachments/<arquivo> -> uploads/kb_attachments/<app_slug>/<arquivo>
 * e atualiza kb_attachments.stored_name para "<app_slug>/<arquivo>".
 *
 * Idempotente: pula anexos cujo stored_name já contém "/" (já migrados).
 * Anexos sem aplicação resolvível ficam na raiz (sem alteração).
 *
 * Uso (dev e produção):  php database/migrations/20260614_kb_attachments_por_aplicacao.php
 * Em produção: faça BACKUP da pasta uploads/kb_attachments antes.
 */
require_once __DIR__ . '/../../includes/config/database.php';

$conn = (new Database())->getConnection();
$base = __DIR__ . '/../../uploads/kb_attachments/';

$rows = $conn->query('SELECT id, article_id, stored_name FROM kb_attachments')->fetchAll(PDO::FETCH_ASSOC);
$movidos = 0; $pulados = 0; $semApp = 0; $faltando = 0;

foreach ($rows as $a) {
    if (strpos($a['stored_name'], '/') !== false) { $pulados++; continue; }

    $st = $conn->prepare(
        'SELECT app.slug FROM kb_articles art
         JOIN kb_categories cat ON cat.id = art.category_id
         JOIN kb_applications app ON app.id = cat.application_id
         WHERE art.id = ? LIMIT 1'
    );
    $st->execute([$a['article_id']]);
    $slug = preg_replace('/[^a-z0-9-]/', '', strtolower((string)($st->fetchColumn() ?: '')));

    if ($slug === '') { $semApp++; continue; }

    $old = $base . $a['stored_name'];
    $dir = $base . $slug;
    $new = $dir . '/' . $a['stored_name'];

    if (!is_dir($dir)) { @mkdir($dir, 0775, true); }

    if (is_file($old) && @rename($old, $new)) {
        $conn->prepare('UPDATE kb_attachments SET stored_name = ? WHERE id = ?')
             ->execute([$slug . '/' . $a['stored_name'], $a['id']]);
        $movidos++;
    } else {
        $faltando++;
    }
}

echo "Anexos: " . count($rows) . " | movidos: $movidos | já migrados: $pulados | sem app: $semApp | arquivo faltando: $faltando" . PHP_EOL;
