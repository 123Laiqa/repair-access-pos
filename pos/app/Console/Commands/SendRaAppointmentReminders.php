<?php

namespace App\Console\Commands;

use App\Services\Website\RaAppointments;
use Illuminate\Console\Command;

class SendRaAppointmentReminders extends Command
{
    protected $signature = 'ra:appointment-reminders';
    protected $description = 'Email reminders for website booking appointments (does nothing while RA_APPOINTMENT_TOOLS is off).';

    public function handle(): int
    {
        $c = RaAppointments::sendReminders();
        $this->info("Reminders sent: {$c['sent']}, failed: {$c['failed']}");
        return self::SUCCESS;
    }
}
