<?php

class Permissions
{
    private const DEVELOPER_LEVELS = ['desenvolvedor', 'developer', 'dev'];
    private const TECHNICAL_LEVELS = ['tecnico', 'técnico'];

    public static function normalizeLevel(?string $level): string
    {
        return strtolower(trim((string)$level));
    }

    public static function normalizeGroup(?string $group): string
    {
        return strtoupper(trim((string)$group));
    }

    public static function normalizeCargo(?string $cargo): string
    {
        $cargo = strtolower(trim((string)$cargo));
        return str_replace(['.', ' '], '', $cargo);
    }

    public static function currentUserId(): int
    {
        return (int)($_SESSION['user_id'] ?? 0);
    }

    public static function currentLevel(): string
    {
        return self::normalizeLevel($_SESSION['user_level'] ?? $_SESSION['user_nivel'] ?? $_SESSION['nivel'] ?? '');
    }

    public static function currentGroup(): string
    {
        return self::normalizeGroup($_SESSION['user_group'] ?? $_SESSION['grupo'] ?? '');
    }

    public static function currentCargo(): string
    {
        return self::normalizeCargo($_SESSION['user_cargo'] ?? $_SESSION['cargo'] ?? '');
    }

    public static function isLoggedIn(): bool
    {
        return isset($_SESSION['logged_in'], $_SESSION['user_id'])
            && $_SESSION['logged_in'] === true
            && self::currentUserId() > 0;
    }

    public static function isDeveloper(): bool
    {
        return self::isLoggedIn() && self::isDeveloperLevel(self::currentLevel());
    }

    public static function isAdmin(): bool
    {
        return self::isLoggedIn() && self::isAdminLevel(self::currentLevel());
    }

    public static function isTechnician(): bool
    {
        return self::isLoggedIn() && self::isTechnicianLevel(self::currentLevel());
    }

    public static function isDeveloperLevel(?string $level): bool
    {
        return in_array(self::normalizeLevel($level), self::DEVELOPER_LEVELS, true);
    }

    public static function isAdminLevel(?string $level): bool
    {
        $level = self::normalizeLevel($level);
        return $level === 'admin' || self::isDeveloperLevel($level);
    }

    public static function isTechnicianLevel(?string $level): bool
    {
        return in_array(self::normalizeLevel($level), self::TECHNICAL_LEVELS, true);
    }

    public static function isTechnicalCargo(?string $cargo): bool
    {
        return self::normalizeCargo($cargo) === 'ti';
    }

    public static function hasGroupToken(string $token): bool
    {
        $token = strtoupper(trim($token));
        return $token !== '' && strpos(self::currentGroup(), $token) !== false;
    }

    public static function groupHasToken(?string $group, string $token): bool
    {
        $token = strtoupper(trim($token));
        return $token !== '' && strpos(self::normalizeGroup($group), $token) !== false;
    }

    public static function canManageTickets(): bool
    {
        return self::isAdmin() || self::isTechnician() || self::isTechnicalCargo(self::currentCargo());
    }

    public static function canManageTicketsFor(?string $level, ?string $cargo = ''): bool
    {
        return self::isAdminLevel($level) || self::isTechnicianLevel($level) || self::isTechnicalCargo($cargo);
    }

    public static function canManageUsers(): bool
    {
        return self::isAdmin();
    }

    public static function canManageUsersFor(?string $level): bool
    {
        return self::isAdminLevel($level);
    }

    public static function canUseDeveloperTools(): bool
    {
        return self::isDeveloper();
    }

    public static function canManageAdminArea(): bool
    {
        return self::isAdmin();
    }

    public static function canManageTicketTypes(): bool
    {
        return self::isAdmin();
    }

    public static function canManageSla(): bool
    {
        return self::isAdmin();
    }

    public static function canManageScheduledTasks(): bool
    {
        return self::isAdmin();
    }

    public static function canViewAudit(): bool
    {
        return self::isAdmin();
    }

    public static function canManageAnnouncements(): bool
    {
        return self::isAdmin();
    }

    public static function canManageKnowledgeBase(): bool
    {
        // Dev e admin sempre; demais usuários precisam do token "G" no campo Grupo.
        return self::isAdmin() || self::hasGroupToken('G');
    }

    public static function canViewAnalytics(): bool
    {
        return self::isLoggedIn();
    }

    public static function canExtractAnalyticsData(): bool
    {
        return self::isAdmin() || self::hasGroupToken('X');
    }

    public static function canViewAnalyticsAccordions(): bool
    {
        return self::isAdmin() || self::hasGroupToken('XC');
    }

    public static function canManageDynamicForms(): bool
    {
        return self::isDeveloper();
    }

    public static function canManageSystemSettings(): bool
    {
        return self::isDeveloper();
    }

    public static function canRunServerCheck(): bool
    {
        return self::isDeveloper();
    }

    public static function canExportTechnicalData(): bool
    {
        return self::isDeveloper();
    }

    public static function canManageSystemUpdates(): bool
    {
        return self::isDeveloper();
    }

    public static function canOpenConfidentialTickets(): bool
    {
        return self::hasGroupToken('CS');
    }

    public static function canHandleConfidentialTickets(): bool
    {
        return self::hasGroupToken('CS');
    }

    public static function canUseAssetGridLookups(): bool
    {
        return self::isLoggedIn();
    }
}
