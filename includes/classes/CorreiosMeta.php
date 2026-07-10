<?php
/**
 * CorreiosMeta — lê/salva metadados dos arquivos .txt de serviço dos Correios.
 * Metadados ficam em includes/correios/meta/<arquivo>.meta.json.
 */
class CorreiosMeta
{
    private static function metaDir(): string
    {
        $dir = __DIR__ . '/../correios/meta';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        return $dir;
    }

    private static function metaPath(string $arquivo): string
    {
        $base = pathinfo(basename($arquivo), PATHINFO_FILENAME);
        return self::metaDir() . '/' . preg_replace('/[^a-zA-Z0-9._\-]/', '_', $base) . '.meta.json';
    }

    public static function ler(string $arquivo): array
    {
        $path = self::metaPath($arquivo);
        if (!is_file($path)) {
            return ['modelo' => ''];
        }
        $json = @file_get_contents($path);
        if ($json === false) {
            return ['modelo' => ''];
        }
        $dados = json_decode($json, true);
        return is_array($dados) ? array_merge(['modelo' => ''], $dados) : ['modelo' => ''];
    }


    public static function salvar(string $arquivo, array $dados): bool
    {
        $path = self::metaPath($arquivo);
        $atuais = self::ler($arquivo);
        $novos = array_merge($atuais, $dados);
        return file_put_contents($path, json_encode($novos, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX) !== false;
    }

    /** Retorna a data/hora em que o boleto da linha foi gerado, ou null. */
    public static function registroGeradoEm(string $arquivo, int $linha): ?string
    {
        $meta = self::ler($arquivo);
        return $meta['gerados'][$linha] ?? null;
    }

    /** Marca o boleto da linha como gerado. */
    public static function marcarGerado(string $arquivo, int $linha): bool
    {
        $meta = self::ler($arquivo);
        $meta['gerados'] = $meta['gerados'] ?? [];
        $meta['gerados'][$linha] = date('Y-m-d H:i:s');
        return self::salvar($arquivo, $meta);
    }
}
