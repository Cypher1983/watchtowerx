<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\EmailMailbox;
use App\Services\EmailMonitorService;
use App\Services\EmailProcessedService;
use Illuminate\Console\Command;

class MonitorEmailMailboxes extends Command
{
    protected $signature = 'email:monitor-mailboxes
                            {--mailbox= : Process only the mailbox with this name}
                            {--skip-existing : Mark the messages already waiting as handled without forwarding them (run once before switching monitoring on)}';

    protected $description = 'Process all active email mailboxes using configured routing rules';

    public function __construct(
        private readonly EmailMonitorService $emailMonitorService,
        private readonly EmailProcessedService $emailProcessedService,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $query = EmailMailbox::active()->with(['routingRules.fieldExtractions', 'routingRules.telegramConfig']);

        if ($this->option('mailbox')) {
            $query->where('name', $this->option('mailbox'));
        }

        $mailboxes = $query->get();

        if ($mailboxes->isEmpty()) {
            $this->warn('No active mailboxes found.');

            return self::SUCCESS;
        }

        $failed = 0;

        foreach ($mailboxes as $mailbox) {
            $this->info("Processing mailbox: {$mailbox->name}");

            try {
                if ($this->option('skip-existing')) {
                    $skipped = $this->emailMonitorService->skipExisting($mailbox);
                    $this->line("  → {$skipped} waiting message(s) marked handled, none forwarded.");

                    continue;
                }

                $count = $this->emailMonitorService->processMailbox($mailbox);

                if ($count > 0) {
                    $this->emailProcessedService->recordEmailProcessed($count);
                }

                $this->line("  → {$count} message(s) processed.");
            } catch (\Throwable $e) {
                report($e);
                $this->error("  ✗ Failed: {$e->getMessage()}");
                $failed++;
            }
        }

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
