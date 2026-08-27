<?php
declare(strict_types=1);

/**
 * Main API Router & View Loader
 * -----------------------------------------------------------------------
 * Phase 3 adds the Requisition module while preserving the Modular Monolith
 * routing boundary: requests are dispatched to module-owned controllers.
 * -----------------------------------------------------------------------
 */

require_once __DIR__ . '/config/api.php';
require_once __DIR__ . '/modules/Identity/AuthController.php';
require_once __DIR__ . '/modules/Identity/UserDirectory.php';
require_once __DIR__ . '/modules/Clearance/ClearanceGateway.php';
require_once __DIR__ . '/modules/Requisition/DocumentController.php';

use Modules\Identity\AuthController;
use Modules\Requisition\DocumentController;

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?? '/';

// Strip local XAMPP project prefix.
$path = preg_replace('#^/arrs-project#', '', $path) ?? $path;

// Normalize trailing slash except for root.
if ($path !== '/') {
    $path = rtrim($path, '/');
}

/*
 * API routes.
 */
switch (true) {
    // ---------------- Identity Module ----------------
    case $path === '/api/auth/register' && $method === 'POST':
        (new AuthController())->register();
        break;

    case $path === '/api/auth/login' && $method === 'POST':
        (new AuthController())->login();
        break;

    case $path === '/api/auth/logout' && $method === 'POST':
        (new AuthController())->logout();
        break;

    case $path === '/api/auth/me' && $method === 'GET':
        (new AuthController())->me();
        break;

    // ---------------- Requisition Module ----------------
    case $path === '/api/requisitions' && $method === 'POST':
        (new DocumentController())->create();
        break;

    case $path === '/api/requisitions/mine' && $method === 'GET':
        (new DocumentController())->mine();
        break;

    case preg_match('#^/api/requisitions/(\d+)$#', $path, $matches) === 1
        && $method === 'GET':
        (new DocumentController())->show((int)$matches[1]);
        break;

    case $path === '/api/admin/requisitions' && $method === 'GET':
        (new DocumentController())->adminList();
        break;

    case preg_match('#^/api/admin/requisitions/(\d+)/status$#', $path, $matches) === 1
        && $method === 'PATCH':
        (new DocumentController())->updateStatus((int)$matches[1]);
        break;

    // ---------------- View Loader ----------------
    case $path === '/student/requisitions' && $method === 'GET':
        require __DIR__ . '/views/student/requisitions.html';
        exit;

    case $path === '/admin/requisitions' && $method === 'GET':
        require __DIR__ . '/views/admin/requisitions.html';
        exit;

    // ---------------- Fallback ----------------
    default:
        Response::error('Endpoint not found.', 404);
}
