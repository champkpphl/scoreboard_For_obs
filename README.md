# Esport Scoreboard — Laravel

ระบบตารางคะแนนและ Browser Source สำหรับ OBS ใช้ Laravel 13, PHP 8.3 ขึ้นไป และ MySQL/MariaDB ไม่ใช้ Node.js หรือ npm

บนเครื่องที่เตรียมผ่าน Laragon แล้ว เปิด MySQL และดับเบิลคลิก `Start_Local.bat` เพื่อเริ่มระบบที่ `http://127.0.0.1:8088` (ต้องสร้างบัญชี Admin ครั้งแรกก่อนเข้าสู่ระบบ) หากย้ายไปเครื่องอื่นให้ตั้งค่า PHP และฐานข้อมูลตามขั้นตอนด้านล่าง

## สิทธิ์

- ผู้ชม: เปิด `/`, `/standings`, `/round` และ `/round/1` ได้โดยไม่ล็อกอิน
- Staff: ล็อกอินที่ `/login` แล้วจัดการทีม คู่แข่งขัน สกอร์ โลโก้ และการตั้งค่าได้ที่ `/admin`
- Admin: สิทธิ์ทั้งหมดของ Staff รวมถึง `/dashboard` และเพิ่ม แก้ไข ปิดใช้งาน หรือลบบัญชี

การเปลี่ยนข้อมูลใช้ CSRF และตรวจสิทธิ์ฝั่งเซิร์ฟเวอร์ มีระบบตรวจเวอร์ชันเพื่อแจ้งเมื่อเจ้าหน้าที่แก้ข้อมูลพร้อมกัน หน้า OBS ดึงข้อมูลใหม่ทุก 2 วินาที

## ติดตั้งบน Laragon หรือเซิร์ฟเวอร์

1. ใช้ PHP 8.3+ ที่มีส่วนขยายที่ Laravel และ Composer ต้องการ รวมทั้ง `pdo_mysql`, `mbstring`, `openssl`, `fileinfo` และ `zip`; ติดตั้ง Composer
2. สร้างฐานข้อมูล MySQL/MariaDB ว่างและบัญชีฐานข้อมูลที่มีสิทธิ์ใช้งานเฉพาะฐานนั้น
3. ตั้ง document root ของโดเมนให้ชี้ไปที่โฟลเดอร์ `public/` ของโปรเจกต์ ไม่ใช่โฟลเดอร์ราก ต้องเปิด URL ของแอปที่รากโดเมน เช่น `https://score.example/` ไม่ใช่ติดตั้งใต้ path ย่อย
4. ติดตั้ง dependency และตั้งค่า:

   ```sh
   composer install --no-dev --optimize-autoloader
   cp .env.example .env
   php artisan key:generate
   ```

   บน Windows ใช้ `copy .env.example .env` แทน `cp` จากนั้นแก้ `.env` ใส่ `APP_URL`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME` และ `DB_PASSWORD` ให้ตรงกับเซิร์ฟเวอร์ ใช้ `APP_DEBUG=false` บนเว็บจริง
5. สร้างตาราง **อย่างใดอย่างหนึ่ง**: รัน `php artisan migrate --force` หรือ import `database/scoreboard-schema.sql` ลงฐานข้อมูลว่างผ่าน phpMyAdmin ไฟล์ SQL บันทึก migration ที่รันแล้ว จึงไม่ต้องรัน migration ชุดเดิมซ้ำ
6. ให้เว็บเซิร์ฟเวอร์เขียน `storage/` และ `bootstrap/cache/` ได้ แล้วสร้างผู้ดูแลคนแรก:

   ```sh
   php artisan scoreboard:admin ADMIN "ชื่อผู้ดูแล"
   ```

   คำสั่งจะถามรหัสผ่านสองครั้ง ไม่มีบัญชีหรือรหัสผ่านเริ่มต้นในโปรเจกต์ และไม่มีหน้าสมัครบัญชีสาธารณะ
7. ใช้ HTTPS บนเซิร์ฟเวอร์จริง ตั้ง `APP_URL` ให้ตรงโดเมนและกำหนด `SESSION_SECURE_COOKIE=true` เมื่อใช้ HTTPS หลังแก้ `.env` ที่ cache แล้วให้รัน `php artisan optimize:clear`

## ย้ายข้อมูล Scoreboard เดิม

ชุดที่เตรียมจากเครื่องเดิมมีสำเนา `state.json` ใน `storage/app/private/legacy/` และสำเนาโลโก้/ฟอนต์ใน `storage/app/public/logos/` และ `storage/app/public/fonts/` แล้ว หลังสร้างตารางให้รัน:

```sh
php artisan scoreboard:import-legacy
```

คำสั่งไม่เขียนทับข้อมูลที่แก้ไปแล้ว เว้นแต่ระบุ `--force` สำรองฐานข้อมูลก่อนใช้ `--force` ไฟล์เดิมและ `data-playoff` ถูกเก็บเป็นสำเนาไว้ แต่คำสั่งนี้นำเข้าเฉพาะ `data/state.json` ของตารางหลัก ไม่ได้รวม `data-playoff` เข้ากับตารางปัจจุบัน

หากต้องการย้ายข้อมูลด้วย SQL มีไฟล์ `storage/app/private/legacy/scoreboard-data.sql` ซึ่งเป็นสำเนาข้อมูลตารางหลัก ณ วันที่สร้างไฟล์ นำเข้า **หลัง** สร้างตาราง และก่อนมีข้อมูลใน `scoreboard_states` ไฟล์นี้ไม่รวมบัญชีหรือรหัสผ่าน หากใช้ข้อมูล SQL แล้วไม่ต้องรัน `scoreboard:import-legacy` ซ้ำ ต้องคัดลอกโลโก้และฟอนต์จาก `storage/app/public/` ไปด้วย ไฟล์ข้อมูล SQL ไม่ถูกนำขึ้น Git โดยอัตโนมัติ

## Git และสำรองข้อมูล

เก็บ source, `composer.lock`, migrations, SQL และ `.env.example` ใน Git ไม่ commit `.env`, `vendor/`, ฐานข้อมูล, โลโก้/ฟอนต์ที่อัปโหลด หรือสำเนา legacy ซึ่งตั้ง ignore ไว้แล้ว เมื่อนำ source ไปเครื่องอื่น ให้ติดตั้ง Composer dependencies และคัดลอกไฟล์สื่อ/ข้อมูลที่จำเป็นแยกต่างหาก สำรองทั้งฐานข้อมูลและ `storage/app/public/`

## หมายเหตุ

หน้าตารางและแมตช์เดิมถูกย้ายมา รวม HTML snapshot, PNG และ JSON export การส่งออก PNG ต้องมี Chrome, Edge หรือ Chromium บนเซิร์ฟเวอร์ และ PHP ต้องสามารถรันโปรเซสได้ หากเบราว์เซอร์อยู่ตำแหน่งอื่นตั้ง `SCOREBOARD_BROWSER` เป็นพาธไฟล์ใน `.env` URL เดิมที่ใช้พอร์ต 9000 ต้องเปลี่ยนเป็นโดเมนของ Laravel และใช้ `/standings`, `/round` หรือ `/round/N` ตามต้องการ
