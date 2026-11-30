<?php

namespace App\Policies;

use App\Models\AdminUser;
use App\Models\QuestionImport;

/** Import en lot : valideur culturel et administrateur (AdminRole::allows). Un import ne se modifie ni ne se supprime. */
class QuestionImportPolicy
{
    public function viewAny(AdminUser $user): bool
    {
        return $user->role->allows('imports');
    }

    public function view(AdminUser $user, QuestionImport $import): bool
    {
        return $user->role->allows('imports');
    }

    public function create(AdminUser $user): bool
    {
        return $user->role->allows('imports');
    }

    public function update(AdminUser $user, QuestionImport $import): bool
    {
        return false;
    }

    public function delete(AdminUser $user, QuestionImport $import): bool
    {
        return false;
    }

    public function deleteAny(AdminUser $user): bool
    {
        return false;
    }
}
