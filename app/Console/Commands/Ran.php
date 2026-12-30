<?php

namespace App\Console\Commands;

use App\Support\State;
use Illuminate\Console\Command;

/** Tells the installer whether the cron job is already set up: "yes" when teams:tick ran in the last half hour. */
class Ran extends Command
{
    protected $signature = 'teams:ran';

    protected $description = 'Says whether the scheduled job has run lately';

    public function handle(): int
    {
        $this->line(State::at('tick')?->gt(now()->subMinutes(30)) ? 'yes' : 'no');

        return self::SUCCESS;
    }
}
