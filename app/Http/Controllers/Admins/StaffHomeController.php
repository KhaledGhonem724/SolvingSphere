<?php

namespace App\Http\Controllers\Admins;

use App\Enums\TaskStatus;
use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Models\Task;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class StaffHomeController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $admin = $request->user();
        $columns = ['id', 'title', 'type', 'status', 'authority_id', 'assignee_id', 'created_at'];

        return Inertia::render('staff/Home', [
            'announcements' => Announcement::forAdmin($admin)->with('author:user_handle,name')->latest('id')->take(10)->get(),
            'myTasks' => Task::where('assignee_id', $admin->user_handle)->where('status', TaskStatus::Assigned)
                ->with('authority:id,name')->latest('id')->get($columns),
            // Nobody has these tasks and this admin is allowed to accept them
            'openTasks' => Task::whereNull('assignee_id')->whereIn('status', [TaskStatus::Free, TaskStatus::Refused])
                ->whereHas('authority.roles', fn ($roles) => $roles->where('roles.id', $admin->role_id))
                ->with('authority:id,name')->latest('id')->take(20)->get($columns),
        ]);
    }
}
