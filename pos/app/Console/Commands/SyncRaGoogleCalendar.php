<?php

namespace App\Console\Commands;

use App\Services\Connections\RaGoogleCalendar;
use Illuminate\Console\Command;

class SyncRaGoogleCalendar extends Command
{
    protected $signature = 'ra:google-calendar-sync';
    protected $description = 'Copy booked appointments to connected Google Calendars (does nothing while RA_GOOGLE_CALENDAR is off).';

    public function handle(): int
    {
        $n = RaGoogleCalendar::sync();
        $this->info("Added {$n['added']}, updated {$n['updated']}, removed {$n['removed']}, unchanged {$n['unchanged']}, failed {$n['failed']}.");
        return self::SUCCESS;
    }
}
