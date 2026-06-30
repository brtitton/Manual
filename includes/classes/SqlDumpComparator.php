<?php
/**
 * SqlDumpComparator
 * Compara um dump SQL (dev) contra o banco de dados de produção (ao vivo).
 * Dev = referência desejada | Prod = estado atual
 */
class SqlDumpComparator {

    // ── Parser do dump ─────────────────────────────────────────────────────

    /**
     * Parseia um arquivo SQL dump e retorna a estrutura de tabelas.
     * Retorna: ['table_name' => ['columns' => ['col' => ['type','null','extra','default']]]]
     */
    public static function parseDump(string $filePath): array {
        $content = file_get_contents($filePath);
        if ($content === false) return [];

        // Remove comentários de bloco e de linha
        $content = preg_replace('/\/\*.*?\*\//s', '', $content);
        $content = preg_replace('/--[^\n]*/', '', $content);

        $tables = [];
        $pos    = 0;
        $len    = strlen($content);

        while ($pos < $len) {
            // Busca próximo CREATE TABLE
            if (!preg_match(
                '/CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`?(\w+)`?\s*\(/si',
                $content, $m, PREG_OFFSET_CAPTURE, $pos
            )) break;

            $tableName  = strtolower($m[1][0]);
            $parenOpen  = $m[0][1] + strlen($m[0][0]) - 1;

            // Encontra o parêntese de fechamento contando profundidade (suporta ENUM, funções)
            $depth = 0;
            $bodyEnd = $parenOpen;
            for ($i = $parenOpen; $i < $len; $i++) {
                $c = $content[$i];
                if ($c === '(') {
                    $depth++;
                } elseif ($c === ')') {
                    $depth--;
                    if ($depth === 0) { $bodyEnd = $i; break; }
                }
                // Pular strings para não contar parênteses dentro de aspas
                if ($c === "'" || $c === '"') {
                    $q = $c;
                    for ($i++; $i < $len; $i++) {
                        if ($content[$i] === '\\') { $i++; continue; }
                        if ($content[$i] === $q) break;
                    }
                }
            }

            $body = substr($content, $parenOpen + 1, $bodyEnd - $parenOpen - 1);
            $tables[$tableName] = self::parseTableBody($body);
            $pos = $bodyEnd + 1;
        }

        return $tables;
    }

    /** Parseia o corpo de um CREATE TABLE linha a linha (formato mysqldump). */
    private static function parseTableBody(string $body): array {
        $lines   = preg_split('/\r?\n/', $body);
        $columns = [];

        foreach ($lines as $line) {
            $line = trim(rtrim(trim($line), ','));
            if ($line === '') continue;

            // Ignora linhas de chave/índice/constraint (incluindo FULLTEXT e SPATIAL)
            if (preg_match('/^(PRIMARY\s+KEY|UNIQUE\s+(?:KEY|INDEX)|FULLTEXT\s+(?:KEY|INDEX)|SPATIAL\s+(?:KEY|INDEX)|KEY|INDEX|CONSTRAINT)\b/i', $line)) {
                continue;
            }

            // Coluna: `nome` tipo ...
            if (preg_match('/^`?(\w+)`?\s+(.*)/s', $line, $m)) {
                $colName = $m[1];
                $rest    = trim($m[2]);
                $type    = self::extractType($rest);
                $null    = stripos($rest, 'NOT NULL') === false;
                $extra   = stripos($rest, 'AUTO_INCREMENT') !== false ? 'AUTO_INCREMENT' : '';
                $default = null;
                if (preg_match("/DEFAULT\s+('(?:[^'\\\\]|\\\\.)*'|\S+)/i", $rest, $dm)) {
                    $default = trim($dm[1], "'");
                }

                $columns[$colName] = [
                    'type'    => self::normalizeType($type),
                    'null'    => $null,
                    'default' => $default,
                    'extra'   => strtoupper($extra),
                ];
            }
        }

        return ['columns' => $columns];
    }

    private static function extractType(string $str): string {
        // Captura tipo base + parâmetros (suporta ENUM com vírgulas via contagem de profundidade)
        $depth = 0; $type = ''; $i = 0; $len = strlen($str);
        for (; $i < $len; $i++) {
            $c = $str[$i];
            if ($c === '(') $depth++;
            elseif ($c === ')') { $depth--; $type .= $c; continue; }
            if ($depth === 0 && $c === ' ' && $type !== '') break;
            $type .= $c;
        }
        // Após fechar parênteses, captura modificadores UNSIGNED / ZEROFILL
        // Ex: int(10) unsigned → type='int(10)', então adiciona ' UNSIGNED'
        $rest = ltrim(substr($str, $i));
        if (preg_match('/^(UNSIGNED(?:\s+ZEROFILL)?|ZEROFILL)/i', $rest, $m)) {
            $type .= ' ' . strtoupper(trim($m[1]));
        }
        return $type;
    }

    private static function normalizeType(string $type): string {
        $t = strtoupper(trim($type));
        // Remove display widths de inteiros: INT(11) → INT
        $t = preg_replace('/\b(TINYINT|SMALLINT|MEDIUMINT|INT|BIGINT)\(\d+\)/i', '$1', $t);
        // Remove UNSIGNED/ZEROFILL para comparação
        // (mantemos pois podem ser relevantes)
        return $t;
    }

    // ── Schema do banco de produção ────────────────────────────────────────

    /**
     * Retorna o schema do banco de produção via INFORMATION_SCHEMA.
     * Formato idêntico ao parseDump.
     */
    public static function getProdSchema(PDO $pdo): array {
        $dbName = $pdo->query('SELECT DATABASE()')->fetchColumn();

        $stmt = $pdo->prepare('
            SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT, EXTRA
            FROM INFORMATION_SCHEMA.COLUMNS
            WHERE TABLE_SCHEMA = ?
            ORDER BY TABLE_NAME, ORDINAL_POSITION
        ');
        $stmt->execute([$dbName]);

        $tables = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $t = strtolower($row['TABLE_NAME']);
            if (!isset($tables[$t])) $tables[$t] = ['columns' => []];
            $tables[$t]['columns'][$row['COLUMN_NAME']] = [
                'type'    => self::normalizeType($row['COLUMN_TYPE']),
                'null'    => $row['IS_NULLABLE'] === 'YES',
                'default' => $row['COLUMN_DEFAULT'],
                'extra'   => strtoupper($row['EXTRA'] ?? ''),
            ];
        }

        return $tables;
    }

    // ── Comparação ─────────────────────────────────────────────────────────

    public static function compare(array $dev, array $prod): array {
        $all = array_unique(array_merge(array_keys($dev), array_keys($prod)));
        sort($all);

        $result = [];
        $counts = ['novo' => 0, 'removido' => 0, 'modificado' => 0, 'igual' => 0];

        foreach ($all as $table) {
            $inDev  = isset($dev[$table]);
            $inProd = isset($prod[$table]);

            if ($inDev && $inProd) {
                $diffs  = self::diffColumns(
                    $dev[$table]['columns']  ?? [],
                    $prod[$table]['columns'] ?? []
                );
                $status = empty($diffs) ? 'igual' : 'modificado';
            } elseif ($inDev) {
                $status = 'novo';
                $diffs  = [];
            } else {
                $status = 'removido';
                $diffs  = [];
            }

            $counts[$status]++;
            $result[] = [
                'name'      => $table,
                'status'    => $status,
                'dev_cols'  => $inDev  ? count($dev[$table]['columns']  ?? []) : null,
                'prod_cols' => $inProd ? count($prod[$table]['columns'] ?? []) : null,
                'diffs'     => $diffs,
            ];
        }

        return ['tables' => $result, 'counts' => $counts];
    }

    /** Retorna lista de diferenças de colunas entre dev e prod. */
    private static function diffColumns(array $devCols, array $prodCols): array {
        $diffs   = [];
        $allCols = array_unique(array_merge(array_keys($devCols), array_keys($prodCols)));

        foreach ($allCols as $col) {
            $inDev  = isset($devCols[$col]);
            $inProd = isset($prodCols[$col]);

            if (!$inDev) {
                $diffs[] = ['col' => $col, 'change' => 'removido',
                    'dev' => null, 'prod' => $prodCols[$col]['type']];
            } elseif (!$inProd) {
                $diffs[] = ['col' => $col, 'change' => 'novo',
                    'dev' => $devCols[$col]['type'], 'prod' => null];
            } elseif ($devCols[$col]['type'] !== $prodCols[$col]['type']) {
                $diffs[] = ['col' => $col, 'change' => 'tipo',
                    'dev' => $devCols[$col]['type'], 'prod' => $prodCols[$col]['type']];
            } elseif ((bool)$devCols[$col]['null'] !== (bool)$prodCols[$col]['null']) {
                $devNull  = $devCols[$col]['null']  ? 'NULL' : 'NOT NULL';
                $prodNull = $prodCols[$col]['null'] ? 'NULL' : 'NOT NULL';
                $diffs[] = ['col' => $col, 'change' => 'nullability',
                    'dev' => $devNull, 'prod' => $prodNull];
            }
        }

        return $diffs;
    }
}
