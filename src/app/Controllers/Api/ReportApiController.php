<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Database;
use App\Jobs\Jobs;

final class ReportApiController
{
    public function create(): never
    {
        $user = require_auth();
        $pdo = Database::connection();
        $stmt = $pdo->prepare('INSERT INTO report_requests (user_id) VALUES (:user) RETURNING id');
        $stmt->execute(['user' => $user['id']]);
        $id = (int) $stmt->fetchColumn();
        $stmt->closeCursor();
        $accepted = $this->record((string) $id, $user);
        try {
            $job = Jobs::dispatch('report', ['report_id' => $id]);
        } catch (\Throwable $error) {
            $stmt = $pdo->prepare("UPDATE report_requests SET status = 'failed', error = :error WHERE id = :id");
            $stmt->execute(['id' => $id, 'error' => 'Очередь отчётов недоступна']);
            json_error('Не удалось поставить отчёт в очередь', 503);
        }
        $href = '/api/reports/' . $id;
        header('Location: ' . $href);
        header('X-Job-Id: ' . $job);
        $row = Jobs::synchronous() ? $this->record((string) $id, $user) : $accepted;
        json_response($this->publicRecord($row), 202);
    }

    public function show(string $id): never
    {
        json_response($this->publicRecord($this->record($id, require_auth())));
    }

    public function download(string $id): never
    {
        $row = $this->record($id, require_auth());
        if ($row['status'] !== 'done') {
            json_error('Отчёт ещё не готов', 409);
        }
        $path = BASE_PATH . '/storage/reports/' . basename($row['filename']);
        if (!is_file($path)) {
            json_error('Файл отчёта не найден', 404);
        }
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="report-' . $row['id'] . '.csv"');
        readfile($path);
        exit;
    }

    private function record(string $id, array $user): array
    {
        $number = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 2147483647]]);
        if ($number === false) {
            json_error('Отчёт не найден', 404);
        }
        $stmt = Database::connection()->prepare(
            'SELECT id, user_id, status, filename, rows_count, error, created_at FROM report_requests WHERE id = :id'
        );
        $stmt->execute(['id' => $number]);
        $row = $stmt->fetch();
        if (!$row) {
            json_error('Отчёт не найден', 404);
        }
        if ($row['user_id'] !== $user['id'] && $user['role'] !== 'manager') {
            json_error('Недостаточно прав для просмотра отчёта', 403);
        }
        return $row;
    }

    private function publicRecord(array $row): array
    {
        unset($row['filename']);
        if ($row['status'] === 'done') {
            $row['download_url'] = '/api/reports/' . $row['id'] . '/download';
        }
        return $row;
    }
}
