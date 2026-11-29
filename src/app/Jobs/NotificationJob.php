<?php
declare(strict_types=1);

namespace App\Jobs;

use App\Core\Database;

final class NotificationJob
{
    public function handle(array $payload, string $jobId, int $attempt): void
    {
        Jobs::pause(2); // Учебная имитация задержки доставки уведомления.
        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            'INSERT INTO notifications (job_id, user_id, booking_id, message)
             SELECT :job, id, :booking, :message FROM users
             WHERE role = :role AND id <> :actor
             ON CONFLICT (job_id, user_id) DO NOTHING'
        );
        $stmt->execute([
            'job' => $jobId, 'booking' => $payload['booking_id'], 'actor' => $payload['actor_id'],
            'role' => 'manager',
            'message' => sprintf('Бронь №%d (%s): %s → %s', $payload['booking_id'],
                $payload['workspace'], $payload['old_status'], $payload['status']),
        ]);
    }
}
