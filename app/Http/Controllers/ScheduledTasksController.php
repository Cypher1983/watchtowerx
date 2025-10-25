<?php

namespace App\Http\Controllers;

use App\Models\ScheduledTask;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Illuminate\Support\Facades\Artisan;

class ScheduledTasksController extends Controller
{
    /**
     * Execute the specified scheduled task immediately.
     */
    public function execute($scheduledTask)
    {
        if (is_numeric($scheduledTask)) {
            $scheduledTask = ScheduledTask::findOrFail($scheduledTask);
        }
        // $this->authorize('update', $scheduledTask);

        // Only allow artisan commands for security and reliability
        $output = null;
        $exitCode = null;
        // if (str_starts_with('artisan ' . $scheduledTask->command, 'artisan ')) {
        try {
            // Increase PHP execution time for long-running artisan commands
            set_time_limit(300); // 5 minutes

            $artisanCommand = $scheduledTask->command;
            $exitCode = Artisan::call($artisanCommand);
            $output = Artisan::output();
        } catch (\Throwable $e) {
            $output = $e->getMessage();
            $exitCode = 1;
        }
        // } else {
        //     $output = 'Only artisan commands are allowed for execution.';
        //     $exitCode = 1;
        // }

        \Log::info('Scheduled task executed', [
            'task_id' => $scheduledTask->id,
            'task_name' => $scheduledTask->task_name,
            'command' => $scheduledTask->command,
            'exit_code' => $exitCode,
            'output' => $output,
        ]);

        return response()->json([
            'success' => $exitCode === 0,
            'output' => $output,
            'exit_code' => $exitCode,
        ]);
    }
    /**
     * Display a listing of scheduled tasks.
     */
    public function index(): Response
    {
        $this->authorize('viewAny', ScheduledTask::class);

        $tasks = ScheduledTask::withTrashed()->orderBy('task_name')->get();

        return Inertia::render('ScheduledTasks/Index', [
            'tasks' => $tasks
        ]);
    }

    /**
     * Show the form for creating a new scheduled task.
     */
    public function create(): Response
    {
        $this->authorize('create', ScheduledTask::class);

        return Inertia::render('ScheduledTasks/Create');
    }

    /**
     * Store a newly created scheduled task in storage.
     */
    public function store(Request $request)
    {
        $this->authorize('create', ScheduledTask::class);

        $validated = $request->validate([
            'task_name' => 'required|string|max:255',
            'command' => 'required|string|max:255',
            'cron_expression' => 'required|string|max:255',
            'is_enabled' => 'boolean',
            'options' => 'nullable|array',
        ]);

        ScheduledTask::create($validated);
        Artisan::call('schedule:clear-cache');
        return redirect()->route('scheduled-tasks.index')
            ->with('success', 'Scheduled task created successfully.');
    }

    /**
     * Display the specified scheduled task.
     */
    public function show($scheduledTask): Response
    {
        if (is_numeric($scheduledTask)) {
            $scheduledTask = ScheduledTask::findOrFail($scheduledTask);
        }

        $this->authorize('view', $scheduledTask);

        return Inertia::render('ScheduledTasks/Show', [
            'task' => $scheduledTask
        ]);
    }

    /**
     * Show the form for editing the specified scheduled task.
     */
    public function edit($scheduledTask): Response
    {
        if (is_numeric($scheduledTask)) {
            $scheduledTask = ScheduledTask::findOrFail($scheduledTask);
        }

        $this->authorize('update', $scheduledTask);

        return Inertia::render('ScheduledTasks/Edit', [
            'task' => $scheduledTask
        ]);
    }

    /**
     * Update the specified scheduled task in storage.
     */
    public function update(Request $request, $scheduledTask)
    {
        if (is_numeric($scheduledTask)) {
            $scheduledTask = ScheduledTask::findOrFail($scheduledTask);
        }

        $this->authorize('update', $scheduledTask);

        $validated = $request->validate([
            'task_name' => 'required|string|max:255',
            'command' => 'required|string|max:255',
            'cron_expression' => 'required|string|max:255',
            'is_enabled' => 'boolean',
            'options' => 'nullable|array',
        ]);

        $scheduledTask->update($validated);
        Artisan::call('schedule:clear-cache');

        return redirect()->route('scheduled-tasks.index')
            ->with('success', 'Scheduled task updated successfully.');
    }

    /**
     * Remove the specified scheduled task from storage.
     */
    public function destroy($scheduledTask)
    {
        if (is_numeric($scheduledTask)) {
            $scheduledTask = ScheduledTask::findOrFail($scheduledTask);
        }

        $this->authorize('delete', $scheduledTask);

        $scheduledTask->delete();

        return redirect()->route('scheduled-tasks.index')
            ->with('success', 'Scheduled task deleted successfully.');
    }

    /**
     * Toggle the enabled status of a scheduled task.
     */
    public function toggleEnabled($scheduledTask)
    {
        if (is_numeric($scheduledTask)) {
            $scheduledTask = ScheduledTask::findOrFail($scheduledTask);
        }

        $this->authorize('toggleEnabled', $scheduledTask);

        $scheduledTask->update([
            'is_enabled' => !$scheduledTask->is_enabled
        ]);

        return redirect()->route('scheduled-tasks.index')
            ->with('success', 'Scheduled task ' . ($scheduledTask->is_enabled ? 'enabled' : 'disabled') . ' successfully.');
    }

    /**
     * Restore the specified soft deleted scheduled task.
     */
    public function restore($scheduledTask)
    {
        if (is_numeric($scheduledTask)) {
            $scheduledTask = ScheduledTask::withTrashed()->findOrFail($scheduledTask);
        }

        $this->authorize('restore', $scheduledTask);

        $scheduledTask->restore();
        Artisan::call('schedule:clear-cache');

        return redirect()->route('scheduled-tasks.index')
            ->with('success', 'Scheduled task restored successfully.');
    }

    /**
     * Permanently delete the specified scheduled task.
     */
    public function forceDelete($scheduledTask)
    {
        if (is_numeric($scheduledTask)) {
            $scheduledTask = ScheduledTask::withTrashed()->findOrFail($scheduledTask);
        }

        $this->authorize('forceDelete', $scheduledTask);

        $scheduledTask->forceDelete();
        Artisan::call('schedule:clear-cache');

        return redirect()->route('scheduled-tasks.index')
            ->with('success', 'Scheduled task permanently deleted successfully.');
    }
}
