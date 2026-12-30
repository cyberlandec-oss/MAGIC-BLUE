<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\AutoReplyRule;
use App\Models\User;
use Illuminate\Support\Facades\Context;

class AutoReplyRulePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAllPermissions(['workspace.read'], Context::get('workspace_id'));
    }

    /**
     * Switching replies on or off, where they lead and what they say.
     */
    public function create(User $user): bool
    {
        return $user->hasAllPermissions(['workspace.update'], Context::get('workspace_id'));
    }

    public function update(User $user, AutoReplyRule $rule): bool
    {
        return $this->create($user) && $rule->workspace_id === Context::get('workspace_id');
    }

    public function delete(User $user, AutoReplyRule $rule): bool
    {
        return $this->update($user, $rule);
    }
}
