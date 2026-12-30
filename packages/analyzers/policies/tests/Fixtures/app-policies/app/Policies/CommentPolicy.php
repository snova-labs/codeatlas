<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Comment;
use App\Models\User;

/**
 * Nothing registers this one, so Laravel reaches it by naming convention
 * at runtime — but its model is still declared here, in the signature of
 * every ability. A type hint outranks the convention, which is why this
 * policy is paired by `type_hint` and not by `convention`: in practice a
 * policy only falls through to the naming convention when none of its
 * abilities takes the model at all.
 *
 * Authorized exclusively through route middleware: an analyzer reading
 * only PHP class bodies would report it as never checked.
 */
class CommentPolicy
{
    public function view(User $user, Comment $comment): bool
    {
        return true;
    }

    public function delete(User $user, Comment $comment): bool
    {
        return $user->id === $comment->user_id;
    }
}
