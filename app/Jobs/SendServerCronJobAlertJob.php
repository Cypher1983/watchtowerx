<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\TelegramAlertType;
use App\Mail\CronJobAlert;
use App\Models\Alert;
use App\Models\MonitoredSystem;
use App\Models\MonitoredSystemCronJob;
use App\Models\Server;
use App\Services\AlertContactService;
use App\Services\MonitoredSystemServices\AlertChannelResolver;
use App\Services\MonitoredSystemServices\AlertPolicy;
use App\Services\MonitoredSystemServices\CronJobAlertService;
use App\Services\SystemServices\TimezoneService;
use App\Services\TelegramService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * The cron job alert for every app on one server. Apps that share a cron status
 * directory report the same jobs, and a broken server fails the jobs of all its
 * apps at once: one Telegram message per channel lists each job with the apps
 * that reported it. Each app keeps its own email and alert row.
 *
 * Queued with a short delay and unique per server until it runs, so the beacons
 * of a server's apps (each arriving within the minute) share one alert.
 */
class SendServerCronJobAlertJob implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    /** How long the beacons of one server's apps get to arrive before the alert goes out. */
    public const GATHER_SECONDS = 30;

    public int $tries = 3;

    public int $timeout = 120;

    public int $backoff = 30;

    /** Not held longer than this if the job is lost before it runs. */
    public int $uniqueFor = 600;

    public function __construct(
        public readonly int $serverId,
    ) {}

    public function uniqueId(): string
    {
        return (string) $this->serverId;
    }

    public function handle(
        CronJobAlertService $alerts,
        TelegramService $telegram,
        AlertContactService $contacts,
        AlertChannelResolver $channels,
    ): void {
        $systems = MonitoredSystem::query()
            ->where('server_id', $this->serverId)
            ->where('is_active', true)
            ->orderBy('name')
            ->get()
            ->keyBy('id');

        $jobs = MonitoredSystemCronJob::query()
            ->whereIn('monitored_system_id', $systems->keys())
            ->orderBy('name')
            ->get();

        // Claimed whether or not alerts go out, so the Ops Board timeline has every
        // change, and switching alerts back on does not replay old ones.
        ['problems' => $problems, 'recovered' => $recovered] = $alerts->claimChanges($jobs);

        $alerting = $systems->filter(fn (MonitoredSystem $system) => $system->shouldSendBeaconAlerts());
        $problems = $problems->filter(fn (MonitoredSystemCronJob $job) => $alerting->has($job->monitored_system_id))->values();
        $recovered = $recovered->filter(fn (MonitoredSystemCronJob $job) => $alerting->has($job->monitored_system_id))->values();

        if ($problems->isEmpty() && $recovered->isEmpty()) {
            return;
        }

        // Each app's environment decides its channels; an app with none keeps no row either.
        $policy = app(AlertPolicy::class);
        $byTelegram = $alerting->filter(fn (MonitoredSystem $system) => $policy->telegram($system));
        // The type being off stops the message, not the Alert rows below.
        $toTelegram = $byTelegram->filter(fn (MonitoredSystem $system) => $policy->telegramFor($system, TelegramAlertType::CronProblems));
        $inTelegram = fn (MonitoredSystemCronJob $job) => $toTelegram->has($job->monitored_system_id);

        $this->sendTelegram($telegram, $channels, $alerts, $policy, $alerting, $problems->filter($inTelegram), $recovered->filter($inTelegram));

        foreach ($alerting as $system) {
            $own = fn (MonitoredSystemCronJob $job) => $job->monitored_system_id === $system->id;
            $ownProblems = $problems->filter($own)->values();
            $ownRecovered = $recovered->filter($own)->values();

            $byEmail = $policy->email($system);

            if (($ownProblems->isEmpty() && $ownRecovered->isEmpty()) || (! $byEmail && ! $byTelegram->has($system->id))) {
                continue;
            }

            if ($byEmail) {
                $this->sendEmail($contacts, $alerts, $system, $ownProblems, $ownRecovered);
            }

            Alert::create([
                'system_id' => $system->id,
                'alert_type' => $ownProblems->isEmpty() ? 'Info' : 'Warning',
                'message' => $this->summary($ownProblems, $ownRecovered, $alerts),
            ]);
        }
    }

    /**
     * @param  Collection<int, MonitoredSystemCronJob>  $problems
     * @param  Collection<int, MonitoredSystemCronJob>  $recovered
     */
    private function summary(Collection $problems, Collection $recovered, CronJobAlertService $alerts): string
    {
        $parts = $problems->map(fn (MonitoredSystemCronJob $job) => "{$job->label()} {$alerts->describe($job)}");

        if ($recovered->isNotEmpty()) {
            $parts->push('recovered: '.$recovered->map(fn (MonitoredSystemCronJob $job): string => $job->label())->implode(', '));
        }

        return 'Cron jobs: '.$parts->implode('; ');
    }

    /**
     * One message per Telegram channel and environment, for the apps that post to it.
     *
     * @param  Collection<int, MonitoredSystem>  $systems
     * @param  Collection<int, MonitoredSystemCronJob>  $problems
     * @param  Collection<int, MonitoredSystemCronJob>  $recovered
     */
    private function sendTelegram(
        TelegramService $telegram,
        AlertChannelResolver $channels,
        CronJobAlertService $alerts,
        AlertPolicy $policy,
        Collection $systems,
        Collection $problems,
        Collection $recovered,
    ): void {
        $channelOf = $systems->map(fn (MonitoredSystem $system) => ($channels->nameFor($system, TelegramAlertType::CronProblems) ?? '').'|'.$system->env_type);

        $byChannel = fn (Collection $jobs) => $jobs->groupBy(fn (MonitoredSystemCronJob $job) => $channelOf[$job->monitored_system_id]);
        $problemsByChannel = $byChannel($problems);
        $recoveredByChannel = $byChannel($recovered);

        foreach ($problemsByChannel->keys()->merge($recoveredByChannel->keys())->unique() as $group) {
            $groupProblems = $problemsByChannel->get($group, collect());
            $groupRecovered = $recoveredByChannel->get($group, collect());
            $message = $this->message($telegram, $alerts, $systems, $groupProblems, $groupRecovered);
            $tagFor = $systems[$groupProblems->merge($groupRecovered)->first()->monitored_system_id];
            $channel = explode('|', $group, 2)[0];

            $result = $telegram->sendMessageByConfig($channel === '' ? null : $channel, $policy->tagged($tagFor, $message, $telegram), silent: $policy->silent($tagFor));

            if (! $result['success']) {
                Log::error('SendServerCronJobAlertJob: Telegram send failed', [
                    'server_id' => $this->serverId,
                    'error' => $result['error'] ?? 'Unknown error',
                ]);
            }
        }
    }

    /**
     * A job reported alike by several apps (a shared status directory) is one line.
     *
     * @param  Collection<int, MonitoredSystem>  $systems
     * @param  Collection<int, MonitoredSystemCronJob>  $problems
     * @param  Collection<int, MonitoredSystemCronJob>  $recovered
     */
    private function message(TelegramService $telegram, CronJobAlertService $alerts, Collection $systems, Collection $problems, Collection $recovered): string
    {
        $e = fn (string $value) => $telegram->escapeMarkdownV2($value);
        $apps = fn (Collection $jobs) => $jobs->map(fn (MonitoredSystemCronJob $job) => $systems[$job->monitored_system_id]->name)->unique()->sort()->implode(', ');

        $title = $problems->isEmpty() ? '✅ *Cron Jobs Recovered*' : '⏰ *Cron Job Alert*';
        $message = ">──────────────────────\n>{$title}\n>──────────────────────\n\n"
            .'*Server*: '.$e(Server::whereKey($this->serverId)->value('name') ?? "server {$this->serverId}")."\n";

        if ($problems->isNotEmpty()) {
            $lines = $problems
                ->groupBy(fn (MonitoredSystemCronJob $job) => $job->name.'|'.$alerts->describe($job))
                ->map(fn (Collection $jobs) => '• '.$e($jobs->first()->label()).': '.$e($alerts->describe($jobs->first())).' \\('.$e($apps($jobs)).'\\)');

            $message .= "*Needs attention:*\n".$lines->implode("\n")."\n";
        }

        if ($recovered->isNotEmpty()) {
            $lines = $recovered
                ->groupBy('name')
                ->map(fn (Collection $jobs) => '• '.$e($jobs->first()->label()).' \\('.$e($apps($jobs)).'\\)');

            $message .= "*Recovered:*\n".$lines->implode("\n")."\n";
        }

        return $message.'*Reported At*: '.$e(TimezoneService::formatForTelegram(now()));
    }

    /**
     * @param  Collection<int, MonitoredSystemCronJob>  $problems
     * @param  Collection<int, MonitoredSystemCronJob>  $recovered
     */
    private function sendEmail(AlertContactService $contacts, CronJobAlertService $alerts, MonitoredSystem $system, Collection $problems, Collection $recovered): void
    {
        $recipients = $contacts->getRecipientsForSystem($system)->all();

        if ($recipients === []) {
            return;
        }

        try {
            Mail::to($recipients)->send(new CronJobAlert(
                $system,
                $problems->map(fn (MonitoredSystemCronJob $job) => ['name' => $job->name, 'description' => $alerts->describe($job)])->values()->all(),
                $recovered->map(fn (MonitoredSystemCronJob $job): string => $job->label())->values()->all(),
            ));
        } catch (\Exception $e) {
            Log::error('SendServerCronJobAlertJob: email send failed', [
                'system_id' => $system->id,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
