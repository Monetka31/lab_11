<?php
declare(strict_types=1);

namespace App\Controllers\Api;

final class BookingController extends OfficeController
{
    protected const RESOURCE = 'bookings';
    public function summary(): never
    {
        require_role('manager');
        json_response((new \App\Models\CachedOfficeRepository('bookings'))->summary());
    }
}
