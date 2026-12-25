<?php

namespace App\Http\Controllers\Admins;

use App\Enums\ReportStatus;
use App\Enums\ReportType;
use App\Helpers\ReportHelper;
use App\Http\Controllers\Controller;
use App\Models\ChatMessage;
use App\Models\Report;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ReportController extends Controller
{
    /** For any user. The query names the reported item, e.g. ?type=blog&id=3 */
    public function create(Request $request): Response
    {
        return Inertia::render('reports/Create', [
            'reportableType' => $request->query('type'),
            'reportableId' => $request->query('id'),
            'types' => ReportType::casesEnumValues(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'type' => ['required', Rule::enum(ReportType::class)],
            'message' => 'nullable|string|max:2000',
            'reportable_type' => ['nullable', 'string', Rule::in(array_keys(ReportHelper::TYPES))],
            'reportable_id' => 'nullable|required_with:reportable_type|integer',
        ]);

        $class = ReportHelper::TYPES[$validated['reportable_type'] ?? ''] ?? null;
        if ($class && ! $class::whereKey($validated['reportable_id'])->exists()) {
            return back()->withErrors(['reportable_id' => 'The reported item does not exist any more.']);
        }

        // Only what the user can see: a chat message is private to its conversation
        if ($class === ChatMessage::class) {
            $message = ChatMessage::findOrFail($validated['reportable_id']);
            abort_unless($message->conversation->canBeReadBy($request->user()) && ! $message->removed_at, 404);
        }

        Report::create([
            'user_id' => $request->user()->user_handle,
            'type' => $validated['type'],
            'message' => $validated['message'] ?? null,
            'status' => ReportStatus::NEW,
            'reportable_type' => $class,
            'reportable_id' => $class ? $validated['reportable_id'] : null,
        ]);

        return to_route('dashboard')->with('success', 'Your report has been submitted.');
    }

    public function index(Request $request): Response
    {
        $filters = [
            'status' => (string) $request->query('status'),
            'type' => (string) $request->query('type'),
            'user' => trim((string) $request->query('user')),
        ];

        $reports = Report::query()
            ->when(ReportStatus::tryFrom($filters['status']), fn ($query, $status) => $query->ofStatus($status))
            ->when(ReportType::tryFrom($filters['type']), fn ($query, $type) => $query->ofType($type))
            ->when($filters['user'] !== '', fn ($query) => $query->byUser($filters['user']))
            ->latest('id')->paginate(15)->withQueryString()
            ->through(fn (Report $report) => $this->row($report));

        return Inertia::render('staff/reports/Index', [
            'reports' => $reports,
            'filters' => $filters,
            'statuses' => array_column(ReportStatus::cases(), 'value'),
            'types' => ReportType::casesEnumValues(),
        ]);
    }

    public function show(int $report_id): Response
    {
        return Inertia::render('staff/reports/Show', ['report' => $this->row(Report::findOrFail($report_id))]);
    }

    public function markReviewed(int $report_id): RedirectResponse
    {
        return $this->mark($report_id, ReportStatus::REVIEWED);
    }

    public function markIgnored(int $report_id): RedirectResponse
    {
        return $this->mark($report_id, ReportStatus::IGNORED);
    }

    private function mark(int $id, ReportStatus $status): RedirectResponse
    {
        Report::findOrFail($id)->update(['status' => $status]);

        return back()->with('success', 'Report updated.');
    }

    private function row(Report $report): array
    {
        return $report->only(['id', 'user_id', 'type', 'status', 'message', 'created_at'])
            + ['about' => ReportHelper::describe($report)];
    }
}
