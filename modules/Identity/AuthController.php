<?php
declare(strict_types=1);

namespace Modules\Identity;

use PDO;
use Throwable;
use Database;
use ErrorHandler;
use Request;
use Response;

/**
 * MODULE: Identity
 * -----------------------------------------------------------------------
 * Handles registration, login, logout, and session verification.
 *
 * Scope note: Facial Recognition capture/matching itself is a separate
 * concern (client-side descriptor extraction + a future
 * FaceRecognitionService::verify()). This controller only persists the
 * resulting `face_recognition_data` vector and the `is_id_verified` flag
 * once that service confirms a match - it does not do image processing.
 * -----------------------------------------------------------------------
 */
final class AuthController
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getConnection();
    }

    /**
     * POST /api/auth/register
     *
     * Student self-registration only. Admin (Registrar/Office) accounts
     * are provisioned directly by whoever manages the DB (seeded SQL or a
     * future internal-only tool) - never through this public endpoint.
     */
    public function register(): void
    {
        $input = Request::jsonBody();

        $studentId   = trim((string)($input['student_id'] ?? ''));
        $firstName   = trim((string)($input['first_name'] ?? ''));
        $lastName    = trim((string)($input['last_name'] ?? ''));
        $phoneNumber = trim((string)($input['phone_number'] ?? ''));
        $password    = (string)($input['password'] ?? '');

        $errors = $this->validateRegistration($studentId, $firstName, $lastName, $phoneNumber, $password);
        if (!empty($errors)) {
            Response::error('Validation failed.', 422, $errors);
        }

        $stmt = $this->db->prepare('SELECT id FROM users WHERE student_id = :sid LIMIT 1');
        $stmt->execute(['sid' => $studentId]);
        if ($stmt->fetch() !== false) {
            Response::error('This Student ID is already registered.', 409);
        }

        $passwordHash = password_hash($password, PASSWORD_BCRYPT);

        $this->db->beginTransaction();
        try {
            $stmt = $this->db->prepare(
                'INSERT INTO users (student_id, role, first_name, last_name, phone_number, password_hash, is_id_verified)
                 VALUES (:sid, "student", :fname, :lname, :phone, :hash, 0)'
            );
            $stmt->execute([
                'sid'   => $studentId,
                'fname' => $firstName,
                'lname' => $lastName,
                'phone' => $phoneNumber,
                'hash'  => $passwordHash,
            ]);

            $newUserId = (int)$this->db->lastInsertId();

            // Every student gets a clearance registry shell at signup so the
            // Clearance module always has a row to attach office signatures
            // to later - avoids null-checks scattered across other modules.
            $stmt = $this->db->prepare(
                'INSERT INTO clearance_registry (student_id, overall_status) VALUES (:uid, "pending")'
            );
            $stmt->execute(['uid' => $newUserId]);
            $clearanceId = (int)$this->db->lastInsertId();

            $offices = ['Library', 'Finance', 'Dean', 'Guidance', 'Registrar'];
            $stmt = $this->db->prepare(
                'INSERT INTO office_signatures (clearance_id, office_name, status) VALUES (:cid, :office, "pending")'
            );
            foreach ($offices as $office) {
                $stmt->execute(['cid' => $clearanceId, 'office' => $office]);
            }

            $this->db->commit();
        } catch (Throwable $e) {
            // rollBack() on an already-aborted transaction throws and would
            // mask the failure that actually caused this catch block to run.
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }

            ErrorHandler::log('Registration Error', $e);
            Response::error('Registration failed. Please try again.', 500);
        }

        Response::success('Registration successful. Please log in.', ['user_id' => $newUserId], 201);
    }

    /**
     * POST /api/auth/login
     * Shared endpoint for both students and admins - both roles log in
     * with `student_id` (for admins this holds their assigned username)
     * plus password, per the fixed `users` schema.
     */
    public function login(): void
    {
        $input = Request::jsonBody();

        $identifier = trim((string)($input['student_id'] ?? ''));
        $password   = (string)($input['password'] ?? '');

        if ($identifier === '' || $password === '') {
            Response::error('Student ID/Username and password are required.', 422);
        }

        $stmt = $this->db->prepare(
            'SELECT id, student_id, role, first_name, last_name, phone_number, password_hash, is_id_verified
             FROM users WHERE student_id = :identifier LIMIT 1'
        );
        $stmt->execute(['identifier' => $identifier]);
        $user = $stmt->fetch();

        if ($user === false || !password_verify($password, $user['password_hash'])) {
            // Deliberately generic - never reveal whether the ID or the
            // password was the one that was wrong.
            Response::error('Invalid credentials.', 401);
        }

        // Prevent session fixation attacks. A failed rotation is a security
        // regression and must not pass unnoticed.
        if (!session_regenerate_id(true)) {
            error_log('Login Error: session id regeneration failed.');
            Response::error('Unable to establish a secure session.', 500);
        }

        $_SESSION['user_id']    = $user['id'];
        $_SESSION['role']       = $user['role'];
        $_SESSION['student_id'] = $user['student_id'];

        unset($user['password_hash']);

        Response::success('Login successful.', ['user' => $user]);
    }

    /**
     * POST /api/auth/logout
     */
    public function logout(): void
    {
        $_SESSION = [];

        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                time() - 42000,
                $params['path'],
                $params['domain'],
                $params['secure'],
                $params['httponly']
            );
        }

        session_destroy();

        Response::success('Logged out successfully.');
    }

    /**
     * GET /api/auth/me
     * Called by the frontend on page load to check for an active session
     * and gate access to the Student/Admin dashboards.
     */
    public function me(): void
    {
        if (!isset($_SESSION['user_id'])) {
            Response::error('Not authenticated.', 401);
        }

        $stmt = $this->db->prepare(
            'SELECT id, student_id, role, first_name, last_name, phone_number, is_id_verified
             FROM users WHERE id = :id LIMIT 1'
        );
        $stmt->execute(['id' => $_SESSION['user_id']]);
        $user = $stmt->fetch();

        if ($user === false) {
            Response::error('Session invalid.', 401);
        }

        Response::success('Authenticated.', ['user' => $user]);
    }

    // ---------------------------------------------------------------
    // Private helpers
    // ---------------------------------------------------------------

    private function validateRegistration(
        string $studentId,
        string $firstName,
        string $lastName,
        string $phoneNumber,
        string $password
    ): array {
        $errors = [];

        if ($studentId === '') {
            $errors['student_id'] = 'Student ID is required.';
        }
        if ($firstName === '') {
            $errors['first_name'] = 'First name is required.';
        }
        if ($lastName === '') {
            $errors['last_name'] = 'Last name is required.';
        }
        // PH mobile format, e.g. 09XXXXXXXXX - required since SMS is the
        // system's ONLY notification channel.
        if (!preg_match('/^09\d{9}$/', $phoneNumber)) {
            $errors['phone_number'] = 'A valid PH mobile number is required (e.g. 09171234567) for SMS alerts.';
        }
        if (strlen($password) < 8) {
            $errors['password'] = 'Password must be at least 8 characters.';
        }

        return $errors;
    }
}