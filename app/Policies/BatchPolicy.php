<?php

namespace App\Policies;

use App\Models\Batch;
use App\Models\User;

class BatchPolicy extends PermissionPolicy
{
    protected string $manage = 'batch.manage';

    public function archive(User $user, Batch $batch): bool
    {
        return $user->can('batch.manage') && ! $batch->isArchived();
    }
}
