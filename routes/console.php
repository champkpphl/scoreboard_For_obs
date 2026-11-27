<?php

use App\Models\User;
use App\Services\Scoreboard;
use Illuminate\Support\Facades\Artisan;

Artisan::command('scoreboard:admin {username} {name}', function () {
    if (User::where('role', 'admin')->where('active', true)->exists()) {
        $this->error('มี Admin อยู่แล้ว ให้เพิ่มบัญชีผ่าน Dashboard');

        return 1;
    }
    $password = $this->secret('ตั้งรหัสผ่าน Admin อย่างน้อย 6 ตัวอักษร');
    $confirm = $this->secret('ยืนยันรหัสผ่าน');
    if (strlen($password) < 6 || $password !== $confirm) {
        $this->error('รหัสผ่านไม่ตรงกันหรือสั้นกว่า 6 ตัวอักษร');

        return 1;
    }
    if (! preg_match('/^[A-Za-z0-9_.-]{3,60}$/', $this->argument('username'))) {
        $this->error('ชื่อผู้ใช้ต้องมี 3–60 ตัว และใช้ตัวอักษรอังกฤษ ตัวเลข จุด ขีด หรือขีดล่าง');

        return 1;
    }
    User::create(['name' => $this->argument('name'), 'username' => $this->argument('username'), 'password' => $password, 'role' => 'admin', 'active' => true]);
    $this->info('สร้าง Admin แล้ว');

    return 0;
})->purpose('สร้างบัญชี Admin เริ่มต้น');
Artisan::command('scoreboard:import-legacy {--force : เขียนทับข้อมูลปัจจุบัน}', function () {
    $path = storage_path('app/private/legacy/state.json');
    if (! is_file($path)) {
        $this->error('ไม่พบไฟล์ข้อมูลเดิมที่ '.$path);

        return 1;
    }
    $row = Scoreboard::row();
    if ($row->revision > 1 && ! $this->option('force')) {
        $this->error('มีข้อมูลอยู่แล้ว ใช้ --force เมื่อต้องการเขียนทับ');

        return 1;
    }
    try {
        $data = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        Scoreboard::replace($data, null, 'นำเข้าข้อมูล Scoreboard เดิม');
        $this->info('นำเข้าข้อมูลตารางคะแนนแล้ว');

        return 0;
    } catch (Throwable $e) {
        $this->error($e->getMessage());

        return 1;
    }
})->purpose('นำเข้าข้อมูลจาก Scoreboard เดิม');
