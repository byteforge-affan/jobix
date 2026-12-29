<?php
class Database {
    private static ?PDO $instance = null;

    public static function getInstance(): PDO {
        if (self::$instance === null) {
            try {
                $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET;
                $options = [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES   => false,
                ];
                self::$instance = new PDO($dsn, DB_USER, DB_PASS, $options);
            } catch (PDOException $e) {
                // Log safe diagnostic information only — no credentials, connection strings, or raw messages
                $safeMsg = sprintf('%s [SQLSTATE=%s file=%s:%s]', get_class($e), $e->getCode(), $e->getFile(), $e->getLine());
                error_log('Database connection failed: ' . $safeMsg);

                // Detect JSON/AJAX requests directly — do not rely on global exception handler
                $isAjax = isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';
                $acceptsJson = strpos($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') !== false;
                $contentType = strtolower($_SERVER['CONTENT_TYPE'] ?? '');
                $isJsonRequest = $isAjax || $acceptsJson || strpos($contentType, 'application/json') !== false;

                header('HTTP/1.1 503 Service Unavailable');

                // Return appropriate format based on request type
                if ($isJsonRequest) {
                    header('Content-Type: application/json');
                    die(json_encode(['error' => 'Database connection failed. Please try again later.']));
                } else {
                    header('Content-Type: text/html');
                    die('<html><head><title>503 Service Unavailable</title></head><body>'
                        . '<h1>503 Service Unavailable</h1>'
                        . '<p>Database connection failed. Please try again later.</p>'
                        . '</body></html>');
                }
            }
        }
        return self::$instance;
    }

    public static function query(string $sql, array $params = []): PDOStatement {
        try {
            $stmt = self::getInstance()->prepare($sql);
            $stmt->execute($params);
            return $stmt;
        } catch (PDOException $e) {
            // Log safe diagnostic information only — no raw SQL, parameters, or sensitive data
            error_log('Database query failed: [' . get_class($e) . '] SQLSTATE=' . $e->getCode() . ' source=' . $e->getFile() . ':' . $e->getLine());
            throw $e;
        }
    }

    public static function fetch(string $sql, array $params = []): ?array {
        return self::query($sql, $params)->fetch() ?: null;
    }

    public static function fetchAll(string $sql, array $params = []): array {
        return self::query($sql, $params)->fetchAll();
    }

    public static function insert(string $sql, array $params = []): string {
        self::query($sql, $params);
        return self::getInstance()->lastInsertId();
    }

    public static function count(string $sql, array $params = []): int {
        return (int) self::query($sql, $params)->fetchColumn();
    }
}
