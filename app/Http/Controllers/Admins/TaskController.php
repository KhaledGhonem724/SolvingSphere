<?php

namespace App\Http\Controllers\Admins;

use App\Enums\ReportStatus;
use App\Enums\ReportType;
use App\Enums\TaskStatus;
use App\Http\Controllers\Controller;
use App\Models\Authority;
use App\Models\Report;
use App\Models\Task;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class TaskController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = array_map('strval', $request->only(['status', 'type', 'assignee_id', 'authority_id']));
        $tasks = Task::query();
        foreach (array_filter($filters, fn ($value) => $value !== '') as $column => $value) {
            $tasks->where($column, $value);
        }

        return Inertia::render('staff/tasks/Index', [
            'tasks' => $this->page($tasks),
            'filters' => $filters,
            'authority' => null,
        ] + $this->options());
    }

    public function byAuthority(Request $request, Authority $authority): Response
    {
        $user = $request->user();
        abort_unless($user->hasAuthority('manage_tasks') || $user->hasAuthority($authority->name), 403);

        return Inertia::render('staff/tasks/Index', [
            'tasks' => $this->page(Task::where('authority_id', $authority->id)),
            'filters' => [],
            'authority' => $authority->name,
        ] + $this->options());
    }

    public function create(): Response
    {
        return Inertia::render('staff/tasks/Form', ['task' => null, 'report' => null] + $this->options());
    }

    public function createFromReport(int $report_id): Response
    {
        $report = Report::findOrFail($report_id);

        return Inertia::render('staff/tasks/Form', [
            'task' => null,
            'report' => $report->only(['id', 'user_id', 'type', 'message']),
        ] + $this->options());
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'title' => 'nullable|string|max:255',
            'authority_id' => 'required|exists:authorities,id',
            'report_id' => 'nullable|exists:reports,id',
            'type' => ['required', Rule::enum(ReportType::class)],
            'manager_note' => 'nullable|string',
            'assignee_id' => ['nullable', $this->adminRule()],
        ]);

        $report = Report::find($validated['report_id'] ?? null);
        if ($report && ! $report->status->isFinal()) {
            $report->update(['status' => ReportStatus::REVIEWED]);
        }

        $task = Task::create($validated + [
            'user_id' => $report?->user_id ?? $request->user()->user_handle,
            'user_note' => $report?->message,
            'status' => empty($validated['assignee_id']) ? TaskStatus::Free : TaskStatus::Assigned,
            'reportable_type' => $report?->reportable_type,
            'reportable_id' => $report?->reportable_id,
        ]);

        return to_route('staff.tasks.show', $task->id)->with('success', 'Task has been created successfully.');
    }

    public function show(Request $request, int $task_id): Response
    {
        $task = Task::with('authority:id,name')->findOrFail($task_id);
        $user = $request->user();
        $isManager = $user->hasAuthority('manage_tasks');
        $isAssignee = $task->assignee_id === $user->user_handle;
        $canAccept = $task->assignee_id === null && $user->hasAuthority((string) $task->authority?->name);
        abort_unless($isManager || $isAssignee || $user->hasAuthority((string) $task->authority?->name), 403);

        return Inertia::render('staff/tasks/Show', [
            'task' => $task,
            'isManager' => $isManager,
            'isAssignee' => $isAssignee,
            'canAccept' => $canAccept,
        ]);
    }

    public function edit(int $task_id): Response
    {
        return Inertia::render('staff/tasks/Form', ['task' => Task::findOrFail($task_id), 'report' => null] + $this->options());
    }

    public function update(Request $request, int $task_id): RedirectResponse
    {
        $validated = $request->validate([
            'title' => 'nullable|string|max:255',
            'status' => ['required', Rule::enum(TaskStatus::class)],
            'type' => ['required', Rule::enum(ReportType::class)],
            'assignee_id' => ['nullable', 'required_if:status,assigned', $this->adminRule()],
            'authority_id' => 'required|exists:authorities,id',
            'manager_note' => 'nullable|string',
        ]);

        // A free task has no assignee
        if ($validated['status'] === TaskStatus::Free->value) {
            $validated['assignee_id'] = null;
        }

        Task::findOrFail($task_id)->update($validated);

        return to_route('staff.tasks.show', $task_id)->with('success', 'Task updated successfully.');
    }

    /** Accept, decline or finish a task. Managers use the edit form instead. */
    public function updateStatus(Request $request, int $task_id, TaskStatus $status): RedirectResponse
    {
        $task = Task::with('authority')->findOrFail($task_id);
        $user = $request->user();

        if ($status === TaskStatus::Assigned) {
            abort_unless($task->assignee_id === null && $user->hasAuthority((string) $task->authority?->name), 403, 'You cannot accept this task.');
            $task->assignee_id = $user->user_handle;
        } else {
            abort_if($status === TaskStatus::Free, 400, 'Unsupported status update.');
            abort_unless($task->assignee_id === $user->user_handle, 403, 'Only the assignee can do this.');
            if ($status === TaskStatus::Refused) {
                $task->assignee_id = null;
            }
        }

        $task->status = $status;
        $task->save();

        return to_route('staff.home')->with('success', 'Task status updated.');
    }

    public function addAdminNote(Request $request, int $task_id): RedirectResponse
    {
        $task = Task::findOrFail($task_id);
        abort_unless($task->assignee_id === $request->user()->user_handle, 403);

        $task->update($request->validate(['admin_note' => 'required|string|max:5000']));

        return back()->with('success', 'Admin note saved.');
    }

    public function destroy(int $task_id): RedirectResponse
    {
        Task::findOrFail($task_id)->delete();

        return to_route('staff.tasks.index')->with('success', 'Task deleted successfully.');
    }

    private function page($query)
    {
        return $query->with(['assignee:user_handle,name', 'authority:id,name'])->latest('id')->paginate(10)->withQueryString();
    }

    private function options(): array
    {
        return [
            'statuses' => TaskStatus::casesEnumValues(),
            'types' => ReportType::casesEnumValues(),
            'authorities' => Authority::orderBy('name')->get(['id', 'name']),
            'admins' => User::whereNotNull('role_id')->orderBy('name')->get(['user_handle', 'name']),
        ];
    }

    private function adminRule()
    {
        return Rule::exists('users', 'user_handle')->whereNotNull('role_id');
    }
}
