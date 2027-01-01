<?php

namespace App\Console\Commands;

use App\Models\Booking;
use Illuminate\Console\Command;

class ReleaseExpiredHolds extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'parking:release-expired-holds';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Release expired 5-minute temporary slot holds and restore slot availability';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $released = Booking::releaseExpiredHolds();

        if ($released > 0) {
            $this->info("Successfully released {$released} expired parking hold(s).");
        } else {
            $this->line('No expired holds to release.');
        }

        return Command::SUCCESS;
    }
}
