<?php

namespace App\Console\Commands;

use App\Models\MessageAttachment;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Removes chat files nothing points to any more. Files are written to the private disk BEFORE their database row is committed, and a conversation that is deleted takes its
 * `message_attachments` rows with it (cascade) but not the files, so over time `chat/` collects files no message shows.
 *
 * Safe by construction:
 *   - only files under `chat/`, and only files older than the grace period (default 24 hours, never less than 1): a file whose upload is still being saved is never touched;
 *   - a file is deleted only if NO `message_attachments` row has its path, checked again right before the delete;
 *   - `--dry-run` lists what would go and deletes nothing.
 * Rows whose file is missing are only counted and reported: they are evidence of a problem, not litter.
 */
class PruneOrphanedChatAttachments extends Command
{
    protected $signature = 'chat:prune-orphaned-attachments {--dry-run : list the files that would be removed, remove nothing} {--grace=24 : hours a file must be older than before it can be removed (at least 1)}';

    protected $description = 'Remove chat attachment files that no message refers to (older than the grace period)';

    public function handle(): int
    {
        $grace = (int) $this->option('grace');

        if ($grace < 1) {
            $this->error('--grace must be at least 1 (hours): a file that is still being uploaded must not be removed.');

            return self::INVALID;
        }

        $dry = (bool) $this->option('dry-run');
        $disk = Storage::disk('local');
        $cutoff = now()->subHours($grace)->getTimestamp();
        $seen = $removed = $kept = $young = 0;
        $bytes = 0;

        foreach ($disk->allFiles('chat') as $path) {
            if (! str_starts_with($path, 'chat/')) {
                continue;
            }

            $seen++;

            if ($disk->lastModified($path) > $cutoff) {
                $young++;

                continue;
            }

            if (MessageAttachment::where('path', $path)->exists()) {
                $kept++;

                continue;
            }

            $size = $disk->size($path);

            if ($dry) {
                $this->line("would remove {$path} ({$size} bytes)");
            } else {
                // The row could have been made between the first look and now.
                if (MessageAttachment::where('path', $path)->exists()) {
                    $kept++;

                    continue;
                }
                $disk->delete($path);
            }

            $removed++;
            $bytes += $size;
        }

        if (! $dry) {
            $this->removeEmptyFolders($disk);
        }

        $missing = MessageAttachment::query()->pluck('path')->filter(fn ($p) => ! $disk->exists($p))->count();

        $this->info(($dry ? 'Dry run: ' : '')."{$seen} file(s) looked at; ".($dry ? 'would remove' : 'removed')." {$removed} ({$bytes} bytes); {$kept} still in use; {$young} too new (grace {$grace}h).");

        if ($missing > 0) {
            $this->warn("{$missing} attachment row(s) point to a file that is missing: nothing was changed for them, look into it.");
        }

        return self::SUCCESS;
    }

    private function removeEmptyFolders($disk): void
    {
        foreach ($disk->directories('chat') as $dir) {
            if ($disk->allFiles($dir) === [] && $disk->directories($dir) === []) {
                $disk->deleteDirectory($dir);
            }
        }
    }
}
