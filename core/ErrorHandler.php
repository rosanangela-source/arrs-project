<?php
declare(strict_types=1);

/**
 * MODULE: Core (Cross-Cutting)
 * -----------------------------------------------------------------------
 * Global failure surface for the API. Registered once by config/api.php
 * so that PHP warnings, uncaught exceptions, and fatal errors are logged
 * with full context and still answered with the standard JSON envelope
 * instead of leaking HTML/stack traces or an empty 200 response.
 * -----------------------------------------------------------------------
 */
final class ErrorHandler
{
    private const FATAL_SEVERITIES = E_WARNING
        | E_RECOVERABLE_ERROR
        | E_USER_ERROR
        | E_USER_WARNING;

    private static bool $registered = false;

    public static function register(): void
    {
        if (self::$registered) {
            return;
        }
        self::$registered = true;

        // Diagnostics belong in the log, never in the response body: a
        // printed warning would corrupt the JSON envelope.
        error_reporting(E_ALL);
        ini_set('display_errors', '0');
        ini_set('log_errors', '1');

        set_error_handler([self::class, 'handleError']);
        set_exception_handler([self::class, 'handleException']);
        register_shutdown_function([self::class, 'handleShutdown']);
    }

    /**
     * Promotes PHP warnings into exceptions so they travel up the same
     * reporting path as any other failure; notices and deprecations are
     * only logged, since aborting a request over them would be worse than
     * the diagnostic they carry.
     */
    public static function handleError(int $severity, string $message, string $file = '', int $line = 0): bool
    {
        if ((error_reporting() & $severity) === 0) {
            return false;
        }

        if (($severity & self::FATAL_SEVERITIES) !== 0) {
            throw new ErrorException($message, 0, $severity, $file, $line);
        }

        error_log(sprintf('PHP notice (%d): %s in %s:%d', $severity, $message, $file, $line));

        return true;
    }

    public static function handleException(Throwable $e): void
    {
        self::log('Unhandled exception', $e);

        if (!headers_sent()) {
            header('Content-Type: application/json; charset=utf-8');
        }

        Response::error('Internal server error.', 500);
    }

    /**
     * Last resort for failures that bypass the exception handler
     * (out of memory, exceeded time limit, parse errors).
     */
    public static function handleShutdown(): void
    {
        $error = error_get_last();

        if ($error === null || (($error['type'] ?? 0) & (E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR)) === 0) {
            return;
        }

        error_log(sprintf(
            'Fatal error: %s in %s:%d',
            $error['message'],
            $error['file'] ?? 'unknown',
            $error['line'] ?? 0
        ));

        if (headers_sent()) {
            return;
        }

        header('Content-Type: application/json; charset=utf-8');
        Response::error('Internal server error.', 500);
    }

    /** Logs an exception chain with class, location, and trace. */
    public static function log(string $context, Throwable $e): void
    {
        $current = $e;
        $depth = 0;

        while ($current !== null) {
            error_log(sprintf(
                '%s%s: %s: %s in %s:%d',
                $context,
                $depth === 0 ? '' : ' (caused by)',
                $current::class,
                $current->getMessage(),
                $current->getFile(),
                $current->getLine()
            ));

            $current = $current->getPrevious();
            $depth++;
        }

        error_log($context . ' trace: ' . $e->getTraceAsString());
    }
}
