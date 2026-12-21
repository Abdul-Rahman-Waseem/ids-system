<?php
declare(strict_types=1);

use App\Api;
use App\Db;
use App\InferenceClient;

require dirname(__DIR__) . '/vendor/autoload.php';

// CORS: the frontend runs on a different origin (another container/port).
header('Access-Control-Allow-Origin: ' . (getenv('CORS_ORIGIN') ?: '*'));
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Content-Type: application/json');

$method = $_SERVER['REQUEST_METHOD'];
if ($method === 'OPTIONS') {
    http_response_code(204);
    exit;
}

$path = (string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$decoded = json_decode((string) file_get_contents('php://input'), true);
$body = is_array($decoded) ? $decoded : [];
$auth = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
$token = str_starts_with($auth, 'Bearer ') ? substr($auth, 7) : null;

$api = new Api(
    Db::connect(getenv('DB_PATH') ?: '/tmp/app.sqlite'),
    new InferenceClient(getenv('INFERENCE_URL') ?: 'http://127.0.0.1:8000')
);
[$status, $data] = $api->handle($method, $path, $body, $token);

http_response_code($status);
echo json_encode($data);
