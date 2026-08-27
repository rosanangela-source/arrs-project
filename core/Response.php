<?php
declare(strict_types=1);

/**
 * MODULE: Core (Cross-Cutting)
 * -----------------------------------------------------------------------
 * Standardized JSON envelope for every REST endpoint in the system, so the
 * frontend (vanilla fetch API) can rely on one consistent shape:
 *
 *   { success: bool, message: string, data?: {...}, errors?: {...} }
 * -----------------------------------------------------------------------
 */
final class Response
{
    public static function json(array $payload, int $statusCode = 200): never
    {
        http_response_code($statusCode);
        echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        exit;
    }

    public static function success(string $message, array $data = [], int $statusCode = 200): never
    {
        self::json([
            'success' => true,
            'message' => $message,
            'data'    => $data,
        ], $statusCode);
    }

    public static function error(string $message, int $statusCode = 400, array $errors = []): never
    {
        self::json([
            'success' => false,
            'message' => $message,
            'errors'  => $errors,
        ], $statusCode);
    }
}