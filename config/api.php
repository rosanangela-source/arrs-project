<?php
declare(strict_types=1);

/**
 * MODULE: Config (Cross-Cutting)
 * -----------------------------------------------------------------------
 * Global API bootstrap. Included by index.php (and directly by any
 * controller/test script that needs a standalone entry point).
 * -----------------------------------------------------------------------
 */

// --- Failure Reporting ---
// Registered first so that everything below (including bootstrap failures)
// is logged and answered with the standard JSON envelope.
require_once __DIR__ . '/../core/Response.php';
require_once __DIR__ . '/../core/ErrorHandler.php';

ErrorHandler::register();

// --- CORS Configuration ---
// Lock this down to your actual frontend origin once deployed.
header('Access-Control-Allow-Origin: http://localhost');
header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Access-Control-Allow-Credentials: true');
header('Content-Type: application/json; charset=utf-8');

// Preflight requests short-circuit here
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

// --- Secure Session Configuration ---
// Must run before session_start().
ini_set('session.cookie_httponly', '1');
ini_set('session.use_only_cookies', '1');
ini_set('session.cookie_samesite', 'Lax');
// Uncomment once the app is served over HTTPS:
// ini_set('session.cookie_secure', '1');

// A silent session_start() failure would make every authenticated request
// look like an anonymous one, so treat it as fatal.
if (session_status() === PHP_SESSION_NONE && !session_start()) {
    throw new RuntimeException('Unable to start the session.');
}

// --- Shared Dependencies ---
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/../core/Guard.php';
require_once __DIR__ . '/../core/Request.php';