<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\ScheduledTask;
use App\Rules\ValidCronExpression;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ScheduledTasksController extends Controller
{
    /** Command output shown after "Run now"; the full output is in the log. */
    private const MAX_FLASHED_OUTPUT_CHARS = 5000;

    /**
     * Execute the specified scheduled task immediately.
     */
    public function execute(ScheduledTask $scheduledTask): RedirectResponse
    {
        $this->authorize('execute', $scheduledTask);

        if (! ScheduledTask::isAllowedCommand($scheduledTask->command)) {
            \Log::warning('Scheduled task execution refused — command not allowlisted', [
                'task_id' => $scheduledTask->id,
                'command' => $scheduledTask->command,
                'user_id' => auth()->id(),
            ]);

            return redirect()->route('settings.index', ['tab' => 'scheduled-tasks'])
                ->with('task_output', 'This command is not allowed to be executed.')
                ->with('task_success', false)
                ->with('task_name', $scheduledTask->task_name);
        }

        $output = null;
        $exitCode = null;
        try {
            // Increase PHP execution time for long-running artisan commands
            set_time_limit(300); // 5 minutes

            $exitCode = Artisan::call($scheduledTask->command);
            $output = Str::limit(Artisan::output(), self::MAX_FLASHED_OUTPUT_CHARS);
        } catch (\Throwable $e) {
            // Exception messages can carry SQL, hosts or credentials; they go to the
            // log, never to the browser.
            report($e);
            $output = 'The command failed with an error. Details are in the application log.';
            $exitCode = 1;
        }

        \Log::info('Scheduled task executed', [
            'task_id' => $scheduledTask->id,
            'task_name' => $scheduledTask->task_name,
            'command' => $scheduledTask->command,
            'exit_code' => $exitCode,
            'output' => $output,
        ]);

        return redirect()->route('settings.index', ['tab' => 'scheduled-tasks'])
            ->with('task_output', $output ?: '(no output)')
            ->with('task_success', $exitCode === 0)
            ->with('task_name', $scheduledTask->task_name);
    }

    /**
     * Display a listing of scheduled tasks.
     */
    public function index(): Response
    {
        $this->authorize('viewAny', ScheduledTask::class);

        $tasks = ScheduledTask::withTrashed()->orderBy('task_name')->get();

        return Inertia::render('Settings/ScheduledTasks/Index', [
            'tasks' => $tasks,
        ]);
    }

    /**
     * Show the form for creating a new scheduled task.
     */
    public function create(): Response
    {
        $this->authorize('create', ScheduledTask::class);

        return Inertia::render('Settings/ScheduledTasks/Create', [
            'allowedCommands' => ScheduledTask::ALLOWED_COMMANDS,
        ]);
    }

    /**
     * Store a newly created scheduled task in storage.
     */
    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', ScheduledTask::class);

        $validated = $request->validate($this->rules());

        ScheduledTask::create($validated);
        Artisan::call('schedule:clear-cache');

        return redirect()->route('settings.index', ['tab' => 'scheduled-tasks'])
            ->with('success', 'Scheduled task created successfully.');
    }

    /**
     * Display the specified scheduled task.
     */
    public function show(ScheduledTask $scheduledTask): Response
    {
        $this->authorize('view', $scheduledTask);

        return Inertia::render('Settings/ScheduledTasks/Show', [
            'task' => $scheduledTask,
        ]);
    }

    /**
     * Show the form for editing the specified scheduled task.
     */
    public function edit(ScheduledTask $scheduledTask): Response
    {
        $this->authorize('update', $scheduledTask);

        return Inertia::render('Settings/ScheduledTasks/Edit', [
            'task' => $scheduledTask,
            'allowedCommands' => ScheduledTask::ALLOWED_COMMANDS,
        ]);
    }

    /**
     * Update the specified scheduled task in storage.
     */
    public function update(Request $request, ScheduledTask $scheduledTask): RedirectResponse
    {
        $this->authorize('update', $scheduledTask);

        $validated = $request->validate($this->rules());

        $scheduledTask->update($validated);
        Artisan::call('schedule:clear-cache');

        return redirect()->route('settings.index', ['tab' => 'scheduled-tasks'])
            ->with('success', 'Scheduled task updated successfully.');
    }

    /**
     * Remove the specified scheduled task from storage.
     */
    public function destroy(ScheduledTask $scheduledTask): RedirectResponse
    {
        $this->authorize('delete', $scheduledTask);

        $scheduledTask->delete();

        return redirect()->route('settings.index', ['tab' => 'scheduled-tasks'])
            ->with('success', 'Scheduled task deleted successfully.');
    }

    /**
     * Toggle the enabled status of a scheduled task.
     */
    public function toggleEnabled(ScheduledTask $scheduledTask): RedirectResponse
    {
        $this->authorize('toggleEnabled', $scheduledTask);

        $scheduledTask->update([
            'is_enabled' => ! $scheduledTask->is_enabled,
        ]);

        return redirect()->back()
            ->with('success', 'Scheduled task '.($scheduledTask->is_enabled ? 'enabled' : 'disabled').' successfully.');
    }

    /**
     * Restore the specified soft deleted scheduled task.
     */
    public function restore($scheduledTask): RedirectResponse
    {
        if (is_numeric($scheduledTask)) {
            $scheduledTask = ScheduledTask::withTrashed()->findOrFail($scheduledTask);
        }

        $this->authorize('restore', $scheduledTask);

        $scheduledTask->restore();
        Artisan::call('schedule:clear-cache');

        return redirect()->route('settings.index', ['tab' => 'scheduled-tasks'])
            ->with('success', 'Scheduled task restored successfully.');
    }

    /**
     * Permanently delete the specified scheduled task.
     */
    public function forceDelete($scheduledTask): RedirectResponse
    {
        if (is_numeric($scheduledTask)) {
            $scheduledTask = ScheduledTask::withTrashed()->findOrFail($scheduledTask);
        }

        $this->authorize('forceDelete', $scheduledTask);

        $scheduledTask->forceDelete();
        Artisan::call('schedule:clear-cache');

        return redirect()->route('settings.index', ['tab' => 'scheduled-tasks'])
            ->with('success', 'Scheduled task permanently deleted successfully.');
    }

    /**
     * Shared by store and update. The command reaches Artisan and the shell-backed
     * scheduler, the cron expression is parsed for every task on every scheduler
     * run, and the output log becomes a file path: all three are constrained.
     *
     * @return array<string, mixed>
     */
    private function rules(): array
    {
        return [
            'task_name' => 'required|string|max:255',
            'command' => ['required', 'string', Rule::in(ScheduledTask::ALLOWED_COMMANDS)],
            'cron_expression' => ['required', 'string', 'max:255', new ValidCronExpression],
            'is_enabled' => 'boolean',
            'options' => ['nullable', 'array:withoutOverlapping,runInBackground,appendOutputTo'],
            'options.withoutOverlapping' => 'nullable|boolean',
            'options.runInBackground' => 'nullable|boolean',
            'options.appendOutputTo' => ['nullable', 'string', 'max:255', 'regex:'.ScheduledTask::OUTPUT_LOG_NAME_PATTERN],
        ];
    }
}
