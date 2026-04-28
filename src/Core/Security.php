<?php

declare(strict_types=1);

namespace ICTMonitor\Core;

/**
 * Security — CSRF protection, security headers, login rate limiting.
 */
final class Security
{
    // ── Security Headers ──────────────────────────────────────────────────

    /**
     * Send hardened HTTP security headers.
     * Call before any output is sent.
     */
    public static function sendHeaders(): void
    {
        if (headers_sent()) {
            return;
        }

        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: SAMEORIGIN');
        header('X-XSS-Protection: 1; mode=block');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('Permissions-Policy: camera=(), microphone=(), geolocation=()');

        // Content-Security-Policy — allow CDN resources used by the app
        $csp = implode('; ', [
            "default-src 'self'",
            "script-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net https://code.jquery.com https://cdn.datatables.net",
            "style-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net https://cdn.datatables.net",
            "font-src 'self' https://cdn.jsdelivr.net",
            "img-src 'self' data:",
            "connect-src 'self'",
            "frame-ancestors 'self'",
            "base-uri 'self'",
            "form-action 'self'",
        ]);
        header('Content-Security-Policy: ' . $csp);

        // Remove server fingerprint headers
        header_remove('X-Powered-By');
        header_remove('Server');
    }

    // ── CSRF ──────────────────────────────────────────────────────────────

    /**
     * Generate (or reuse) a CSRF token for the current session.
     */
    public static function csrfToken(): string
    {
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }

    /**
     * Validate a CSRF token from request headers or POST body.
     * Returns true if valid, false otherwise.
     */
    public static function validateCsrf(): bool
    {
        $sessionToken = $_SESSION['csrf_token'] ?? '';
        if ($sessionToken === '') {
            return false;
        }

        // Accept from X-CSRF-Token header (fetch() requests)
        $headerToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        if ($headerToken !== '' && hash_equals($sessionToken, $headerToken)) {
            return true;
        }

        // Accept from POST body (_csrf field)
        $bodyToken = $_POST['_csrf'] ?? '';
        if ($bodyToken !== '' && hash_equals($sessionToken, $bodyToken)) {
            return true;
        }

        return false;
    }

    /**
     * Rotate the CSRF token (call after successful login).
     */
    public static function rotateCsrf(): string
    {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        return $_SESSION['csrf_token'];
    }

    // ── Session hardening ─────────────────────────────────────────────────

    /**
     * Configure secure session parameters.
     * Must be called before session_start().
     */
    public static function configureSession(): void
    {
        if (session_status() !== PHP_SESSION_NONE) {
            return; // Already started
        }

        $secure   = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
        $lifetime = 3600 * 8; // 8 hours

        session_set_cookie_params([
            'lifetime' => $lifetime,
            'path'     => '/',
            'domain'   => '',
            'secure'   => $secure,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);

        ini_set('session.gc_maxlifetime', (string)$lifetime);
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
    }

    // ── Rate Limiting ─────────────────────────────────────────────────────

    private const MAX_ATTEMPTS  = 5;
    private const WINDOW_SECONDS = 900; // 15 minutes

    /**
     * Check rate limit for login attempts from a given IP.
     * Returns true if the IP is throttled (too many failed attempts).
     */
    public static function isLoginThrottled(Database $db, string $ip): bool
    {
        self::ensureLoginTable($db);
        $cutoff = date('Y-m-d H:i:s', time() - self::WINDOW_SECONDS);

        $row = $db->fetchOne(
            "SELECT COUNT(*) AS cnt FROM login_attempts
             WHERE ip = :ip AND success = 0 AND attempted_at >= :cutoff",
            [':ip' => $ip, ':cutoff' => $cutoff]
        );

        return ((int)($row['cnt'] ?? 0)) >= self::MAX_ATTEMPTS;
    }

    /**
     * Record a login attempt outcome.
     */
    public static function recordLoginAttempt(Database $db, string $ip, bool $success): void
    {
        self::ensureLoginTable($db);
        $db->execute(
            "INSERT INTO login_attempts (ip, success, attempted_at) VALUES (:ip, :success, CURRENT_TIMESTAMP)",
            [':ip' => $ip, ':success' => (int)$success]
        );
    }

    /**
     * Returns remaining seconds before the lockout expires for a given IP,
     * or 0 if not currently locked.
     */
    public static function lockoutSecondsRemaining(Database $db, string $ip): int
    {
        self::ensureLoginTable($db);
        $cutoff = date('Y-m-d H:i:s', time() - self::WINDOW_SECONDS);

        $row = $db->fetchOne(
            "SELECT attempted_at FROM login_attempts
             WHERE ip = :ip AND success = 0 AND attempted_at >= :cutoff
             ORDER BY attempted_at ASC LIMIT 1",
            [':ip' => $ip, ':cutoff' => $cutoff]
        );

        if (!$row) {
            return 0;
        }

        $oldestAttempt = strtotime($row['attempted_at'] . ' UTC');
        $unlockAt      = $oldestAttempt + self::WINDOW_SECONDS;
        $remaining     = $unlockAt - time();

        return max(0, $remaining);
    }

    private static bool $tableChecked = false;

    private static function ensureLoginTable(Database $db): void
    {
        if (self::$tableChecked) {
            return;
        }

        $db->execute("
            CREATE TABLE IF NOT EXISTS login_attempts (
                id           INTEGER PRIMARY KEY AUTOINCREMENT,
                ip           TEXT    NOT NULL,
                success      INTEGER NOT NULL DEFAULT 0,
                attempted_at DATETIME DEFAULT CURRENT_TIMESTAMP
            )
        ");

        // Index for fast lookups
        $db->execute("CREATE INDEX IF NOT EXISTS idx_login_ip ON login_attempts(ip, attempted_at DESC)");

        // Prune old entries (older than 24 hours) to keep the table small
        $db->execute(
            "DELETE FROM login_attempts WHERE attempted_at < :cutoff",
            [':cutoff' => date('Y-m-d H:i:s', time() - 86400)]
        );

        self::$tableChecked = true;
    }
}
