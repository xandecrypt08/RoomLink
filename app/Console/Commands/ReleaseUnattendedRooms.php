<?php

namespace App\Console\Commands;

use App\Actions\ReleaseUnattendedRooms as ReleaseUnattendedRoomsAction;
use Illuminate\Console\Command;

class ReleaseUnattendedRooms extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'roomlink:release-unattended-rooms';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Log classes nobody started within the grace period as not started and release their rooms';

    /**
     * Execute the console command.
     */
    public function handle(ReleaseUnattendedRoomsAction $releaseUnattendedRooms): int
    {
        $this->info("Released {$releaseUnattendedRooms->handle()} unattended room(s).");

        return self::SUCCESS;
    }
}
