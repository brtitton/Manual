<?php
require_once __DIR__ . '/../../security.php';
security_require_developer_json();
header('Content-Type: application/json; charset=UTF-8');

$action = $_GET['action'] ?? 'compare';

// ── Download de SQL gerado ────────────────────────────────────────────────────
if ($action === 'download') {
    $csrfToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!security_validate_csrf($csrfToken)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Token CSRF inválido.']);
        exit;
    }

    $file = basename($_GET['file'] ?? '');
    if (!$file || !preg_match('/^db_migration_[\w]+\.sql$/', $file)) {
        http_response_code(400); echo json_encode(['success' => false, 'error' => 'Arquivo inválido']); exit;
    }
    $path = sys_get_temp_dir() . DIRECTORY_SEPARATOR . $file;
    if (!file_exists($path)) {
        http_response_code(404); echo json_encode(['success' => false, 'error' => 'Arquivo não encontrado']); exit;
    }
    header('Content-Type: application/sql');
    header('Content-Disposition: attachment; filename="' . $file . '"');
    header('Content-Length: ' . filesize($path));
    readfile($path);
    @unlink($path);
    exit;
}

// ── Compare ───────────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405); echo json_encode(['success' => false, 'error' => 'Método inválido']); exit;
}

security_validate_csrf($_POST['csrf_token'] ?? '');

// Recebe os dois arquivos
$roles = ['dev' => 'dump_dev', 'prod' => 'dump_prod'];
$contents = [];
foreach ($roles as $role => $field) {
    if (empty($_FILES[$field]['tmp_name']) || $_FILES[$field]['error'] !== UPLOAD_ERR_OK) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => "Arquivo '$role' não enviado ou com erro"]);
        exit;
    }
    $ext = strtolower(pathinfo($_FILES[$field]['name'], PATHINFO_EXTENSION));
    if ($ext !== 'sql') {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => "Arquivo '$role' deve ser .sql"]);
        exit;
    }
    $contents[$role] = file_get_contents($_FILES[$field]['tmp_name']);
    if ($contents[$role] === false || strlen($contents[$role]) < 100) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => "Arquivo '$role' está vazio ou ilegível"]);
        exit;
    }
}

try {
    $result = compareDumps($contents['dev'], $contents['prod']);
    $result['success'] = true;

    // Gera SQL de migração e salva temporariamente
    if (!empty($result['migration_sql'])) {
        $tmpFile = 'db_migration_' . date('Ymd_His') . '.sql';
        $tmpPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . $tmpFile;
        file_put_contents($tmpPath, $result['migration_sql']);
        $result['migration_file'] = $tmpFile;
        $result['migration_size'] = strlen($result['migration_sql']);
        // Remove o SQL do JSON (já está no arquivo)
        unset($result['migration_sql']);
    }

    echo json_encode($result, JSON_UNESCAPED_UNICODE);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}

// ─────────────────────────────────────────────────────────────────────────────
//  FUNÇÕES DE COMPARAÇÃO
// ─────────────────────────────────────────────────────────────────────────────

function extractTables($sql) {
    $tables = [];
    preg_match_all('/CREATE TABLE `(\w+)`\s*\((.*?)\)\s*ENGINE[^;]+;/s', $sql, $m);
    for ($i = 0; $i < count($m[1]); $i++) {
        $tables[$m[1][$i]] = $m[2][$i];
    }
    return $tables;
}

function parseCols($body) {
    $cols = [];
    foreach (explode("\n", $body) as $line) {
        $line = trim($line, " ,\t\r\n");
        if (preg_match('/^`(\w+)`\s+(.+)/', $line, $m)) {
            $cols[$m[1]] = trim($m[2]);
        }
    }
    return $cols;
}

function parseIndexes($body) {
    $indexes = [];
    foreach (explode("\n", $body) as $line) {
        $line = trim($line, " ,\t\r\n");
        // KEY, UNIQUE KEY, FULLTEXT KEY, PRIMARY KEY
        if (preg_match('/^((?:UNIQUE |FULLTEXT |PRIMARY )?KEY)\s+`?(\w+)`?\s*\((.+)\)/i', $line, $m)) {
            $indexes[$m[2]] = ['type' => strtoupper($m[1]), 'cols' => $m[3]];
        }
    }
    return $indexes;
}

function normType($s) {
    $s = preg_replace('/int\(\d+\)/', 'int', $s);
    $s = preg_replace('/\s*COLLATE \S+/', '', $s);
    $s = preg_replace('/\s*CHARACTER SET \S+/', '', $s);
    return trim($s);
}

function colDefinition($colDef) {
    return trim(preg_replace('/\s+/', ' ', (string)$colDef));
}

/** Extrai [charset, collate] (minúsculas) da definição, ou [null, null] se ausentes. */
function colCharsetCollate($def) {
    $cs = $co = null;
    if (preg_match('/CHARACTER SET\s+(\S+)/i', $def, $m)) $cs = strtolower($m[1]);
    if (preg_match('/COLLATE\s+(\S+)/i', $def, $m))       $co = strtolower($m[1]);
    return [$cs, $co];
}

function compareDumps($devSql, $prodSql) {
    $devT  = extractTables($devSql);
    $prodT = extractTables($prodSql);

    $newTables      = [];   // tabelas só no dev
    $missingTables  = [];   // tabelas só na prod (não no dev)
    $tableDiffs     = [];   // tabelas com diferenças de colunas
    $identical      = [];   // tabelas idênticas
    $migrationLines = [];

    // Detecta ambiente nos comentários do dump
    $devEnv  = detectEnv($devSql);
    $prodEnv = detectEnv($prodSql);

    // Tabelas novas (só no dev)
    foreach ($devT as $tname => $body) {
        if (!isset($prodT[$tname])) {
            $newTables[] = $tname;
        }
    }

    // Tabelas só na prod
    foreach ($prodT as $tname => $body) {
        if (!isset($devT[$tname])) {
            $missingTables[] = $tname;
        }
    }

    // Compara colunas de tabelas comuns
    foreach ($devT as $tname => $devBody) {
        if (!isset($prodT[$tname])) continue;

        $devCols  = parseCols($devBody);
        $prodCols = parseCols($prodT[$tname]);

        $onlyDev   = array_diff_key($devCols, $prodCols);   // novas colunas
        $onlyProd  = array_diff_key($prodCols, $devCols);   // colunas só na prod
        $changed   = [];

        foreach (array_intersect_key($devCols, $prodCols) as $col => $def) {
            // Mudança de tipo/NULL/DEFAULT/ENUM (normType ignora largura de exibição
            // e os tokens de charset/collate — tratados à parte abaixo).
            $typeChanged = normType($def) !== normType($prodCols[$col]);

            // Charset/Collate: só sinaliza quando AMBOS declaram explicitamente e
            // diferem (evita ruído de "explícito no dev x herdado do default na prod").
            [$devCs, $devCo]   = colCharsetCollate($def);
            [$prodCs, $prodCo] = colCharsetCollate($prodCols[$col]);
            $charsetChanged = ($devCs !== null && $prodCs !== null && $devCs !== $prodCs)
                           || ($devCo !== null && $prodCo !== null && $devCo !== $prodCo);

            if ($typeChanged || $charsetChanged) {
                $changed[$col] = ['dev' => $def, 'prod' => $prodCols[$col]];
            }
        }

        if ($onlyDev || $onlyProd || $changed) {
            $tableDiffs[$tname] = [
                'new_cols'     => $onlyDev,
                'missing_cols' => $onlyProd,
                'changed_cols' => $changed,
            ];

            // Gera linhas de migração
            if ($onlyDev) {
                $migrationLines[] = "-- ── Tabela: $tname — colunas novas ─────────────────────";
                foreach ($onlyDev as $col => $def) {
                    $migrationLines[] = "ALTER TABLE `$tname` ADD COLUMN IF NOT EXISTS `$col` " . colDefinition($def) . ";";
                }
            }
            if ($changed) {
                $migrationLines[] = "-- ── Tabela: $tname — colunas modificadas ───────────────";
                foreach ($changed as $col => $v) {
                    $migrationLines[] = "-- DEV : `$col` {$v['dev']}";
                    $migrationLines[] = "-- PROD: `$col` {$v['prod']}";
                    $migrationLines[] = "-- ALTER TABLE `$tname` MODIFY COLUMN `$col` " . colDefinition($v['dev']) . ";  -- revisar antes de executar";
                }
            }
            if ($migrationLines) $migrationLines[] = '';
        } else {
            $identical[] = $tname;
        }
    }

    // Gera CREATE TABLE para tabelas novas
    foreach ($newTables as $tname) {
        $migrationLines[] = "-- ── Tabela nova: $tname ─────────────────────────────────────";
        // Extrai CREATE TABLE completo do dev dump
        preg_match('/CREATE TABLE `' . preg_quote($tname, '/') . '`.*?ENGINE[^;]+;/s', $devSql, $ctm);
        if ($ctm) {
            $migrationLines[] = "DROP TABLE IF EXISTS `$tname`;";
            $migrationLines[] = $ctm[0];
        }
        $migrationLines[] = '';
    }

    $isIdentical = empty($newTables) && empty($tableDiffs);

    // Monta SQL completo
    $migrationSql = '';
    if (!$isIdentical && $migrationLines) {
        $header = implode("\n", [
            '-- ============================================================',
            '--  MIGRAÇÃO BANCO DEV → PRODUÇÃO',
            '--  Gerado em: ' . date('d/m/Y H:i:s'),
            '--  DEV : ' . $devEnv,
            '--  PROD: ' . $prodEnv,
            '--',
            '--  ATENÇÃO: revise cada linha antes de executar.',
            '--  Linhas com "-- revisar" precisam de validação manual.',
            '--  Nunca executa DROP ou DELETE automaticamente.',
            '-- ============================================================',
            '',
            'USE `cohab_chamados`;',
            'SET FOREIGN_KEY_CHECKS = 0;',
            '',
        ]);
        $footer = "\nSET FOREIGN_KEY_CHECKS = 1;\n\n-- Fim da migração\n";
        $migrationSql = $header . implode("\n", $migrationLines) . $footer;
    }

    return [
        'is_identical'   => $isIdentical,
        'dev_env'        => $devEnv,
        'prod_env'       => $prodEnv,
        'new_tables'     => $newTables,
        'missing_tables' => $missingTables,
        'table_diffs'    => $tableDiffs,
        'identical'      => $identical,
        'summary'        => [
            'total'          => count($devT),
            'identical'      => count($identical),
            'with_diffs'     => count($tableDiffs),
            'new_tables'     => count($newTables),
            'missing_tables' => count($missingTables),
        ],
        'migration_sql'  => $migrationSql ?: null,
    ];
}

function detectEnv($sql) {
    if (preg_match('/--\s*Ambiente:\s*(\S+)/i', $sql, $m)) return $m[1];
    if (preg_match('/--\s*Host:\s*(\S+)/i', $sql, $m)) return $m[1];
    return 'desconhecido';
}
