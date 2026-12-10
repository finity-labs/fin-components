<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Policies;

use FinityLabs\FinProtector\Tests\Fixtures\Models\Post;
use FinityLabs\FinProtector\Tests\Fixtures\User;

/**
 * Names post.viewAny, post.view and post.update. Its create decides by a
 * rule of its own, its delete names another key, a comment names the right
 * one, and it has no method for the rest. The name is one Laravel does not
 * guess from the model's, so a test that wants this policy registers it.
 */
class NamesSomePostKeys extends BasePolicy
{
    public function view(User $user, Post $post): bool
    {
        return $user->can('post.view');
    }

    public function update(User $user, Post $post): bool
    {
        return $user->can('post.update') && $post->exists;
    }

    public function create(User $user): bool
    {
        return $user->exists;
    }

    public function delete(User $user, Post $post): bool
    {
        // Was 'post.delete' before the model moved.
        return $user->can('blog.post.delete');
    }
}
