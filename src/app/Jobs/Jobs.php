<?php
// app/Jobs/Jobs.php — реестр фоновых задач и их запуск (ГОТОВО: менять не нужно).
//
// Тип задачи (строка в очереди) связан с классом, который умеет её выполнять. Чтобы добавить новую операцию в фон,
// создайте класс с методом handle() и добавьте его в handlers().

declare(strict_types=1);

namespace App\Jobs;

use App\Core\Queue;

final class Jobs
{
    // Какой класс выполняет задачу каждого типа.
    public static function handlers(): array
    {
        return [
            'notification' => NotificationJob::class,   // уведомление о смене статуса задачи
            'report'       => ReportJob::class,         // построение отчёта (CSV-файл)
            'demo'         => DemoJob::class,           // учебная задача для экспериментов (bin/queue-demo.php)
        ];
    }

    // Пауза на $seconds секунд: так имитируется медленная работа (отправка письма, построение отчёта). ГОТОВО.
    // Обычный sleep() прерывается сигналом остановки (Ctrl+C), а здесь пауза всегда досиживается до конца,
    // как настоящая работа, которую воркер доделывает перед выходом.
    public static function pause(float $seconds): void
    {
        $end = microtime(true) + $seconds;
        while (microtime(true) < $end) {
            usleep(50_000);
        }
    }

    // Выполняет задачу прямо сейчас. Воркер вызывает этот метод для каждой задачи из очереди.
    // Если тип неизвестен или обработчик бросил исключение, исключение летит дальше: воркер поймёт, что задача не выполнена.
    public static function run(array $job): void
    {
        $class = self::handlers()[$job['type']] ?? null;
        if ($class === null) {
            throw new \RuntimeException('Неизвестный тип задачи: ' . $job['type']);
        }
        (new $class())->handle($job['payload'], $job['id'], (int) ($job['attempts'] ?? 0) + 1);
    }

    public static function synchronous(): bool
    {
        return config('queue')['benchmark'] && ($_SERVER['HTTP_X_QUEUE_MODE'] ?? '') === 'sync';
    }

    public static function dispatch(string $type, array $payload): string
    {
        if (self::synchronous()) {
            $id = bin2hex(random_bytes(8));
            self::run(['id' => $id, 'type' => $type, 'payload' => $payload, 'attempts' => 0]);
            return $id;
        }
        return Queue::push($type, $payload, $type === 'report' ? 'reports' : 'default');
    }
}
