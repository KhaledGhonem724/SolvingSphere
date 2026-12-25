<?php

namespace App\Policies;

use App\Models\Group;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * What each role may do in a community. The routes name these with "can:".
 *
 * Visitor: the public page. Member: read and write inside. Coach: also accepts requests and runs the training, assignments,
 * contests and posts. Admin: also manages people and the page. Owner: also chooses admins, changes the link and deletes it.
 */
class GroupPolicy
{
    /** The page that says what the community is. */
    public function viewPage(?User $user, Group $group): Response
    {
        return Group::listedFor($user)->whereKey($group->id)->exists() ? Response::allow() : Response::denyAsNotFound();
    }

    public function read(User $user, Group $group): Response
    {
        return $group->canBeReadBy($user) ? Response::allow() : Response::denyAsNotFound();
    }

    public function participate(User $user, Group $group): Response
    {
        return $this->allowRoles($user, $group, Group::ROLES);
    }

    public function coach(User $user, Group $group): Response
    {
        return $this->allowRoles($user, $group, ['admin', 'coach']);
    }

    public function administer(User $user, Group $group): Response
    {
        return $this->allowRoles($user, $group, ['admin']);
    }

    public function own(User $user, Group $group): Response
    {
        return $group->owner_id === $user->user_handle ? Response::allow() : $this->refuse($user, $group);
    }

    private function allowRoles(User $user, Group $group, array $roles): Response
    {
        return in_array($group->roleOf($user), $roles, true) ? Response::allow() : $this->refuse($user, $group);
    }

    /** Somebody who may not know that the community exists is not told by a refusal either. */
    private function refuse(User $user, Group $group): Response
    {
        return $this->viewPage($user, $group)->allowed() ? Response::deny() : Response::denyAsNotFound();
    }
}
