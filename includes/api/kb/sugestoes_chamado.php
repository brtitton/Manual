<?php
/**
 * Sugestões de KB para a abertura de chamado — versão KB v2 (kb_articles).
 * Substitui base_conhecimento/api/buscar_sugestoes.php + visualizar.php.
 *
 * Modos:
 *   ?tipo_id=<id>&motivo=<txt>  → JSON  {success, data:[{id,categoria,titulo,descricao,...}]}
 *   ?artigo_id=<id>             → HTML fragment do artigo (para o drawer)
 *
 * Mantém o MESMO contrato consumido por sugestoes_kb.js (lista JSON + view HTML),
 * para troca transparente. Sugere artigos cuja categoria (kb_categories.name) casa
 * com o nome do tipo de chamado (ticket_types.name) — equivalente ao legado.
 */
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../config/database.php';

$db   = new Database();
$conn = $db->getConnection();

$artigoId = filter_input(INPUT_GET, 'artigo_id', FILTER_VALIDATE_INT);

// ── MODO VIEW (fragmento HTML) ──────────────────────────────────────────────
if ($artigoId) {
    security_require_login_redirect('../../../Index.php');
    header('Content-Type: text/html; charset=UTF-8');

    $st = $conn->prepare("
        SELECT a.id, a.title, a.summary, a.content, a.published_at, a.updated_at,
               c.name AS categoria
        FROM kb_articles a
        LEFT JOIN kb_categories c ON c.id = a.category_id
        WHERE a.id = ? AND a.status = 'published'
        LIMIT 1
    ");
    $st->execute([$artigoId]);
    $row = $st->fetch(PDO::FETCH_ASSOC);

    if (!$row) {
        echo '<div style="padding:18px;color:#ef4444">Artigo não encontrado.</div>';
        exit;
    }

    $titulo    = (string)($row['title'] ?? 'Artigo');
    $descricao = trim((string)($row['summary'] ?? ''));
    $categoria = trim((string)($row['categoria'] ?? ''));
    $quando    = !empty($row['updated_at']) ? $row['updated_at'] : ($row['published_at'] ?? null);
    $dataFmt   = $quando ? date('d/m/Y H:i', strtotime((string)$quando)) : '-';

    // Anexos
    $ax = $conn->prepare("SELECT id, original_name, mime_type, file_size FROM kb_attachments WHERE article_id = ? ORDER BY id");
    $ax->execute([$artigoId]);
    $anexos = $ax->fetchAll(PDO::FETCH_ASSOC);

    // Helpers de tipo de anexo (preview inline igual ao legado)
    $anexoTipo = function ($mime, $nome) {
        $mime = strtolower((string)$mime);
        $ext  = strtolower(pathinfo((string)$nome, PATHINFO_EXTENSION));
        if (strpos($mime, 'pdf') !== false || $ext === 'pdf') return 'pdf';
        if (strpos($mime, 'image') !== false || in_array($ext, ['png','jpg','jpeg','webp','gif'], true)) return 'image';
        return 'other';
    };

    $h = htmlspecialchars($titulo, ENT_QUOTES, 'UTF-8');
    ?>
    <style>
    .kb-sg-card{background:#fff;border:1px solid #e5e7eb;border-radius:12px;overflow:hidden}
    .kb-sg-hero{padding:20px 24px;background:#f8fbff;border-bottom:1px solid #e5edf7}
    .kb-sg-meta{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:10px}
    .kb-sg-pill{display:inline-flex;align-items:center;gap:6px;min-height:26px;padding:0 10px;border-radius:999px;background:#fff;color:var(--custom-primary,#1e6ab0);border:1px solid var(--custom-primary-border,#dbeafe);font-size:12px;font-weight:800}
    .kb-sg-title{margin:0 0 6px;font-size:20px;line-height:1.25;color:#111827}
    .kb-sg-desc{margin:0;color:#667085;font-size:14px;line-height:1.5}
    .kb-sg-body{padding:22px 24px;color:#1f2937;font-size:15px;line-height:1.7}
    .kb-sg-body img{max-width:100%;height:auto;border-radius:10px}
    .kb-sg-anexos{margin:0 24px 22px;border:1px solid #e5eaf1;border-radius:12px;background:#f8fafc;overflow:hidden}
    .kb-sg-anexo-head{display:flex;align-items:center;gap:10px;padding:12px 14px;border-bottom:1px solid #eef2f7;background:#fff}
    .kb-sg-anexo-head a{margin-left:auto;color:#2f8ee5;font-weight:700;text-decoration:none;display:inline-flex;align-items:center;gap:6px}
    .kb-sg-anexo-prev{padding:14px}
    .kb-sg-anexo-prev iframe{width:100%;height:min(70vh,760px);min-height:560px;border:1px solid #d9e2ec;border-radius:10px;background:#fff;display:block}
    .kb-sg-anexo-prev img{width:100%;max-height:min(70vh,760px);object-fit:contain;border:1px solid #d9e2ec;border-radius:10px;background:#fff}
    .kb-sg-anexo-empty{padding:16px;color:#667085;text-align:center}
    html[data-theme="dark"] .kb-sg-card,html[data-theme="dark"] .kb-sg-anexos,html[data-theme="dark"] .kb-sg-anexo-head{background:#172033;border-color:#2b3a52}
    html[data-theme="dark"] .kb-sg-hero{background:#101827;border-color:#2b3a52}
    html[data-theme="dark"] .kb-sg-title,html[data-theme="dark"] .kb-sg-body{color:#e8eef7}
    html[data-theme="dark"] .kb-sg-desc{color:#cbd8ea}
    </style>
    <article class="kb-sg-card">
        <header class="kb-sg-hero">
            <div class="kb-sg-meta">
                <?php if ($categoria !== ''): ?>
                <span class="kb-sg-pill"><span class="material-symbols-outlined" style="font-size:16px">category</span><?= htmlspecialchars($categoria, ENT_QUOTES, 'UTF-8') ?></span>
                <?php endif; ?>
                <span class="kb-sg-pill"><span class="material-symbols-outlined" style="font-size:16px">schedule</span><?= htmlspecialchars($dataFmt, ENT_QUOTES, 'UTF-8') ?></span>
            </div>
            <h1 class="kb-sg-title"><?= $h ?></h1>
            <?php if ($descricao !== ''): ?><p class="kb-sg-desc"><?= htmlspecialchars($descricao, ENT_QUOTES, 'UTF-8') ?></p><?php endif; ?>
        </header>
        <div class="kb-sg-body"><?= app_purify_html($row['content']) ?></div>
        <?php foreach ($anexos as $an):
            $nome  = htmlspecialchars((string)$an['original_name'], ENT_QUOTES, 'UTF-8');
            $aid   = (int)$an['id'];
            $tam   = (int)$an['file_size'] > 0 ? number_format($an['file_size']/1024/1024, 2, ',', '.') . ' MB' : '';
            $tipo  = $anexoTipo($an['mime_type'], $an['original_name']);
            $url   = 'includes/api/kb/preview_anexo.php?id=' . $aid;
            $dlUrl = 'includes/api/kb/download_anexo.php?id=' . $aid;
        ?>
        <div class="kb-sg-anexos">
            <div class="kb-sg-anexo-head">
                <span class="material-symbols-outlined" style="color:#2f8ee5">attach_file</span>
                <div><strong><?= $nome ?></strong><?php if ($tam): ?> <small style="color:#94a3b8"><?= $tam ?></small><?php endif; ?></div>
                <a href="<?= htmlspecialchars($url, ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener"><span class="material-symbols-outlined" style="font-size:16px">open_in_new</span>Nova aba</a>
                <a href="<?= htmlspecialchars($dlUrl, ENT_QUOTES, 'UTF-8') ?>"><span class="material-symbols-outlined" style="font-size:16px">download</span>Baixar</a>
            </div>
            <div class="kb-sg-anexo-prev">
                <?php if ($tipo === 'pdf'): ?>
                    <iframe src="<?= htmlspecialchars($url, ENT_QUOTES, 'UTF-8') ?>" title="Pré-visualização do anexo"></iframe>
                <?php elseif ($tipo === 'image'): ?>
                    <a href="<?= htmlspecialchars($url, ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener"><img src="<?= htmlspecialchars($url, ENT_QUOTES, 'UTF-8') ?>" alt="<?= $nome ?>"></a>
                <?php else: ?>
                    <div class="kb-sg-anexo-empty">Este tipo de arquivo não tem pré-visualização. Use "Baixar".</div>
                <?php endif; ?>
            </div>
        </div>
        <?php endforeach; ?>
    </article>
    <?php
    exit;
}

// ── MODO LISTA (JSON) ───────────────────────────────────────────────────────
security_require_login_json();
header('Content-Type: application/json; charset=UTF-8');

try {
    $tipoId = (int)($_GET['tipo_id'] ?? 0);
    $motivo = trim((string)($_GET['motivo'] ?? ''));

    if ($tipoId <= 0) {
        echo json_encode(['success' => true, 'data' => []]);
        exit;
    }

    $sql = "
        SELECT
            a.id,
            c.name AS categoria,
            a.title AS titulo,
            a.summary AS descricao,
            a.published_at AS data_criacao,
            'ATIVO' AS status,
            CASE WHEN :motivo_busca <> '' AND (
                a.title LIKE :b1 OR a.summary LIKE :b2 OR a.content LIKE :b3
            ) THEN 1 ELSE 0 END AS relevancia
        FROM kb_articles a
        INNER JOIN kb_categories c ON c.id = a.category_id
        WHERE a.status = 'published'
          AND c.name = (SELECT name FROM ticket_types WHERE id = :tipo_id AND is_active = 1 LIMIT 1)
        ORDER BY relevancia DESC, a.published_at DESC
        LIMIT 10
    ";
    $stmt = $conn->prepare($sql);
    $stmt->execute([
        ':tipo_id'      => $tipoId,
        ':motivo_busca' => $motivo,
        ':b1'           => '%' . $motivo . '%',
        ':b2'           => '%' . $motivo . '%',
        ':b3'           => '%' . $motivo . '%',
    ]);

    echo json_encode(['success' => true, 'data' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);

} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
