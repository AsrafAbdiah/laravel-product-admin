<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The admin's own security page: where two-factor login is set up. It stays
 * reachable without 2FA, since it's where the requirement is met.
 */
class AccountController extends Controller
{
    public function __invoke(Request $request): View
    {
        return view('admin.account', ['user' => $request->user()]);
    }
}
