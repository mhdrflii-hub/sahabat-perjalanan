<?php

namespace App\Console\Commands;

use App\Models\ActivityLog;
use App\Models\PushSubscription;
use Illuminate\Console\Command;

class PruneActivityLogs extends Command
{
    protected $signature = 'activity-logs:prune';

    protected $description = 'Hapus activity log lama dan subscription push basi';

    public function handle(): int
    {
        $authDeleted = ActivityLog::query()
            ->whereIn('event', ['auth.login', 'auth.login_failed', 'auth.login_blocked', 'auth.logout'])
            ->where('created_at', '<', now()->subDays(180))->delete();
        $otherDeleted = ActivityLog::query()
            ->where('created_at', '<', now()->subDays(365))->delete();
        $pushDeleted = PushSubscription::query()
            ->where(fn ($q) => $q->where('last_used_at', '<', now()->subDays(180))
                ->orWhere(fn ($unused) => $unused->whereNull('last_used_at')
                    ->where('created_at', '<', now()->subDays(180))))
            ->delete();
        $this->info("Activity log auth terhapus: {$authDeleted}; lainnya: {$otherDeleted}; push basi: {$pushDeleted}.");

        return self::SUCCESS;
    }
}
