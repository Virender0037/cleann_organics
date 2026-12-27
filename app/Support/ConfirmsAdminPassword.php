<?php

namespace App\Support;

use Illuminate\Http\Request;

/** Sensitive changes ask for the signed-in person's own password again, in a field called current_password. */
trait ConfirmsAdminPassword
{
    protected function confirmAdminPassword(Request $request): void
    {
        $request->validate(['current_password' => ['required', 'string', 'current_password:admin']], [
            'current_password.required' => 'Enter your own password to make this change.',
            'current_password.current_password' => 'That password is not correct.',
        ]);
    }
}
