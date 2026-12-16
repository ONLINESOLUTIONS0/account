<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\Request;

abstract class Controller
{
    protected function actorEmail(Request $request): string
    {
        $user = $request->user();
        abort_unless($user !== null, 401, 'Authentication required.');

        return (string) $user->email;
    }
}
