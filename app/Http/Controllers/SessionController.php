<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class SessionController extends Controller
{
    public function create()
    {
        return view('login');
    }

    public function store(Request $request)
    {
        $data = $request->validate(['username' => 'required|string|max:60', 'password' => 'required|string']);
        if (! Auth::attempt([...$data, 'active' => true])) {
            return back()->withErrors(['username' => 'ชื่อผู้ใช้หรือรหัสผ่านไม่ถูกต้อง หรือบัญชีถูกปิดใช้งาน'])->onlyInput('username');
        }
        $request->session()->regenerate();

        return redirect()->intended($request->user()->role === 'admin' ? route('dashboard') : route('scoreboard.edit'));
    }

    public function destroy(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
