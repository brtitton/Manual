<?php
declare(strict_types=1);

final class AutomationStudioAccessControl
{
    public static function currentProfile(): string
    {
        $level = self::normalizeLevel((string)($_SESSION['user_level'] ?? $_SESSION['user_nivel'] ?? $_SESSION['nivel'] ?? 'usuario'));
        if (in_array($level, ['admin', 'administrador'], true)) { return 'admin'; }
        if (in_array($level, ['dev', 'developer', 'desenvolvedor'], true)) { return 'developer'; }
        if (in_array($level, ['tecnico', 'ti', 'suporte', 'atendente'], true)) { return 'technician'; }
        return 'viewer';
    }

    public static function matrix(): array
    {
        return [
            'admin' => [
                'label' => 'Administrador',
                'can_edit' => true,
                'can_publish' => true,
                'can_execute' => true,
                'can_view_logs' => true,
                'can_manage_credentials' => true,
                'can_rollback' => true,
            ],
            'developer' => [
                'label' => 'Desenvolvedor',
                'can_edit' => true,
                'can_publish' => true,
                'can_execute' => true,
                'can_view_logs' => true,
                'can_manage_credentials' => false,
                'can_rollback' => true,
            ],
            'technician' => [
                'label' => 'Tecnico',
                'can_edit' => false,
                'can_publish' => false,
                'can_execute' => true,
                'can_view_logs' => true,
                'can_manage_credentials' => false,
                'can_rollback' => false,
            ],
            'viewer' => [
                'label' => 'Leitura',
                'can_edit' => false,
                'can_publish' => false,
                'can_execute' => false,
                'can_view_logs' => false,
                'can_manage_credentials' => false,
                'can_rollback' => false,
            ],
        ];
    }

    public static function capabilities(?string $profile = null): array
    {
        $profile = $profile ?: self::currentProfile();
        $matrix = self::matrix();
        return $matrix[$profile] ?? $matrix['viewer'];
    }

    public static function can(string $capability, ?string $profile = null): bool
    {
        $caps = self::capabilities($profile);
        return !empty($caps[$capability]);
    }

    public static function assertCan(string $capability): void
    {
        if (!self::can($capability)) {
            throw new RuntimeException('Permissao insuficiente para esta acao da Automacao Studio.');
        }
    }

    private static function normalizeLevel(string $level): string
    {
        $level = strtolower(trim($level));
        $level = strtr($level, [
            'á' => 'a', 'à' => 'a', 'ã' => 'a', 'â' => 'a',
            'é' => 'e', 'ê' => 'e',
            'í' => 'i',
            'ó' => 'o', 'õ' => 'o', 'ô' => 'o',
            'ú' => 'u',
            'ç' => 'c',
        ]);
        return $level;
    }
}
