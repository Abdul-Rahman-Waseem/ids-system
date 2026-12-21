<?php
declare(strict_types=1);

namespace App;

use PDO;

/**
 * Tiny REST API. handle() returns [status, body] so it is easy to unit test.
 * $infer is a callable that sends one flow record to the Python model service
 * and returns its prediction (injected so tests can fake it).
 */
final class Api
{
    /** @var callable */
    private $infer;

    public function __construct(private PDO $db, callable $infer)
    {
        $this->infer = $infer;
    }

    /**
     * @param array<string, mixed> $body
     * @return array{0: int, 1: array<mixed>}
     */
    public function handle(string $method, string $path, array $body = [], ?string $token = null): array
    {
        $path = '/' . trim($path, '/');

        if ($method === 'GET' && $path === '/api/health') {
            return $this->health();
        }
        if ($method === 'POST' && $path === '/api/register') {
            return $this->register($body);
        }
        if ($method === 'POST' && $path === '/api/login') {
            return $this->login($body);
        }

        // everything below needs a logged-in user
        $userId = $this->userIdFromToken($token);
        if ($userId === null) {
            return [401, ['error' => 'Login required']];
        }
        if ($method === 'POST' && $path === '/api/predict') {
            return $this->predict($userId, $body);
        }
        if ($method === 'GET' && $path === '/api/history') {
            $stmt = $this->db->prepare('SELECT id, class, confidence, created_at FROM predictions WHERE user_id = ? ORDER BY id DESC LIMIT 50');
            $stmt->execute([$userId]);
            return [200, $stmt->fetchAll()];
        }
        if ($method === 'GET' && preg_match('#^/api/history/(\d+)$#', $path, $m)) {
            return $this->historyDetail($userId, (int) $m[1]);
        }
        return [404, ['error' => 'Not found']];
    }

    /** @return array{0: int, 1: array<mixed>} */
    private function health(): array
    {
        try {
            ($this->infer)(null); // null = ask the model service for its health
            return [200, ['api' => 'ok', 'inference' => 'ok']];
        } catch (\Throwable $e) {
            return [503, ['api' => 'ok', 'inference' => 'down']];
        }
    }

    /**
     * @param array<string, mixed> $body
     * @return array{0: int, 1: array<mixed>}
     */
    private function register(array $body): array
    {
        $email = trim((string) ($body['email'] ?? ''));
        $password = (string) ($body['password'] ?? '');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 6) {
            return [422, ['error' => 'Valid email and password (min 6 chars) required']];
        }
        $stmt = $this->db->prepare('SELECT id FROM users WHERE email = ?');
        $stmt->execute([$email]);
        if ($stmt->fetch()) {
            return [409, ['error' => 'Email already registered']];
        }
        $this->db->prepare('INSERT INTO users (email, password_hash) VALUES (?, ?)')
            ->execute([$email, password_hash($password, PASSWORD_DEFAULT)]);
        return [201, ['message' => 'Registered']];
    }

    /**
     * @param array<string, mixed> $body
     * @return array{0: int, 1: array<mixed>}
     */
    private function login(array $body): array
    {
        $stmt = $this->db->prepare('SELECT * FROM users WHERE email = ?');
        $stmt->execute([trim((string) ($body['email'] ?? ''))]);
        $user = $stmt->fetch();
        if (!$user || !password_verify((string) ($body['password'] ?? ''), $user['password_hash'])) {
            return [401, ['error' => 'Invalid credentials']];
        }
        $token = bin2hex(random_bytes(16));
        $this->db->prepare('UPDATE users SET token = ? WHERE id = ?')->execute([$token, $user['id']]);
        return [200, ['token' => $token]];
    }

    private function userIdFromToken(?string $token): ?int
    {
        if (!$token) {
            return null;
        }
        $stmt = $this->db->prepare('SELECT id FROM users WHERE token = ?');
        $stmt->execute([$token]);
        $id = $stmt->fetchColumn();
        return $id === false ? null : (int) $id;
    }

    /**
     * @param array<string, mixed> $flow
     * @return array{0: int, 1: array<mixed>}
     */
    private function predict(int $userId, array $flow): array
    {
        // proto and state are required; every other field must be a number (missing ones default to 0 in the model service)
        foreach (['proto', 'state'] as $field) {
            if (!isset($flow[$field]) || !is_string($flow[$field]) || $flow[$field] === '') {
                return [422, ['error' => "Field '$field' is required"]];
            }
        }
        foreach ($flow as $key => $value) {
            if (!in_array($key, ['proto', 'service', 'state'], true) && !is_numeric($value)) {
                return [422, ['error' => "Field '$key' must be numeric"]];
            }
        }

        try {
            $result = ($this->infer)($flow);
        } catch (\Throwable $e) {
            return [502, ['error' => 'Model service unavailable']];
        }

        $this->db->prepare('INSERT INTO predictions (user_id, input, class, confidence, created_at) VALUES (?, ?, ?, ?, ?)')
            ->execute([$userId, json_encode($flow), $result['class'], $result['confidence'], gmdate('c')]);
        return [200, ['id' => (int) $this->db->lastInsertId()] + $result];
    }

    /** @return array{0: int, 1: array<mixed>} */
    private function historyDetail(int $userId, int $id): array
    {
        $stmt = $this->db->prepare('SELECT * FROM predictions WHERE id = ? AND user_id = ?');
        $stmt->execute([$id, $userId]);
        $row = $stmt->fetch();
        if (!$row) {
            return [404, ['error' => 'Prediction not found']];
        }
        $row['input'] = json_decode($row['input'], true);
        return [200, $row];
    }
}
