<?php
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    header('Access-Control-Allow-Methods: POST, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type');
    http_response_code(204);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'method_not_allowed']);
    exit;
}

$configPath = __DIR__ . '/config.php';
if (!is_file($configPath)) {
    http_response_code(500);
    echo json_encode([
        'ok' => false,
        'error' => 'config_missing',
        'hint' => 'Создайте api/config.php из config.example.php',
    ]);
    exit;
}

$config = require $configPath;
$token = trim($config['bot_token'] ?? '');
$chatId = trim((string)($config['chat_id'] ?? ''));
$siteName = trim($config['site_name'] ?? 'Мужской стратегический совет');

if ($token === '' || str_contains($token, 'ABCdef') || $chatId === '' || $chatId === '123456789') {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'config_not_configured']);
    exit;
}

$raw = file_get_contents('php://input');
$data = json_decode($raw, true);
if (!is_array($data)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'invalid_json']);
    exit;
}

$name = trim((string)($data['name'] ?? ''));
$phone = trim((string)($data['phone'] ?? ''));
$business = trim((string)($data['business'] ?? ''));
$request = trim((string)($data['request'] ?? ''));
$page = trim((string)($data['page'] ?? ''));

if ($name === '' || $phone === '') {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'invalid_fields']);
    exit;
}

if (mb_strlen($name) > 120 || mb_strlen($phone) > 60 || mb_strlen($business) > 200 || mb_strlen($request) > 2000) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'field_too_long']);
    exit;
}

$host = $_SERVER['HTTP_HOST'] ?? 'сайт';
if ($page !== '') {
    $parsed = parse_url($page);
    if (!empty($parsed['host'])) {
        $host = $parsed['host'];
    }
}

$businessLine = $business !== '' ? $business : 'не указан';
$requestLine = $request !== '' ? $request : 'не указан';

$text = "📩 Заявка: {$siteName}\n\n"
    . "🌐 Сайт: {$host}\n"
    . "👤 Имя: {$name}\n"
    . "📞 Телефон: {$phone}\n"
    . "💼 Бизнес: {$businessLine}\n"
    . "❓ Запрос: {$requestLine}\n\n"
    . "🕐 " . date('d.m.Y, H:i');

$url = 'https://api.telegram.org/bot' . $token . '/sendMessage';
$payload = [
    'chat_id' => $chatId,
    'text' => $text,
    'disable_web_page_preview' => 'true',
];

$response = tg_post($url, $payload);
if ($response === false) {
    http_response_code(502);
    echo json_encode(['ok' => false, 'error' => 'telegram_unreachable']);
    exit;
}

$result = json_decode($response, true);
if (empty($result['ok'])) {
    http_response_code(502);
    echo json_encode([
        'ok' => false,
        'error' => 'telegram_error',
        'detail' => $result['description'] ?? 'unknown',
    ]);
    exit;
}

echo json_encode(['ok' => true]);

function tg_post(string $url, array $payload): string|false
{
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query($payload),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);
        $response = curl_exec($ch);
        curl_close($ch);
        return $response !== false ? $response : false;
    }

    $ctx = stream_context_create([
        'http' => [
            'method' => 'POST',
            'header' => "Content-Type: application/x-www-form-urlencoded\r\n",
            'content' => http_build_query($payload),
            'timeout' => 15,
            'ignore_errors' => true,
        ],
    ]);

    $response = @file_get_contents($url, false, $ctx);
    return $response !== false ? $response : false;
}
