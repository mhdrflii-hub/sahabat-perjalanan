<?php

namespace App\Console\Commands;

use App\Models\ActivityLog;
use App\Services\PushNotificationService;
use Illuminate\Console\Command;

class PruneActivityLogs extends Command
{
    protected $signature = 'activity-logs:prune';

    protected $description = 'Hapus activity log lama dan subscription push basi';

    public function handle(PushNotificationService $push): int
    {
        $authDeleted = ActivityLog::query()
            ->whereIn('event', ['auth.login', 'auth.login_failed', 'auth.login_blocked', 'auth.logout'])
            ->where('created_at', '<', now()->subDays(180))->delete();
        $otherDeleted = ActivityLog::query()
            ->where('created_at', '<', now()->subDays(365))->delete();
        // Lewat service agar setiap subscription basi yang dihapus
        // tercatat di audit trail.
        $pushDeleted = $push->pruneStale();
        $this->info("Activity log auth terhapus: {$authDeleted}; lainnya: {$otherDeleted}; push basi: {$pushDeleted}.");

        return self::SUCCESS;
    }
}
