<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Database;

final class NotificationApiController
{
    public function index(): never
    {
        $user = require_auth();
        $stmt = Database::connection()->prepare(
            'SELECT id, job_id, booking_id, message, created_at
             FROM notifications WHERE user_id = :id ORDER BY id DESC'
        );
        $stmt->execute(['id' => $user['id']]);
        json_response($stmt->fetchAll());
    }
}
