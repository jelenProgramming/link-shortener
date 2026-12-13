<?php

namespace App\Console\Commands;

use App\Models\Click;
use Illuminate\Console\Command;

class PruneOldClicks extends Command
{
    protected $signature = 'clicks:prune {--days=90 : Retention window in days}';

    protected $description = 'Delete click records older than the retention window';

    public function handle(): int
    {
        $days = (int) $this->option('days');
        $deleted = Click::where('created_at', '<', now()->subDays($days))->delete(); // one delete query, not a loop over models

        $this->info("Pruned {$deleted} click(s) older than {$days} days.");

        return self::SUCCESS;
    }
}
