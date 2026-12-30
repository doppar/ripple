<?php

namespace Doppar\Ripple\Console;

use Doppar\Ripple\FileUpload\FileUploadService;
use Doppar\Ripple\State\SnapshotStore;
use Phaseolies\Console\Schedule\Command;

class CleanupTemporaryFilesCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $name = 'ripple:cleanup';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Delete expired Ripple temporary uploads and stored markup';

    /**
     * Delete expired temporary uploads and expired markup, and report how many uploads were removed.
     *
     * @return int
     */
    public function handle(): int
    {
        return $this->executeWithTiming(function () {
            $deleted = (new FileUploadService())->cleanupOldFiles();
            (new SnapshotStore())->prune();
            $this->displaySuccess("Deleted {$deleted} temporary upload(s).");

            return Command::SUCCESS;
        });
    }
}
