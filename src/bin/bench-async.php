<?php
declare(strict_types=1);

$options = getopt('', ['url:', 'n:']);
$base = rtrim($options['url'] ?? 'http://127.0.0.1:8000', '/');
$n = max(1, min(20, (int) ($options['n'] ?? 5)));

function call(string $method, string $path, int $expected, ?array $body = null, ?string $token = null, bool $sync = false): array
{
    global $base;
    $headers = ['Accept: application/json'];
    if ($token !== null) {
        $headers[] = 'Authorization: Bearer ' . $token;
    }
    if ($sync) {
        $headers[] = 'X-Queue-Mode: sync';
    }
    $options = ['method' => $method, 'timeout' => 30, 'ignore_errors' => true];
    if ($body !== null) {
        $headers[] = 'Content-Type: application/json';
        $options['content'] = json_encode($body, JSON_THROW_ON_ERROR);
    }
    $options['header'] = $headers;
    $start = hrtime(true);
    $raw = file_get_contents($base . $path, false, stream_context_create(['http' => $options]));
    $ms = (hrtime(true) - $start) / 1_000_000;
    $status = (int) explode(' ', $http_response_header[0] ?? 'HTTP 0')[1];
    if ($status !== $expected || $raw === false) {
        throw new RuntimeException("$method $path: ожидался $expected, получен $status");
    }
    $map = [];
    foreach ($http_response_header as $line) {
        if (str_contains($line, ':')) {
            [$name, $value] = explode(':', $line, 2);
            $map[strtolower(trim($name))] = trim($value);
        }
    }
    return [json_decode($raw, true, 512, JSON_THROW_ON_ERROR), $ms, $map];
}

function token(string $email): string
{
    return call('POST', '/api/auth/login', 200, ['email' => $email, 'password' => '123456'])[0]['token'];
}

function waitFor(callable $ready): mixed
{
    $deadline = hrtime(true) + 30_000_000_000;
    do {
        $result = $ready();
        if ($result !== null) {
            return $result;
        }
        usleep(100_000);
    } while (hrtime(true) < $deadline);
    throw new RuntimeException('Работа не завершилась за 30 секунд. Проверьте оба воркера.');
}

$manager = token('ivanov@example.com');
$employee = token('smirnova@example.com');
$booking = '/api/bookings/2';
$status = call('GET', $booking, 200, null, $employee)[0]['status'];
$results = ['notification' => ['sync' => [], 'async' => []], 'report' => ['sync' => [], 'async' => []]];
for ($i = 0; $i < $n; $i++) {
    foreach ($i % 2 === 0 ? ['sync', 'async'] : ['async', 'sync'] as $mode) {
        $status = $status === 'confirmed' ? 'new' : 'confirmed';
        $start = hrtime(true);
        [, $response, $headers] = call('PATCH', $booking, 200, ['status' => $status], $employee, $mode === 'sync');
        $job = $headers['x-job-id'] ?? throw new RuntimeException('Сервер не вернул X-Job-Id');
        waitFor(function () use ($manager, $job) {
            $rows = call('GET', '/api/notifications', 200, null, $manager)[0];
            return in_array($job, array_column($rows, 'job_id'), true) ? true : null;
        });
        $results['notification'][$mode][] = ['response_ms' => $response, 'ready_ms' => (hrtime(true) - $start) / 1_000_000];
    }
}
foreach (['sync', 'async'] as $mode) {
    $start = hrtime(true);
    [$record, $response, $headers] = call('POST', '/api/reports', 202, null, $manager, $mode === 'sync');
    $expected = $mode === 'sync' ? 'done' : 'queued';
    if ($record['status'] !== $expected) {
        throw new RuntimeException("Ожидался статус $expected; проверьте QUEUE_BENCHMARK=1");
    }
    $ready = waitFor(function () use ($headers, $manager) {
        $report = call('GET', $headers['location'], 200, null, $manager)[0];
        if ($report['status'] === 'failed') {
            throw new RuntimeException($report['error']);
        }
        return $report['status'] === 'done' ? $report : null;
    });
    $results['report'][$mode][] = [
        'response_ms' => $response, 'ready_ms' => (hrtime(true) - $start) / 1_000_000,
        'rows' => $ready['rows_count'],
    ];
}
echo json_encode($results, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), PHP_EOL;
