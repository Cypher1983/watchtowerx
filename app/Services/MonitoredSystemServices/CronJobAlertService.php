<?php

declare(strict_types=1);

namespace App\Services\MonitoredSystemServices;

use App\Models\MonitoredSystemCronJob;
use App\Models\MonitoredSystemCronJobEvent;
use Illuminate\Support\Collection;

/**
 * Decides which cron jobs need an alert: each failed or interrupted run alerts
 * once, a missed schedule alerts once until the job runs again, and a job that
 * was alerted and is fine again is announced as recovered.
 */
class CronJobAlertService
{
    /**
     * Claims the jobs whose state changed since their last alert and records the
     * new state. The claim is a conditional update, so of two workers handling
     * the same beacon only one alerts.
     *
     * @param  iterable<MonitoredSystemCronJob>  $jobs
     * @return array{problems: Collection<int, MonitoredSystemCronJob>, recovered: Collection<int, MonitoredSystemCronJob>}
     */
    public function claimChanges(iterable $jobs): array
    {
        $problems = collect();
        $recovered = collect();

        foreach ($jobs as $job) {
            // A run in progress settles nothing: it can still fail, and it does not
            // yet show that an earlier failure is fixed.
            if ($job->status === 'running') {
                continue;
            }

            $problem = $job->problem();

            // A muted job's changes are claimed and recorded like any other, so
            // unmuting does not replay them, but they are not alerted.
            if ($problem !== null && ! $this->alreadyAlerted($job, $problem)) {
                if ($this->claim($job, $problem, $job->started_at) && ! $job->muted) {
                    $problems->push($job);
                }
            } elseif ($problem === null && $job->alerted_problem !== null) {
                if ($this->claim($job, null, null) && ! $job->muted) {
                    $recovered->push($job);
                }
            }
        }

        return ['problems' => $problems, 'recovered' => $recovered];
    }

    /**
     * What went wrong, in words, e.g. "failed (exit code 2)".
     */
    public function describe(MonitoredSystemCronJob $job): string
    {
        return match ($job->problem()) {
            'failed' => $job->exit_code !== null ? "failed (exit code {$job->exit_code})" : 'failed',
            'interrupted' => 'interrupted before it finished',
            'overdue' => $job->schedule ? "missed its schedule ({$job->schedule})" : 'missed its schedule',
            default => 'ok',
        };
    }

    private function alreadyAlerted(MonitoredSystemCronJob $job, string $problem): bool
    {
        $alertedRun = $job->alerted_run_at;
        $run = $job->started_at;

        $sameRun = $alertedRun === null || $run === null
            ? $alertedRun === $run
            : $alertedRun->equalTo($run);

        return $job->alerted_problem === $problem && $sameRun;
    }

    private function claim(MonitoredSystemCronJob $job, ?string $problem, mixed $runAt): bool
    {
        $claimed = MonitoredSystemCronJob::whereKey($job->id)
            ->where('alerted_problem', $job->alerted_problem)
            ->where('alerted_run_at', $job->alerted_run_at)
            ->update(['alerted_problem' => $problem, 'alerted_run_at' => $runAt]) === 1;

        if ($claimed) {
            $job->forceFill(['alerted_problem' => $problem, 'alerted_run_at' => $runAt])->syncOriginal();
            $this->record($job, $problem);
        }

        return $claimed;
    }

    /**
     * Adds the claimed change to the job's history, for the Ops Board timeline.
     * A failed run is dated when it finished; a missed schedule, an interrupted
     * run or a recovery when it was reported.
     */
    private function record(MonitoredSystemCronJob $job, ?string $problem): void
    {
        MonitoredSystemCronJobEvent::create([
            'monitored_system_id' => $job->monitored_system_id,
            'job_name' => $job->name,
            'type' => $problem ?? 'recovered',
            'detail' => $problem !== null ? $this->describe($job) : null,
            'occurred_at' => $problem === 'failed' ? ($job->finished_at ?? now()) : now(),
        ]);
    }
}
