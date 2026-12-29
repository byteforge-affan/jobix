<?php
// ─── Login rate limiting ─────────────────────────────────────────────────────
// Counters live in the login_attempts table, keyed by HMAC so no email or IP is stored.
// Each attempt is counted BEFORE the password is checked, so parallel requests cannot
// slip past a limit. A rejected attempt is rolled back and never extends a block.

const THROTTLE_PAIR_LIMIT   = 5;     // one email from one IP
const THROTTLE_PAIR_WINDOW  = 900;   // 15 minutes
const THROTTLE_IP_LIMIT     = 30;    // one IP, any email
const THROTTLE_IP_WINDOW    = 900;
const THROTTLE_EMAIL_LIMIT  = 50;    // one email, all IPs
const THROTTLE_EMAIL_WINDOW = 3600;
// After THROTTLE_EMAIL_LIMIT is reached, each IP gets this many attempts per pair window
const THROTTLE_PAIR_LIMIT_WHEN_TARGETED = 1;

// REMOTE_ADDR only (never forwarding headers). IPv6 is grouped by /64.
function throttleClientKey(): string {
    $packed = filter_var($_SERVER['REMOTE_ADDR'] ?? '', FILTER_VALIDATE_IP) !== false
        ? inet_pton($_SERVER['REMOTE_ADDR']) : false;
    if ($packed === false) throw new RuntimeException('Client address unavailable');

    // IPv4-mapped IPv6 (::ffff:a.b.c.d) is really IPv4; /64 grouping would merge all of them
    if (strlen($packed) === 16 && str_starts_with($packed, str_repeat("\0", 10) . "\xff\xff")) {
        $packed = substr($packed, 12);
    }
    return strlen($packed) === 4 ? 'v4:' . bin2hex($packed) : 'v6:' . bin2hex(substr($packed, 0, 8));
}

function throttleBucket(string $data): string {
    $secret = defined('RATE_LIMIT_SECRET') ? RATE_LIMIT_SECRET : null;
    if (!is_string($secret) || !preg_match('/\A[0-9a-fA-F]{64,}\z/', $secret)) {
        throw new RuntimeException('Rate limit secret missing or invalid');
    }
    return hash_hmac('sha256', $data, $secret);
}

// Runs $work in a transaction, retrying once if MySQL picks it as a deadlock victim
function throttleTransaction(callable $work): mixed {
    $pdo = Database::getInstance();
    for ($try = 1; ; $try++) {
        try {
            $pdo->beginTransaction();
            $result = $work($pdo);
            if ($pdo->inTransaction()) $pdo->commit();
            return $result;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $deadlock = $e instanceof PDOException && ($e->errorInfo[1] ?? null) === 1213;
            if (!$deadlock || $try >= 2) throw $e;
            usleep(random_int(10000, 50000));
        }
    }
}

// Atomically counts one attempt, starting a new window if the old one expired
function throttleHit(string $bucket, int $window): array {
    // Assignments run left to right, so window_start still holds the old value in both checks
    Database::query(
        "INSERT INTO login_attempts (bucket, attempts, window_start) VALUES (?, 1, UTC_TIMESTAMP())
         ON DUPLICATE KEY UPDATE
           attempts = IF(window_start <= UTC_TIMESTAMP() - INTERVAL $window SECOND, 1, LEAST(attempts + 1, 65000)),
           window_start = IF(window_start <= UTC_TIMESTAMP() - INTERVAL $window SECOND, UTC_TIMESTAMP(), window_start)",
        [$bucket]
    );
    return Database::fetch("SELECT attempts, window_start FROM login_attempts WHERE bucket = ?", [$bucket]);
}

/**
 * Counts an attempt for this email (already normalised: lowercase ASCII) and client IP.
 * Returns a ticket when the password may be checked, or null when rate limited.
 * Throws when protection is unavailable: the caller must then refuse the login.
 */
function loginThrottleReserve(string $email): ?array {
    $ip = throttleClientKey();
    $keys = [
        'pair'  => throttleBucket("pair|$email|$ip"),
        'ip'    => throttleBucket("ip|$ip"),
        'email' => throttleBucket("email|$email"),
    ];
    $ticket = throttleTransaction(function (PDO $pdo) use ($keys): ?array {
        // Always pair, then ip, then email: a fixed lock order
        $pair    = throttleHit($keys['pair'], THROTTLE_PAIR_WINDOW);
        $byIp    = throttleHit($keys['ip'], THROTTLE_IP_WINDOW);
        $byEmail = throttleHit($keys['email'], THROTTLE_EMAIL_WINDOW);

        $pairLimit = $byEmail['attempts'] > THROTTLE_EMAIL_LIMIT
            ? THROTTLE_PAIR_LIMIT_WHEN_TARGETED : THROTTLE_PAIR_LIMIT;

        if ($pair['attempts'] > $pairLimit || $byIp['attempts'] > THROTTLE_IP_LIMIT) {
            $pdo->rollBack();
            return null;
        }
        return [
            'pair'  => [$keys['pair'], $pair['window_start']],
            'ip'    => [$keys['ip'], $byIp['window_start']],
            'email' => [$keys['email'], $byEmail['window_start']],
        ];
    });
    throttleCleanup();
    return $ticket;
}

// After a correct password: clear this email+IP and take back this attempt from the wider counters.
// A failure here leaves the counters higher (stricter), so it does not block the sign-in.
function loginThrottleSucceeded(array $ticket): void {
    try {
        throttleTransaction(function () use ($ticket): void {
            Database::query("DELETE FROM login_attempts WHERE bucket = ?", [$ticket['pair'][0]]);
            foreach (['ip', 'email'] as $type) {
                Database::query(
                    "UPDATE login_attempts SET attempts = attempts - 1 WHERE bucket = ? AND window_start = ? AND attempts > 0",
                    $ticket[$type]
                );
            }
        });
    } catch (Throwable $e) {
        throttleLog('reset', $e);
    }
}

// Occasionally removes a bounded batch of old rows; failure never affects the limits
function throttleCleanup(): void {
    if (random_int(1, 100) !== 1) return;
    try {
        Database::query("DELETE FROM login_attempts WHERE window_start < UTC_TIMESTAMP() - INTERVAL 1 DAY LIMIT 500");
    } catch (Throwable $e) {
        throttleLog('cleanup', $e);
    }
}

// Class, code, file and line only: never messages, which could contain input
function throttleLog(string $stage, Throwable $e): void {
    error_log("Login throttle $stage failed: " . get_class($e) . ' code=' . $e->getCode() . ' in ' . $e->getFile() . ':' . $e->getLine());
}
