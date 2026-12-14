<?php
if (!defined('BASE_URL')) {
    $base = getenv('BASE_URL');
    if (!empty($base)) {
        define('BASE_URL', rtrim($base, '/'));
    } else {
        define('BASE_URL', '');
    }
}

/**
 * Load .env variables into process environment if present (OS/Render env vars take precedence).
 */
function bsms_load_dotenv($path = null) {
    $env_file = $path ?: (__DIR__ . '/.env');
    if (!file_exists($env_file) || !is_readable($env_file)) {
        return;
    }
    $lines = file($env_file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if (!is_array($lines)) {
        return;
    }
    foreach ($lines as $line) {
        $trimmed = trim($line);
        if ($trimmed === '' || str_starts_with($trimmed, '#')) {
            continue;
        }
        $pos = strpos($trimmed, '=');
        if ($pos === false) {
            continue;
        }
        $key = trim(substr($trimmed, 0, $pos));
        $val = trim(substr($trimmed, $pos + 1));
        if ((str_starts_with($val, '"') && str_ends_with($val, '"')) ||
            (str_starts_with($val, "'") && str_ends_with($val, "'"))) {
            $val = substr($val, 1, -1);
        }
        if ($key !== '' && getenv($key) === false) {
            putenv("{$key}={$val}");
            $_ENV[$key] = $val;
            $_SERVER[$key] = $val;
        }
    }
}

bsms_load_dotenv();

/**
 * Result wrapper providing a mysqli_result-compatible interface over Cloudflare D1 rows.
 */
class D1Result {
    public int $num_rows = 0;
    private array $rows = [];
    private int $cursor = 0;

    public function __construct(array $rows = []) {
        $this->rows = array_values($rows);
        $this->num_rows = count($this->rows);
        $this->cursor = 0;
    }

    public function fetch_assoc(): ?array {
        if ($this->cursor >= $this->num_rows) {
            return null;
        }
        return $this->rows[$this->cursor++];
    }

    public function fetch_array(int $mode = 3): ?array {
        $assoc = $this->fetch_assoc();
        if ($assoc === null) {
            return null;
        }
        // MYSQLI_ASSOC = 1, MYSQLI_NUM = 2, MYSQLI_BOTH = 3
        if ($mode === 1) {
            return $assoc;
        }
        $num = array_values($assoc);
        if ($mode === 2) {
            return $num;
        }
        return array_merge($assoc, $num);
    }

    public function fetch_all(int $mode = 1): array {
        if ($mode === 1) {
            return $this->rows;
        }
        $out = [];
        foreach ($this->rows as $row) {
            $num = array_values($row);
            $out[] = ($mode === 2) ? $num : array_merge($row, $num);
        }
        return $out;
    }

    public function data_seek(int $offset = 0): bool {
        if ($offset < 0 || $offset >= $this->num_rows) {
            return false;
        }
        $this->cursor = $offset;
        return true;
    }
}

/**
 * Cloudflare D1 REST API client providing a clean query/escape/metadata interface.
 */
class D1Connection {
    private string $account_id;
    private string $database_id;
    private string $api_token;
    private string $endpoint;
    private $ch = null;

    public string $error = '';
    public int $errno = 0;
    public int $connect_errno = 0;
    public string $connect_error = '';
    public int $insert_id = 0;
    public int $affected_rows = 0;
    public string $server_info = 'Cloudflare D1 (SQLite)';
    public array $last_meta = [];

    public function __construct(string $account_id, string $database_id, string $api_token) {
        $this->account_id = trim($account_id);
        $this->database_id = trim($database_id);
        $this->api_token = trim($api_token);
        $this->endpoint = "https://api.cloudflare.com/client/v4/accounts/{$this->account_id}/d1/database/{$this->database_id}/query";
    }

    public function real_escape_string($str): string {
        $s = str_replace("\0", '', (string)$str);
        return str_replace("'", "''", $s);
    }

    public function ping(): bool {
        $res = $this->query("SELECT 1 AS ok");
        return ($res instanceof D1Result);
    }

    public function query(string $sql, array $params = []) {
        $this->error = '';
        $this->errno = 0;
        $this->insert_id = 0;
        $this->affected_rows = 0;
        $this->last_meta = [];

        $sql_trimmed = trim($sql);
        if ($sql_trimmed === '') {
            $this->error = 'Empty SQL query';
            return false;
        }

        $payload = ['sql' => $sql_trimmed];
        if (!empty($params)) {
            $payload['params'] = array_values($params);
        }
        $json_payload = json_encode($payload);

        $raw = $this->http_post($json_payload);
        if ($raw === false) {
            return false;
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            $this->error = 'Invalid JSON response from Cloudflare D1';
            $this->errno = 500;
            return false;
        }

        if (empty($decoded['success'])) {
            $errs = $decoded['errors'] ?? [];
            $msg = !empty($errs[0]['message']) ? $errs[0]['message'] : 'Cloudflare D1 query failed';
            $this->error = $msg;
            $this->errno = intval($errs[0]['code'] ?? 1);
            return false;
        }

        $results_list = $decoded['result'] ?? [];
        if (empty($results_list) || !is_array($results_list)) {
            return true;
        }

        $first = $results_list[0];
        $meta = $first['meta'] ?? [];
        $this->last_meta = is_array($meta) ? $meta : [];
        $this->insert_id = intval($this->last_meta['last_row_id'] ?? 0);
        $this->affected_rows = intval($this->last_meta['changes'] ?? 0);

        $rows = $first['results'] ?? [];
        if ($this->is_select_query($sql_trimmed)) {
            return new D1Result(is_array($rows) ? $rows : []);
        }

        return true;
    }

    public function execute_batch(string $sql): array {
        $this->error = '';
        $this->errno = 0;

        $json_payload = json_encode(['sql' => $sql]);
        $raw = $this->http_post($json_payload);
        if ($raw === false) {
            return ['success' => false, 'error' => $this->error, 'statements' => 0];
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded) || empty($decoded['success'])) {
            $errs = $decoded['errors'] ?? [];
            $msg = !empty($errs[0]['message']) ? $errs[0]['message'] : 'Cloudflare D1 batch execution failed';
            $this->error = $msg;
            return ['success' => false, 'error' => $msg, 'statements' => 0];
        }

        $count = isset($decoded['result']) && is_array($decoded['result']) ? count($decoded['result']) : 0;
        return ['success' => true, 'error' => '', 'statements' => $count];
    }

    private function is_select_query(string $sql): bool {
        // Strip leading SQL comments
        $clean = preg_replace('/^\s*(--[^\r\n]*[\r\n]+|\/\*[\s\S]*?\*\/\s*)*/', '', $sql);
        return (bool)preg_match('/^(SELECT|PRAGMA|WITH|EXPLAIN)\b/i', ltrim((string)$clean));
    }

    private function http_post(string $json_payload) {
        $headers = [
            "Authorization: Bearer {$this->api_token}",
            "Content-Type: application/json",
        ];

        if (function_exists('curl_init')) {
            if ($this->ch === null) {
                $this->ch = curl_init($this->endpoint);
            }
            curl_setopt_array($this->ch, [
                CURLOPT_URL => $this->endpoint,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POST => true,
                CURLOPT_HTTPHEADER => $headers,
                CURLOPT_POSTFIELDS => $json_payload,
                CURLOPT_CONNECTTIMEOUT => 10,
                CURLOPT_TIMEOUT => 30,
                CURLOPT_SSL_VERIFYPEER => true,
            ]);
            $response = curl_exec($this->ch);
            if ($response === false) {
                $this->error = curl_error($this->ch) ?: 'cURL request to Cloudflare D1 failed';
                $this->errno = curl_errno($this->ch);
                return false;
            }
            return $response;
        }

        // Fallback when PHP curl extension is not loaded (e.g., local Windows CLI)
        $context = stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => implode("\r\n", $headers) . "\r\n",
                'content' => $json_payload,
                'timeout' => 30,
                'ignore_errors' => true,
            ],
            'ssl' => [
                'verify_peer' => true,
                'verify_peer_name' => true,
            ],
        ]);

        $response = @file_get_contents($this->endpoint, false, $context);
        if ($response === false) {
            $last = error_get_last();
            $this->error = $last['message'] ?? 'HTTP request to Cloudflare D1 failed';
            $this->errno = 500;
            return false;
        }
        return $response;
    }

    public function close(): void {
        if ($this->ch !== null && function_exists('curl_close')) {
            @curl_close($this->ch);
            $this->ch = null;
        }
    }
}

class DBConnection {
    protected ?D1Connection $db = null;
    protected string $account_id = '';
    protected string $database_id = '';
    protected string $api_token = '';
    public ?string $error = null;

    function __construct() {
        $this->account_id = trim((string)(getenv('CF_ACCOUNT_ID') ?: ''));
        $this->database_id = trim((string)(getenv('CF_D1_DATABASE_ID') ?: ''));
        $this->api_token = trim((string)(getenv('CF_API_TOKEN') ?: ''));

        if ($this->account_id === '' || $this->database_id === '' || $this->api_token === '') {
            $missing = [];
            if ($this->account_id === '') $missing[] = 'CF_ACCOUNT_ID';
            if ($this->database_id === '') $missing[] = 'CF_D1_DATABASE_ID';
            if ($this->api_token === '') $missing[] = 'CF_API_TOKEN';
            $this->error = 'Missing Cloudflare D1 environment variable(s): ' . implode(', ', $missing);
            $this->db = null;
            return;
        }

        $this->db = new D1Connection($this->account_id, $this->database_id, $this->api_token);
    }

    public function create_tables_direct(): bool {
        if (!$this->db) {
            return false;
        }

        $queries = [
            "CREATE TABLE IF NOT EXISTS `category_list` (
              `category_id` INTEGER PRIMARY KEY AUTOINCREMENT,
              `name` TEXT NOT NULL,
              `description` TEXT NOT NULL,
              `status` INTEGER NOT NULL DEFAULT 1,
              `delete_flag` INTEGER NOT NULL DEFAULT 0,
              `date_created` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
              `date_updated` DATETIME DEFAULT NULL
            );",

            "CREATE TABLE IF NOT EXISTS `product_list` (
              `product_id` INTEGER PRIMARY KEY AUTOINCREMENT,
              `product_code` TEXT NOT NULL,
              `category_id` INTEGER NOT NULL,
              `name` TEXT NOT NULL,
              `description` TEXT NOT NULL,
              `price` REAL NOT NULL DEFAULT 0,
              `alert_restock` REAL NOT NULL DEFAULT 0,
              `status` INTEGER NOT NULL DEFAULT 1,
              `delete_flag` INTEGER NOT NULL DEFAULT 0,
              `date_created` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
              `date_updated` DATETIME DEFAULT NULL,
              FOREIGN KEY (`category_id`) REFERENCES `category_list` (`category_id`) ON DELETE CASCADE
            );",
            "CREATE INDEX IF NOT EXISTS `idx_product_category_id` ON `product_list` (`category_id`);",

            "CREATE TABLE IF NOT EXISTS `stock_list` (
              `stock_id` INTEGER PRIMARY KEY AUTOINCREMENT,
              `product_id` INTEGER NOT NULL,
              `quantity` REAL NOT NULL DEFAULT 0,
              `expiry_date` DATETIME NOT NULL,
              `date_added` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
              FOREIGN KEY (`product_id`) REFERENCES `product_list` (`product_id`) ON DELETE CASCADE
            );",
            "CREATE INDEX IF NOT EXISTS `idx_stock_product_id` ON `stock_list` (`product_id`);",

            "CREATE TABLE IF NOT EXISTS `user_list` (
              `user_id` INTEGER PRIMARY KEY AUTOINCREMENT,
              `fullname` TEXT NOT NULL,
              `username` TEXT NOT NULL UNIQUE,
              `password` TEXT NOT NULL,
              `type` INTEGER NOT NULL DEFAULT 1,
              `status` INTEGER NOT NULL DEFAULT 1,
              `date_created` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
            );",

            "CREATE TABLE IF NOT EXISTS `transaction_list` (
              `transaction_id` INTEGER PRIMARY KEY AUTOINCREMENT,
              `receipt_no` TEXT NOT NULL,
              `total` REAL NOT NULL DEFAULT 0,
              `tendered_amount` REAL NOT NULL DEFAULT 0,
              `change` REAL NOT NULL DEFAULT 0,
              `user_id` INTEGER DEFAULT 1,
              `date_added` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
              FOREIGN KEY (`user_id`) REFERENCES `user_list` (`user_id`) ON DELETE SET NULL
            );",
            "CREATE INDEX IF NOT EXISTS `idx_transaction_user_id` ON `transaction_list` (`user_id`);",

            "CREATE TABLE IF NOT EXISTS `transaction_items` (
              `item_id` INTEGER PRIMARY KEY AUTOINCREMENT,
              `transaction_id` INTEGER NOT NULL,
              `product_id` INTEGER NOT NULL,
              `quantity` REAL NOT NULL DEFAULT 0,
              `price` REAL NOT NULL DEFAULT 0,
              `date_added` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
              FOREIGN KEY (`product_id`) REFERENCES `product_list` (`product_id`) ON DELETE CASCADE,
              FOREIGN KEY (`transaction_id`) REFERENCES `transaction_list` (`transaction_id`) ON DELETE CASCADE
            );",
            "CREATE INDEX IF NOT EXISTS `idx_transaction_items_product_id` ON `transaction_items` (`product_id`);",
            "CREATE INDEX IF NOT EXISTS `idx_transaction_items_transaction_id` ON `transaction_items` (`transaction_id`);",

            "INSERT INTO `user_list` (`user_id`, `fullname`, `username`, `password`, `type`, `status`)
             VALUES (1, 'Administrator', 'admin', '0192023a7bbd73250516f069df18b500', 1, 1)
             ON CONFLICT(`username`) DO UPDATE SET `password` = '0192023a7bbd73250516f069df18b500';"
        ];

        $batch = $this->db->execute_batch(implode("\n", $queries));
        if (!$batch['success']) {
            $this->error = $batch['error'];
            return false;
        }
        return true;
    }

    public function auto_import_db(): bool {
        if (!$this->db) {
            return false;
        }

        $check = $this->db->query("SELECT name FROM sqlite_master WHERE type='table' AND name='user_list'");
        if (!$check) {
            $this->error = $this->db->error;
            return false;
        }

        if ($check->num_rows > 0) {
            $adm = $this->db->query("SELECT user_id FROM `user_list` WHERE `username` = 'admin' LIMIT 1");
            if ($adm && $adm->num_rows > 0) {
                return true;
            }
        }

        $sql_file = __DIR__ . '/database/bsms_d1.sql';
        if (file_exists($sql_file)) {
            $sql_content = file_get_contents($sql_file);
            if (!empty($sql_content)) {
                $clean_sql = preg_replace('/^\s*--.*$/m', '', $sql_content);
                $batch = $this->db->execute_batch($clean_sql);
                if ($batch['success']) {
                    return true;
                }
            }
        }

        return $this->create_tables_direct();
    }

    function db_connect(): ?D1Connection {
        return $this->db;
    }

    function is_connected(): bool {
        return ($this->db !== null);
    }

    function get_error(): ?string {
        if ($this->error) {
            return $this->error;
        }
        if ($this->db && $this->db->error !== '') {
            return $this->db->error;
        }
        return null;
    }

    function __destruct() {
        if ($this->db) {
            $this->db->close();
        }
    }
}

function format_num($number = '', $decimal = '') {
    if (is_numeric($number)) {
        $ex = explode(".", (string)$number);
        $dec_len = isset($ex[1]) ? strlen($ex[1]) : 0;
        if (!empty($decimal) || is_numeric($decimal)) {
            return number_format((float)$number, $decimal);
        } else {
            return number_format((float)$number, $dec_len);
        }
    } else {
        return '0';
    }
}

$db = new DBConnection();
$conn = $db->db_connect();
