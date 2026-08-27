<?php
declare(strict_types=1);

/**
 * MODULE: Core (Cross-Cutting)
 * -----------------------------------------------------------------------
 * Request body decoding shared by every module controller. A malformed
 * body is rejected explicitly instead of being coerced into an empty
 * array, which used to surface as misleading "field is required"
 * validation errors.
 * -----------------------------------------------------------------------
 */
final class Request
{
    /** @return array<string, mixed> */
    public static function jsonBody(): array
    {
        $raw = file_get_contents('php://input');

        if ($raw === false) {
            error_log('Request Body Error: unable to read php://input');
            Response::error('Unable to read the request body.', 400);
        }

        if (trim($raw) === '') {
            return [];
        }

        try {
            $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            Response::error('Malformed JSON request body.', 400, [
                'body' => $e->getMessage(),
            ]);
        }

        if (!is_array($decoded)) {
            Response::error('Request body must be a JSON object.', 400);
        }

        return $decoded;
    }
}
