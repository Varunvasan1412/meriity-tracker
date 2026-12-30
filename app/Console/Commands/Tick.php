<?php

namespace App\Console\Commands;

use App\Models\Alert;
use App\Support\Alerts;
use App\Support\Briefing;
use App\Support\Recurring;
use App\Support\State;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Everything that happens on its own. Hostinger's cron job runs this every 5 minutes (see SETUP.md). Each part is safe
 * to run again, and one part failing doesn't stop the others.
 */
class Tick extends Command
{
    protected $signature = 'teams:tick';

    protected $description = 'Creates recurring tasks, sends alerts and the morning email';

    public function handle(Recurring $recurring, Briefing $briefing): int
    {
        if (app()->isDownForMaintenance()) {
            return self::SUCCESS; // an update is changing the tables
        }
        $lock = Cache::lock('teams-tick', 600);
        if (! $lock->get()) {
            $this->line('Another run is still working.');

            return self::SUCCESS;
        }
        $failed = false;
        try {
            foreach ([
                'recurring tasks' => fn () => $recurring->run(),
                'morning emails' => fn () => $briefing->morning(),
                'report reminders' => fn () => $briefing->reports(),
                'alert emails' => fn () => Alerts::email(),
                'WhatsApp messages' => fn () => Alerts::whatsApp(),
                'old alerts removed' => fn () => Alert::where('created_at', '<', now()->subDays(90))->delete(),
            ] as $what => $do) {
                try {
                    if ($n = $do()) {
                        $this->line("$what: $n");
                    }
                } catch (Throwable $e) {
                    report($e);
                    $failed = true;
                    State::set('tick.error', mb_substr("$what: ".$e->getMessage(), 0, 290));
                    $this->error("$what: ".$e->getMessage());
                }
            }
            State::set('tick', $failed ? 'failed' : 'ok');
        } finally {
            $lock->release();
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
