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
        try {
            $body = json_encode(
                $payload,
                JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
            );
        } catch (\JsonException $e) {
            // An unencodable payload (malformed UTF-8, recursion, NAN) would
            // otherwise be sent as an empty body under a success status.
            error_log('Response Encoding Error: ' . $e->getMessage());

            http_response_code(500);
            echo '{"success":false,"message":"Internal server error.","errors":{}}';
            exit;
        }

        http_response_code($statusCode);
        echo $body;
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