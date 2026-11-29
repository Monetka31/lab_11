<?php
declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));
define('APP_PATH', BASE_PATH . '/app');
require APP_PATH . '/autoload.php';
require APP_PATH . '/helpers.php';

use App\Core\Cache;

$options = getopt('', ['url:', 'requests:']);
$base = rtrim($options['url'] ?? 'http://127.0.0.1:8000', '/');
$count = max(10, (int) ($options['requests'] ?? 40));

function request(string $url, array $headers, ?array $body = null): array
{
    $http = ['header' => $headers, 'timeout' => 15, 'ignore_errors' => true];
    if ($body !== null) {
        $http['method'] = 'POST';
        $http['header'][] = 'Content-Type: application/json';
        $http['content'] = json_encode($body);
    }
    $start = hrtime(true);
    $text = @file_get_contents($url, false, stream_context_create(['http' => $http]));
    $ms = (hrtime(true) - $start) / 1_000_000;
    if ($text === false || !preg_match('#^HTTP/\S+ 200\b#', $http_response_header[0] ?? '')) {
        throw new RuntimeException('Ошибка запроса ' . $url . ' — ' . ($http_response_header[0] ?? 'нет ответа'));
    }
    $cache = '';
    foreach ($http_response_header as $line) {
        if (str_starts_with(strtolower($line), 'x-cache:')) {
            $cache = trim(substr($line, 8));
        }
    }
    return [$text, $ms, $cache];
}

function stats(array $times): array
{
    sort($times);
    $n = count($times);
    $mean = array_sum($times) / $n;
    return ['mean' => $mean, 'p95' => $times[(int) ceil(0.95 * $n) - 1], 'rps' => 1000 / $mean];
}

[$login] = request($base . '/api/auth/login', [], ['email' => 'ivanov@example.com', 'password' => '123456']);
$auth = ['Authorization: Bearer ' . json_decode($login, true, 512, JSON_THROW_ON_ERROR)['token']];
$scenarios = [
    'workspaces' => '/api/workspaces',
    'booking' => '/api/bookings/1',
    'latest' => '/api/bookings?sort=newest&limit=100',
    'search' => '/api/bookings?q=' . rawurlencode('Тестовое место 477') . '&sort=date&limit=100',
    'report' => '/api/reports/bookings',
];
$results = [];
foreach ($scenarios as $name => $path) {
    Cache::flushApp();
    [$body, $cold, $first] = request($base . $path, $auth);
    if ($first !== 'MISS') {
        throw new RuntimeException("Ожидался MISS для $name, получен $first");
    }
    $times = ['on' => [], 'off' => []];
    for ($i = 0; $i < $count; $i++) {
        // Чередую порядок, чтобы одна серия не получала постоянное преимущество.
        foreach ($i % 2 === 0 ? ['off', 'on'] : ['on', 'off'] as $mode) {
            $headers = $mode === 'off' ? [...$auth, 'X-Cache-Mode: off'] : $auth;
            $expected = $mode === 'off' ? 'BYPASS' : 'HIT';
            [$response, $ms, $actual] = request($base . $path, $headers);
            if ($actual !== $expected || $response !== $body) {
                throw new RuntimeException("$name: ожидался $expected и тот же ответ, получен $actual");
            }
            $times[$mode][] = $ms;
        }
    }
    $results[$name] = ['path' => $path, 'cold_ms' => $cold, 'off' => stats($times['off']), 'on' => stats($times['on']), 'statuses' => 'MISS → HIT; BYPASS'];
}
echo json_encode(['per_mode' => $count, 'scenarios' => $results], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), PHP_EOL;
