<?php

namespace App\Livewire\Concerns;

use App\Models\User;

/**
 * El usuario con sesión, ya con su tipo. Lo usan "Mis reservas" y los CRUD Livewire, que en cada acción buscan
 * los registros entre los que ese usuario puede ver o gestionar.
 */
trait WithCurrentUser
{
    private function user(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
