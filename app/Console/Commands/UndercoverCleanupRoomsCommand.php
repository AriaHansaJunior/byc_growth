<?php

namespace App\Console\Commands;

use App\Services\Undercover\RoomLifecycleService;
use Illuminate\Console\Command;

class UndercoverCleanupRoomsCommand extends Command
{
    protected $signature = 'undercover:cleanup-rooms';

    protected $description = 'Expire inactive Undercover rooms and prune old completed games beyond UC-OQ-03 retention limits.';

    public function handle(RoomLifecycleService $lifecycleService): int
    {
        $summary = $lifecycleService->runCleanup();

        $this->info(sprintf(
            'Undercover cleanup complete: expired_waiting=%d, expired_inactive=%d, pruned_games=%d, deleted_rooms=%d.',
            $summary['expired_waiting_rooms'],
            $summary['expired_inactive_rooms'],
            $summary['pruned_completed_games'],
            $summary['deleted_rooms']
        ));

        return self::SUCCESS;
    }
}
