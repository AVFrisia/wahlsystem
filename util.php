<?php

declare(strict_types=1);

require_once __DIR__ . '/vendor/autoload.php';

// Hardened session handling. Cookies: secure, httponly, samesite=Lax.
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'domain' => '',
    'secure' => true,
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

if (!isset($_ENV['WAHL_DEVELOPMENT']) && empty($_SERVER['HTTPS']) && $_SERVER['SERVER_NAME'] !== 'localhost') {
    header('Location: https://' . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI']);
    exit();
}

define('VOTE_DIR', sys_get_temp_dir() . '/wahlsystem');
define('PIN_LENGTH', 4);
define('VOTE_TYPES', ['grade', 'binary', 'text']);
define('GRADE_RANGE', [1, 2, 3, 4, 5]);

/**
 * Generate a cryptographically secure PIN.
 */
function pin(int $length = PIN_LENGTH): string
{
    if ($length < 1) {
        throw new InvalidArgumentException('PIN length must be at least 1');
    }
    $pin = '';
    for ($i = 0; $i < $length; $i++) {
        $pin .= random_int(0, 9);
    }
    return $pin;
}

/**
 * Return the filesystem path for a vote file. Rejects unsafe PINs.
 */
function vote_path(string $pin): string
{
    if (!preg_match('/^[0-9]+$/', $pin)) {
        throw new InvalidArgumentException('Invalid PIN format');
    }
    if (!is_dir(VOTE_DIR) && !mkdir(VOTE_DIR, 0700, true) && !is_dir(VOTE_DIR)) {
        throw new RuntimeException('Cannot create vote directory');
    }
    return VOTE_DIR . DIRECTORY_SEPARATOR . $pin . '.json';
}

/**
 * Retrieve vote data for a PIN. Returns null when the vote does not exist.
 */
function get_vote(string $pin): ?array
{
    try {
        $file = vote_path($pin);
    } catch (InvalidArgumentException $e) {
        return null;
    }

    if (!file_exists($file)) {
        return null;
    }

    $json = file_get_contents($file);
    if ($json === false) {
        return null;
    }

    $data = json_decode($json, true);
    if (json_last_error() !== JSON_ERROR_NONE || !is_array($data)) {
        return null;
    }

    return $data;
}

/**
 * Save vote data atomically with restricted (0600) permissions.
 */
function save_vote(array $vote): void
{
    $pin = $vote['pin'] ?? null;
    if (!is_string($pin) || !preg_match('/^[0-9]+$/', $pin)) {
        throw new InvalidArgumentException('Invalid vote PIN');
    }

    $file = vote_path($pin);
    $json = json_encode($vote, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if ($json === false) {
        throw new RuntimeException('Failed to encode vote data');
    }

    // Atomic write: write to temp file, chmod, then rename into place.
    $tempFile = $file . '.tmp.' . uniqid('', true);
    if (file_put_contents($tempFile, $json, LOCK_EX) === false) {
        throw new RuntimeException('Failed to write temp file');
    }
    chmod($tempFile, 0600);
    if (!rename($tempFile, $file)) {
        unlink($tempFile);
        throw new RuntimeException('Failed to rename temp file');
    }
}

/**
 * Initialize a new vote. Fails if the vote already exists.
 */
function initialize_vote(string $pin, string $description, string $type): void
{
    if (!preg_match('/^[0-9]+$/', $pin)) {
        throw new InvalidArgumentException('Invalid PIN format');
    }
    if (!in_array($type, VOTE_TYPES, true)) {
        throw new InvalidArgumentException('Invalid vote type');
    }
    if (mb_strlen($description) > 255) {
        throw new InvalidArgumentException('Description too long');
    }

    $file = vote_path($pin);
    if (file_exists($file)) {
        throw new RuntimeException('already exists');
    }

    $vote_data = [
        'pin' => $pin,
        'description' => trim($description),
        'type' => $type,
        'votes' => [],
    ];
    save_vote($vote_data);
}

/**
 * Append a vote to the vote file.
 */
function append_vote(string $pin, mixed $vote_contents): void
{
    $vote = get_vote($pin);
    if ($vote === null) {
        throw new RuntimeException('Vote not found');
    }

    $parsed = parse_vote_content($vote['type'], $vote_contents);

    $vote_entry = [
        'time' => time(),
        'ip' => hash('sha256', $_SERVER['REMOTE_ADDR'] ?? ''),
        'session-id' => session_id(),
        'contents' => $parsed,
    ];

    $vote['votes'][] = $vote_entry;
    save_vote($vote);
}

/**
 * Parse and validate vote content based on vote type.
 */
function parse_vote_content(string $type, mixed $vote_contents): int|string|bool|null
{
    return match ($type) {
        'grade' => validate_grade_vote($vote_contents),
        'binary' => validate_binary_vote($vote_contents),
        'text' => validate_text_vote($vote_contents),
        default => throw new InvalidArgumentException('Unknown vote type'),
    };
}

function validate_grade_vote(mixed $content): int
{
    $grade = (int) $content;
    if (!in_array($grade, GRADE_RANGE, true)) {
        throw new InvalidArgumentException('Grade must be between 1 and 5');
    }
    return $grade;
}

function validate_binary_vote(mixed $content): bool|null
{
    if ($content === 'NULL' || $content === null) {
        return null;
    }
    $value = (int) $content;
    if (!in_array($value, [0, 1], true)) {
        throw new InvalidArgumentException('Binary vote must be 0 or 1');
    }
    return (bool) $value;
}

function validate_text_vote(mixed $content): string
{
    if (!is_string($content)) {
        throw new InvalidArgumentException('Text vote must be a string');
    }
    $trimmed = trim($content);
    if (mb_strlen($trimmed) > 1000) {
        throw new InvalidArgumentException('Text vote too long');
    }
    if ($trimmed === '') {
        throw new InvalidArgumentException('Text vote cannot be empty');
    }
    return $trimmed;
}

/**
 * Check if the current session has already voted on this PIN.
 */
function has_voted(string $pin): bool
{
    try {
        $votedata = get_vote($pin);
    } catch (Exception $e) {
        return false;
    }

    if ($votedata === null || empty($votedata['votes'])) {
        return false;
    }

    $target = session_id();
    foreach ($votedata['votes'] as $vote) {
        if (($vote['session-id'] ?? null) === $target) {
            return true;
        }
    }
    return false;
}

/**
 * Generate a CSRF token (stored in the session).
 */
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Validate a submitted CSRF token.
 */
function validate_csrf(?string $token): bool
{
    if (empty($_SESSION['csrf_token']) || $token === null) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Get the client IP address, considering proxy headers when present.
 */
function get_client_ip(): string
{
    $headers = ['HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP', 'REMOTE_ADDR'];
    foreach ($headers as $header) {
        if (!empty($_SERVER[$header])) {
            $ip = trim(explode(',', (string) $_SERVER[$header])[0]);
            if (filter_var($ip, FILTER_VALIDATE_IP)) {
                return $ip;
            }
        }
    }
    return '0.0.0.0';
}

/**
 * Build a human-readable majority string.
 */
function getMaj(int $votes, int $total): string
{
    if ($votes === $total) {
        return 'Einstimmige Mehrheit';
    }
    if ($votes === 0 || $total === 0) {
        return 'Keine Stimmen';
    }

    $gcd = static function (int $a, int $b): int {
        while ($b !== 0) {
            $tmp = $b;
            $b = $a % $b;
            $a = $tmp;
        }
        return $a;
    };
    $divisor = $gcd($votes, $total);
    return ($votes / $divisor) . '/' . ($total / $divisor) . ' Mehrheit';
}