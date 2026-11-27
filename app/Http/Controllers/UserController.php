<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Scoreboard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class UserController extends Controller
{
    public function index()
    {
        return view('users', ['users' => User::orderBy('name')->get()]);
    }

    public function store(Request $r)
    {
        $d = $r->validate(['name' => 'required|string|max:100', 'username' => 'required|string|min:3|max:60|regex:/^[A-Za-z0-9_.-]+$/|unique:users,username', 'password' => ['required', 'confirmed', Password::min(6)], 'role' => 'required|in:admin,staff']);
        $u = User::create([...$d, 'active' => true]);
        Scoreboard::log('สร้างบัญชี '.$u->username.' ('.$u->role.')');

        return back()->with('status', 'เพิ่มบัญชีแล้ว');
    }

    public function update(Request $r, User $user)
    {
        $d = $r->validate(['name' => 'required|string|max:100', 'username' => ['required', 'string', 'min:3', 'max:60', 'regex:/^[A-Za-z0-9_.-]+$/', Rule::unique('users')->ignore($user->id)], 'password' => ['nullable', 'confirmed', Password::min(6)], 'role' => 'required|in:admin,staff', 'active' => 'required|boolean']);
        DB::transaction(function () use ($r, $user, $d) {
            $admins = User::where('role', 'admin')->where('active', true)->lockForUpdate()->get();
            $current = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            if ($current->id === $r->user()->id && (! $d['active'] || $d['role'] !== 'admin')) {
                abort(422, 'ไม่สามารถลดสิทธิ์หรือปิดบัญชีของตนเอง');
            }if ($current->role === 'admin' && $current->active && (! $d['active'] || $d['role'] !== 'admin') && $admins->count() <= 1) {
                abort(422, 'ต้องมี Admin ที่ใช้งานได้อย่างน้อยหนึ่งบัญชี');
            }if (empty($d['password'])) {
                unset($d['password']);
            }$current->update($d);
            Scoreboard::log('แก้ไขบัญชี '.$current->username);
        });

        return back()->with('status', 'บันทึกบัญชีแล้ว');
    }

    public function destroy(Request $r, User $user)
    {
        DB::transaction(function () use ($r, $user) {
            $admins = User::where('role', 'admin')->where('active', true)->lockForUpdate()->get();
            $current = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            if ($current->id === $r->user()->id) {
                abort(422, 'ลบบัญชีตัวเองไม่ได้');
            }if ($current->role === 'admin' && $current->active && $admins->count() <= 1) {
                abort(422, 'ต้องมี Admin อย่างน้อยหนึ่งบัญชี');
            }$username = $current->username;
            $current->delete();
            Scoreboard::log('ลบบัญชี '.$username);
        });

        return back()->with('status', 'ลบบัญชีแล้ว');
    }
}
