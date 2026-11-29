<?php
// config/app.php — настройки приложения. Файл возвращает массив.

return [
    'name'         => 'Бронирование рабочих мест',   // название системы
    'debug'        => false,               // true — в ответе 500 показывается текст ошибки (только при разработке!)
    'token_ttl'    => 7200,               // срок жизни токена входа, секунд (2 часа)
    'cors_origins' => [],                 // адреса клиентов с ДРУГОГО origin, которым разрешён доступ к API
                                          // (пример: ['http://localhost:5500']); для клиента с того же адреса не нужно

    // Подключение к PostgreSQL. Значения можно переопределить переменными окружения, например:
    //   DB_PORT=5433 php -S localhost:8000 -t public
    // (в рабочей системе пароль хранится не в коде, а в переменных окружения или в файле .env вне репозитория)
    'cache' => [
        'enabled' => getenv('CACHE_ENABLED') !== '0',
        'benchmark' => getenv('CACHE_BENCHMARK') === '1',
        'host' => getenv('REDIS_HOST') ?: '127.0.0.1',
        'port' => (int) (getenv('REDIS_PORT') ?: 6381),
        'timeout' => 0.5,
        'prefix' => getenv('CACHE_PREFIX') ?: 'office11-cache:',
    ],
    'queue' => [
        'host' => getenv('REDIS_HOST') ?: '127.0.0.1',
        'port' => (int) (getenv('REDIS_PORT') ?: 6381),
        'prefix' => getenv('QUEUE_PREFIX') ?: 'office11:',
        'timeout' => 0.5,
        'read_timeout' => 4.0,
        'max_attempts' => 3,
        'backoff' => 2,
        'benchmark' => getenv('QUEUE_BENCHMARK') === '1',
    ],
    'db' => [
        'host'     => getenv('DB_HOST') ?: '127.0.0.1',
        'port'     => (int) (getenv('DB_PORT') ?: 5435),
        'name'     => getenv('DB_NAME') ?: 'office_queue',
        'user'     => getenv('DB_USER') ?: 'postgres',
        'password' => getenv('DB_PASSWORD') ?: 'secret',
    ],
];
