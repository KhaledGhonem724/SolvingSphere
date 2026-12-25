<?php

namespace App\Http\Controllers\Admins;

use App\Http\Controllers\Controller;
use App\Models\Authority;
use App\Models\Role;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class RoleController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('staff/roles/Index', [
            'roles' => Role::with('authorities:id,name')->withCount('users')->orderBy('id')->get(),
        ]);
    }

    public function create(): Response
    {
        return $this->form();
    }

    public function edit(Role $role): Response
    {
        return $this->form($role);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validated($request);
        Role::create($validated)->authorities()->attach($validated['authorities'] ?? []);

        return to_route('staff.roles.index')->with('success', 'Role created successfully.');
    }

    public function update(Request $request, Role $role): RedirectResponse
    {
        $validated = $this->validated($request, $role);
        $authorities = $validated['authorities'] ?? [];

        // Otherwise an admin could lock themselves out of this page
        $managesRoles = Authority::whereIn('id', $authorities)->where('name', 'manage_roles')->exists();
        if ($role->id === $request->user()->role_id && ! $managesRoles) {
            throw ValidationException::withMessages(['authorities' => 'You cannot take manage_roles away from your own role.']);
        }

        $role->update($validated);
        $role->authorities()->sync($authorities);

        return to_route('staff.roles.index')->with('success', 'Role updated successfully.');
    }

    public function destroy(Role $role): RedirectResponse
    {
        if ($role->users()->exists()) {
            return back()->with('error', 'This role still has admins. Give them another role first.');
        }

        $role->delete();

        return to_route('staff.roles.index')->with('success', 'Role deleted successfully.');
    }

    private function form(?Role $role = null): Response
    {
        return Inertia::render('staff/roles/Form', [
            'role' => $role ? $role->only(['id', 'name', 'description']) + ['authorities' => $role->authorities()->pluck('authorities.id')] : null,
            'authorities' => Authority::orderBy('name')->get(['id', 'name', 'description']),
        ]);
    }

    private function validated(Request $request, ?Role $role = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('roles', 'name')->ignore($role)],
            'description' => 'nullable|string|max:1000',
            'authorities' => 'array',
            'authorities.*' => 'exists:authorities,id',
        ]);
    }
}
