<?php

namespace App\Console\Commands;

use App\Models\Appointment;
use Illuminate\Console\Command;

class MarkNoShowAppointments extends Command
{
    protected $signature = 'appointments:mark-no-shows';

    protected $description = 'Automatically mark confirmed or rescheduled appointments as no-show 1 hour past their scheduled time.';

    public function handle(): int
    {
        $count = Appointment::markExpiredAsNoShow();

        $this->info("Marked {$count} overdue appointment(s) as no-show.");

        return self::SUCCESS;
    }
}
