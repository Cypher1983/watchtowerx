<?php

namespace App\Http\Controllers;

use App\Models\ScheduledTask;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ScheduledTasksController extends Controller
{
    /**
     * Display a listing of scheduled tasks.
     */
    public function index(): Response
    {
        $tasks = ScheduledTask::orderBy('task_name')->get();
        
        return Inertia::render('ScheduledTasks/Index', [
            'tasks' => $tasks
        ]);
    }

    /**
     * Show the form for creating a new scheduled task.
     */
    public function create(): Response
    {
        return Inertia::render('ScheduledTasks/Create');
    }

    /**
     * Store a newly created scheduled task in storage.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'task_name' => 'required|string|max:255',
            'command' => 'required|string|max:255',
            'cron_expression' => 'required|string|max:255',
            'is_enabled' => 'boolean',
            'options' => 'nullable|array',
        ]);

        ScheduledTask::create($validated);
        \Artisan::call('schedule:clear-cache');
        return redirect()->route('scheduled-tasks.index')
            ->with('success', 'Scheduled task created successfully.');
    }

    /**
     * Display the specified scheduled task.
     */
    public function show(ScheduledTask $scheduledTask): Response
    {
        return Inertia::render('ScheduledTasks/Show', [
            'task' => $scheduledTask
        ]);
    }

    /**
     * Show the form for editing the specified scheduled task.
     */
    public function edit(ScheduledTask $scheduledTask): Response
    {
        return Inertia::render('ScheduledTasks/Edit', [
            'task' => $scheduledTask
        ]);
    }

    /**
     * Update the specified scheduled task in storage.
     */
    public function update(Request $request, ScheduledTask $scheduledTask)
    {
        $validated = $request->validate([
            'task_name' => 'required|string|max:255',
            'command' => 'required|string|max:255',
            'cron_expression' => 'required|string|max:255',
            'is_enabled' => 'boolean',
            'options' => 'nullable|array',
        ]);

        $scheduledTask->update($validated);
        \Artisan::call('schedule:clear-cache');

        return redirect()->route('scheduled-tasks.index')
            ->with('success', 'Scheduled task updated successfully.');
    }

    /**
     * Remove the specified scheduled task from storage.
     */
    public function destroy(ScheduledTask $scheduledTask)
    {
        $scheduledTask->delete();

        return redirect()->route('scheduled-tasks.index')
            ->with('success', 'Scheduled task deleted successfully.');
    }

    /**
     * Toggle the enabled status of a scheduled task.
     */
    public function toggleEnabled(ScheduledTask $scheduledTask)
    {
        $scheduledTask->update([
            'is_enabled' => !$scheduledTask->is_enabled
        ]);

        return redirect()->route('scheduled-tasks.index')
            ->with('success', 'Scheduled task ' . ($scheduledTask->is_enabled ? 'enabled' : 'disabled') . ' successfully.');
    }
}