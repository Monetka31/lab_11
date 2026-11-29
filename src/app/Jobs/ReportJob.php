<?php
declare(strict_types=1);

namespace App\Jobs;

use App\Core\Database;

final class ReportJob
{
    public function handle(array $payload, string $jobId, int $attempt): void
    {
        $id = (int) $payload['report_id'];
        $pdo = Database::connection();
        $claim = $pdo->prepare(
            "UPDATE report_requests SET status = 'processing', error = NULL
             WHERE id = :id AND status IN ('queued', 'processing') RETURNING id"
        );
        $claim->execute(['id' => $id]);
        if ($claim->fetchColumn() === false) {
            return;
        }
        $claim->closeCursor();

        $directory = BASE_PATH . '/storage/reports';
        $filename = "report-$id-$jobId.csv";
        $temp = $directory . '/' . $filename . '.part';
        $handle = null;
        try {
            $handle = fopen($temp, 'wb');
            if ($handle === false || fwrite($handle, "\xEF\xBB\xBF") !== 3) {
                throw new \RuntimeException('Не удалось открыть файл отчёта');
            }
            $this->write($handle, ['Номер', 'Рабочее место', 'Сотрудник', 'Дата', 'Период', 'Статус']);
            $rows = $pdo->query(
                'SELECT b.id, w.title, e.name, b.booking_date, b.time_slot, b.status
                 FROM bookings b JOIN workspaces w ON w.id = b.workspace_id
                 JOIN employees e ON e.id = b.employee_id ORDER BY b.id'
            );
            $count = 0;
            while ($row = $rows->fetch(\PDO::FETCH_NUM)) {
                $this->write($handle, $row);
                $count++;
            }
            if (!fclose($handle)) {
                throw new \RuntimeException('Не удалось закрыть отчёт');
            }
            $handle = null;
            if (!rename($temp, $directory . '/' . $filename)) {
                throw new \RuntimeException('Не удалось опубликовать отчёт');
            }
            $stmt = $pdo->prepare(
                "UPDATE report_requests SET status = 'done', filename = :file, rows_count = :count
                 WHERE id = :id"
            );
            $stmt->execute(['id' => $id, 'file' => $filename, 'count' => $count]);
        } catch (\Throwable $error) {
            if (is_resource($handle)) {
                fclose($handle);
            }
            if (is_file($temp)) {
                unlink($temp);
            }
            $stmt = $pdo->prepare('UPDATE report_requests SET status = :status, error = :error WHERE id = :id');
            $stmt->execute([
                'id' => $id, 'status' => $attempt < config('queue')['max_attempts'] ? 'queued' : 'failed',
                'error' => 'Не удалось сформировать CSV',
            ]);
            throw $error;
        }
    }

    private function write($handle, array $row): void
    {
        foreach ($row as &$cell) {
            if (is_string($cell) && preg_match('/^\s*[=+\-@]|^[\t\r\n]/u', $cell)) {
                $cell = "'" . $cell;
            }
        }
        unset($cell);
        if (fputcsv($handle, $row, ';', '"', '') === false) {
            throw new \RuntimeException('Не удалось записать строку CSV');
        }
    }
}
