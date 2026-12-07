<?php

namespace App\Console\Commands;

use App\Services\Werewolf\WerewolfRoomCleanupService;
use Illuminate\Console\Command;

class CleanupWerewolfRooms extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'werewolf:cleanup-rooms
                            {--dry-run : Report eligible cleanup candidates without mutating the database}
                            {--chunk=50 : Number of candidate rooms processed per chunk}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Expire abandoned Werewolf waiting rooms (48h TTL), delete stale expired rooms (7d grace), and enforce per-owner 5-game + 30-day completed history retention.';

    public function handle(WerewolfRoomCleanupService $cleanupService): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $chunkSize = max(1, (int) $this->option('chunk'));

        $summary = $cleanupService->runCleanup($dryRun, $chunkSize);

        $modeLabel = $dryRun ? 'DRY RUN' : 'EXECUTED';
        $this->info("Werewolf Room Cleanup [{$modeLabel}]");
        $this->line("Waiting room expiration candidates (48h TTL): {$summary['waiting_expired_candidates']}");
        $this->line("Expired room deletion candidates (7d grace): {$summary['expired_deleted_candidates']}");
        $this->line("Completed games retained (per-owner 5 + 30d): {$summary['completed_retained_count']}");
        $this->line("Completed games prunable (> 5 & > 30d): {$summary['completed_prunable_candidates']}");
        $this->line("Total candidates: {$summary['total_candidates']}");

        if (!$dryRun) {
            $this->line("Processed — Waiting expired: {$summary['waiting_expired_processed']}, Expired deleted: {$summary['expired_deleted_processed']}, Completed deleted: {$summary['completed_deleted_processed']}");
        }

        if (!empty($summary['failed_room_ids'])) {
            $this->warn('Failed room IDs: ' . implode(', ', $summary['failed_room_ids']));
            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
