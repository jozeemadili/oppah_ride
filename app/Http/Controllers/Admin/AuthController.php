<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Portal sign in for admin staff (email + password). */
class AuthController extends Controller
{
    public function show()
    {
        return Auth::check() && Auth::user()->isAdmin()
            ? redirect()->route('admin.dashboard')
            : view('auth.login');
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required'],
        ]);

        if (! Auth::attempt($credentials)) {
            return back()->withInput($request->only('email'))->with('error', 'Wrong email or password.');
        }

        if (! Auth::user()->isAdmin() || ! Auth::user()->isActive()) {
            Auth::logout();
            return back()->withInput($request->only('email'))->with('error', 'This account cannot use the admin portal.');
        }

        $request->session()->regenerate();

        return redirect()->intended(route('admin.dashboard'));
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('success', 'You have signed out.');
    }
}
