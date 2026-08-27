<?php
declare(strict_types=1);

/**
 * MODULE: Core (Cross-Cutting)
 * -----------------------------------------------------------------------
 * Reusable session/role gate. Requisition, Scheduling, and Clearance
 * controllers will call these at the top of every protected method
 * starting Phase 3+ - defined now so Phase 2's Auth module has a home
 * for it and later modules don't duplicate this logic.
 * -----------------------------------------------------------------------
 */
final class Guard
{
    public static function requireLogin(): void
    {
        if (!isset($_SESSION['user_id'])) {
            Response::error('Authentication required.', 401);
        }
    }

    public static function requireRole(string $role): void
    {
        self::requireLogin();

        if (($_SESSION['role'] ?? null) !== $role) {
            Response::error('Forbidden: insufficient privileges for this action.', 403);
        }
    }

    /** Convenience accessor for the currently authenticated user's id. */
    public static function currentUserId(): int
    {
        self::requireLogin();
        return (int)$_SESSION['user_id'];
    }
}