<?php
/**
 * Cloudflare D1 Database Adapter for Online-Food-Order
 * Provides a mysqli-compatible OOP interface backed by Cloudflare D1 REST API.
 */

if (!defined('MYSQLI_ASSOC')) {
    define('MYSQLI_ASSOC', 1);
}
if (!defined('MYSQLI_NUM')) {
    define('MYSQLI_NUM', 2);
}
if (!defined('MYSQLI_BOTH')) {
    define('MYSQLI_BOTH', 3);
}

class D1Result
{
    private array $rows;
    private int $cursor = 0;
    public int $num_rows = 0;

    public function __construct(array $rows)
    {
        $this->rows = array_values($rows);
        $this->num_rows = count($this->rows);
    }

    public function fetch_assoc(): ?array
    {
        if ($this->cursor >= $this->num_rows) {
            return null;
        }
        return $this->rows[$this->cursor++];
    }

    public function fetch_array(int $mode = MYSQLI_BOTH): ?array
    {
        $assoc = $this->fetch_assoc();
        if ($assoc === null) {
            return null;
        }
        if ($mode === MYSQLI_ASSOC) {
            return $assoc;
        }
        $num = array_values($assoc);
        if ($mode === MYSQLI_NUM) {
            return $num;
        }
        return array_merge($num, $assoc);
    }

    public function fetch_object(): ?object
    {
        $assoc = $this->fetch_assoc();
        return $assoc === null ? null : (object)$assoc;
    }
}

class D1Statement
{
    private D1Connection $conn;
    private string $sql;
    private array $boundParams = [];
    private array $boundResults = [];
    private array $rows = [];
    private int $cursor = 0;

    public function __construct(D1Connection $conn, string $sql)
    {
        $this->conn = $conn;
        $this->sql = $sql;
    }

    public function bind_param(string $types, &...$vars): bool
    {
        $this->boundParams = [];
        foreach ($vars as &$var) {
            $this->boundParams[] = &$var;
        }
        return true;
    }

    public function execute(): bool
    {
        $params = [];
        foreach ($this->boundParams as $val) {
            $params[] = $val;
        }
        $response = $this->conn->executeD1($this->sql, $params);
        if ($response === null) {
            return false;
        }
        $this->rows = $response['results'] ?? [];
        $this->cursor = 0;
        return true;
    }

    public function bind_result(&...$vars): bool
    {
        $this->boundResults = [];
        foreach ($vars as &$var) {
            $this->boundResults[] = &$var;
        }
        return true;
    }

    public function store_result(): bool
    {
        return true;
    }

    public function fetch(): bool
    {
        if ($this->cursor >= count($this->rows)) {
            return false;
        }
        $row = array_values($this->rows[$this->cursor++]);
        foreach ($this->boundResults as $i => &$target) {
            $target = $row[$i] ?? null;
        }
        return true;
    }

    public function close(): bool
    {
        return true;
    }
}

class D1Connection
{
    private string $accountId;
    private string $databaseId;
    private string $apiToken;
    public string $error = '';
    public string $connect_error = '';

    public function __construct(string $accountId, string $databaseId, string $apiToken)
    {
        $this->accountId = $accountId;
        $this->databaseId = $databaseId;
        $this->apiToken = $apiToken;
    }

    public function executeD1(string $sql, array $params = []): ?array
    {
        $url = sprintf(
            'https://api.cloudflare.com/client/v4/accounts/%s/d1/database/%s/query',
            rawurlencode($this->accountId),
            rawurlencode($this->databaseId)
        );

        $payload = ['sql' => $sql];
        if (!empty($params)) {
            $payload['params'] = array_values($params);
        }
        $jsonBody = json_encode($payload);

        $rawResponse = false;
        $httpCode = 0;

        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_HTTPHEADER => [
                    'Authorization: Bearer ' . $this->apiToken,
                    'Content-Type: application/json',
                ],
                CURLOPT_POSTFIELDS => $jsonBody,
                CURLOPT_TIMEOUT => 15,
            ]);
            $rawResponse = curl_exec($ch);
            if ($rawResponse === false) {
                $this->error = 'cURL error: ' . curl_error($ch);
                curl_close($ch);
                return null;
            }
            $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
        } else {
            $ctx = stream_context_create([
                'http' => [
                    'method' => 'POST',
                    'header' => "Authorization: Bearer {$this->apiToken}\r\nContent-Type: application/json\r\n",
                    'content' => $jsonBody,
                    'timeout' => 15,
                    'ignore_errors' => true,
                ],
            ]);
            $rawResponse = @file_get_contents($url, false, $ctx);
            if ($rawResponse === false) {
                $this->error = 'HTTP request to Cloudflare D1 failed.';
                return null;
            }
        }

        $decoded = json_decode($rawResponse, true);
        if (!is_array($decoded) || empty($decoded['success'])) {
            $errMsg = 'Cloudflare D1 query failed';
            if (!empty($decoded['errors'][0]['message'])) {
                $errMsg = $decoded['errors'][0]['message'];
            } elseif ($httpCode >= 400) {
                $errMsg .= " (HTTP {$httpCode})";
            }
            $this->error = $errMsg;
            return null;
        }

        $this->error = '';
        return $decoded['result'][0] ?? ['results' => [], 'success' => true];
    }

    public function query(string $sql)
    {
        $res = $this->executeD1($sql);
        if ($res === null) {
            return false;
        }

        $trimmed = ltrim($sql);
        if (preg_match('/^(SELECT|PRAGMA|WITH)\b/i', $trimmed)) {
            return new D1Result($res['results'] ?? []);
        }

        return true;
    }

    public function prepare(string $sql): D1Statement
    {
        return new D1Statement($this, $sql);
    }

    public function real_escape_string($value): string
    {
        return str_replace("'", "''", (string)$value);
    }

    public function close(): bool
    {
        return true;
    }
}

function Connect(): D1Connection
{
    $accountId = getenv('CLOUDFLARE_ACCOUNT_ID') ?: ($_ENV['CLOUDFLARE_ACCOUNT_ID'] ?? ($_SERVER['CLOUDFLARE_ACCOUNT_ID'] ?? ''));
    $databaseId = getenv('CLOUDFLARE_D1_DATABASE_ID') ?: ($_ENV['CLOUDFLARE_D1_DATABASE_ID'] ?? ($_SERVER['CLOUDFLARE_D1_DATABASE_ID'] ?? ''));
    $apiToken = getenv('CLOUDFLARE_API_TOKEN') ?: ($_ENV['CLOUDFLARE_API_TOKEN'] ?? ($_SERVER['CLOUDFLARE_API_TOKEN'] ?? ''));

    if ($accountId === '' || $databaseId === '' || $apiToken === '') {
        die('Database configuration error: CLOUDFLARE_ACCOUNT_ID, CLOUDFLARE_D1_DATABASE_ID, and CLOUDFLARE_API_TOKEN environment variables must be set.');
    }

    return new D1Connection($accountId, $databaseId, $apiToken);
}
?>
