<?php

namespace App\Http\Controllers;

use App\Services\Scoreboard;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

class ScoreboardController extends Controller
{
    public function edit()
    {
        $html = file_get_contents(resource_path('legacy/admin.html'));
        $token = e(csrf_token());
        $extra = '<meta name="csrf-token" content="'.$token.'"><script>const oldFetch=window.fetch;window.fetch=function(url,options){options=options||{};const m=(options.method||"GET").toUpperCase();if(!["GET","HEAD","OPTIONS"].includes(m)){const h=new Headers(options.headers||{});h.set("X-CSRF-TOKEN",document.querySelector("meta[name=csrf-token]").content);h.set("Accept","application/json");if(typeof S!=="undefined"&&S&&S._revision)h.set("X-Scoreboard-Revision",String(S._revision));options.headers=h}return oldFetch(url,options)};</script>';
        $nav = '<div class="score-nav"><a class="score-brand" href="/"><span class="score-brand-mark">S.</span><span><strong>ESPORT</strong><small>SCOREBOARD</small></span></a><nav><a href="/">หน้าหลัก</a><a class="score-nav-current" href="/admin">จัดการคะแนน</a><a class="score-dashboard" href="/dashboard">Dashboard</a></nav><div class="score-nav-user"><span><i></i>'.e(auth()->user()->name).'</span><form method="post" action="/logout"><input type="hidden" name="_token" value="'.$token.'"><button>ออกจากระบบ</button></form></div></div>';
        if (auth()->user()->role !== 'admin') {
            $nav = str_replace('<a class="score-dashboard" href="/dashboard">Dashboard</a>', '', $nav);
        }

        return response(str_replace(['<head>', '<body class="score-admin">'], ['<head>'.$extra, '<body class="score-admin">'.$nav], $html));
    }

    public function state()
    {
        return response()->json(Scoreboard::data())->header('Cache-Control', 'no-store');
    }

    public function update(Request $r)
    {
        abort_if(strlen($r->getContent()) > 1048576, 413);
        $body = $r->json()->all();
        abort_unless(isset($body['_revision']) && filter_var($body['_revision'], FILTER_VALIDATE_INT), 422, 'ไม่มีเลขเวอร์ชัน กรุณาโหลดหน้าใหม่');

        return response()->json(Scoreboard::replace($body, (int) $body['_revision']));
    }

    public function logs(Request $r)
    {
        $q = DB::table('scoreboard_logs');
        $total = (clone $q)->count();
        $items = $q->orderByDesc('id')->limit(max(1, min(2000, (int) $r->query('limit', 300))))->get()->map(fn ($x) => ['t' => Carbon::parse($x->created_at)->timestamp * 1000, 'm' => ($x->actor ? $x->actor.' · ' : '').$x->message]);

        return response()->json(['total' => $total, 'items' => $items]);
    }

    public function clearLogs()
    {
        DB::table('scoreboard_logs')->delete();
        Scoreboard::log('ล้างประวัติ');

        return response()->json(['ok' => 1]);
    }

    public function logText()
    {
        $text = DB::table('scoreboard_logs')->orderBy('id')->get()->map(fn ($x) => $x->created_at.'  '.($x->actor ?: '-').'  '.$x->message)->implode("\n");

        return response($text, 200, ['Content-Type' => 'text/plain; charset=utf-8', 'Content-Disposition' => 'attachment; filename="scoreboard-log.txt"']);
    }

    public function export()
    {
        return response()->json(Scoreboard::data()['state'])->header('Content-Disposition', 'attachment; filename="scoreboard-data.json"');
    }

    public function snapshot(string $kind)
    {
        abort_unless(in_array($kind, ['round', 'standings'], true), 404);
        $data = Scoreboard::data();
        $inline = function ($url, $folder) {
            if (! $url) {
                return '';
            } $file = basename($url);
            $path = $folder.'/'.$file;
            if (! preg_match('/^[a-zA-Z0-9_.-]+$/', $file) || ! Storage::disk('public')->exists($path)) {
                return '';
            }

            return 'data:'.Storage::disk('public')->mimeType($path).';base64,'.base64_encode(Storage::disk('public')->get($path));
        };
        foreach ($data['state']['teams'] as &$team) {
            $team['logo'] = '';
        }unset($team);
        foreach ($data['table'] as &$team) {
            $team['logo'] = $inline($team['logo'], 'logos');
        }unset($team);
        foreach ($data['state']['customFonts'] as &$font) {
            $font['url'] = $inline($font['url'], 'fonts');
        }unset($font);
        $html = file_get_contents(public_path($kind.'.html'));
        $css = file_get_contents(public_path('overlay.css'));
        $js = file_get_contents(public_path('overlay.js'));
        $json = json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $html = str_replace('<link rel="stylesheet" href="/overlay.css">', '<style>'.$css.'</style>', $html);
        $html = str_replace('<script src="/overlay.js"></script>', '<script type="application/json" id="saved-overlay">'.$json.'</script><script>'.$js.'</script>', $html);

        return response($html, 200, ['Content-Type' => 'text/html; charset=utf-8', 'Content-Disposition' => 'attachment; filename="'.$kind.'.html"']);
    }

    public function snapshotPng(string $kind)
    {
        abort_unless(in_array($kind, ['round', 'standings'], true), 404);
        $candidates = array_filter([config('scoreboard.browser'), PHP_OS_FAMILY === 'Windows' ? (getenv('ProgramFiles') ?: 'C:\\Program Files').'\\Google\\Chrome\\Application\\chrome.exe' : '/usr/bin/chromium', PHP_OS_FAMILY === 'Windows' ? (getenv('ProgramFiles(x86)') ?: 'C:\\Program Files (x86)').'\\Microsoft\\Edge\\Application\\msedge.exe' : '/usr/bin/google-chrome']);
        $browser = collect($candidates)->first(fn ($candidate) => is_file($candidate));
        if (! $browser || ! function_exists('proc_open')) {
            return response()->json(['error' => 'เซิร์ฟเวอร์ต้องมี Chrome, Edge หรือ Chromium และอนุญาตให้รันโปรเซสเพื่อส่งออก PNG'], 503);
        }
        $directory = storage_path('app/private/snapshots/'.Str::uuid());
        File::ensureDirectoryExists($directory);
        try {
            $html = $directory.DIRECTORY_SEPARATOR.'overlay.html';
            $png = $directory.DIRECTORY_SEPARATOR.'overlay.png';
            File::put($html, $this->snapshot($kind)->getContent());
            $fileUrl = 'file:///'.str_replace(['%2F', '%3A'], ['/', ':'], rawurlencode(ltrim(str_replace('\\', '/', $html), '/')));
            $process = new Process([$browser, '--headless', '--disable-gpu', '--hide-scrollbars', '--no-first-run', '--no-default-browser-check', '--force-device-scale-factor=1', '--window-size=1920,1080', '--virtual-time-budget=3000', '--user-data-dir='.$directory.DIRECTORY_SEPARATOR.'profile', '--screenshot='.$png, $fileUrl]);
            $process->setTimeout(30);
            $process->run();
            if (! $process->isSuccessful() || ! is_file($png)) {
                return response()->json(['error' => 'สร้าง PNG ไม่สำเร็จ กรุณาตรวจสอบ Chrome หรือ Edge บนเซิร์ฟเวอร์'], 503);
            }

            return response(File::get($png), 200, ['Content-Type' => 'image/png', 'Content-Disposition' => 'attachment; filename="'.$kind.'.png"']);
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['error' => 'สร้าง PNG ไม่สำเร็จ กรุณาตรวจสอบสิทธิ์และเบราว์เซอร์บนเซิร์ฟเวอร์'], 503);
        } finally {
            File::deleteDirectory($directory);
        }
    }

    public function reset(Request $r)
    {
        $r->validate(['what' => 'required|in:all,results', '_revision' => 'required|integer|min:1']);
        $data = Scoreboard::data();
        $s = $data['state'];
        if ($r->what === 'all') {
            $s = Scoreboard::defaults();
        } else {
            foreach ($s['rounds'] as &$round) {
                foreach ($round['matches'] as &$m) {
                    $m['sa'] = null;
                    $m['sb'] = null;
                    if (isset($m['games'])) {
                        foreach ($m['games'] as &$game) {
                            $game = ['w' => '', 't' => null];
                        }
                    }unset($game);
                }
            }
        }

        return response()->json(Scoreboard::replace($s, (int) $r->input('_revision'), 'รีเซ็ต'.$r->what));
    }

    public function logo(Request $r, int $id)
    {
        $data = Scoreboard::data();
        $s = $data['state'];
        $revision = filter_var($r->header('X-Scoreboard-Revision'), FILTER_VALIDATE_INT);
        abort_unless($revision, 422, 'ไม่มีเลขเวอร์ชัน');
        abort_if($revision !== $s['_revision'], 409, 'ข้อมูลถูกแก้ไข กรุณาโหลดหน้าใหม่');
        $idx = array_search($id, array_column($s['teams'], 'id'));
        abort_if($idx === false, 404);
        if ($r->isMethod('delete')) {
            $s['teams'][$idx]['logo'] = '';
            $saved = Scoreboard::replace($s, $s['_revision'], 'ลบโลโก้ทีม '.$s['teams'][$idx]['name']);

            return response()->json(['logo' => '', 'revision' => $saved['state']['_revision']]);
        }
        $bytes = $r->getContent();
        abort_if(strlen($bytes) > 5 * 1024 * 1024 || strlen($bytes) === 0, 413);
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        $ext = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp', 'image/gif' => 'gif'][$mime] ?? null;
        abort_unless($ext, 415);
        $file = 'team'.$id.'-'.Str::random(24).'.'.$ext;
        Storage::disk('public')->put('logos/'.$file, $bytes);
        $s['teams'][$idx]['logo'] = '/logos/'.$file;
        try {
            $saved = Scoreboard::replace($s, $s['_revision'], 'อัปโหลดโลโก้ทีม '.$s['teams'][$idx]['name']);
        } catch (\Throwable $e) {
            Storage::disk('public')->delete('logos/'.$file);
            throw $e;
        }

        return response()->json(['logo' => $s['teams'][$idx]['logo'], 'revision' => $saved['state']['_revision']]);
    }

    public function font(Request $r)
    {
        $ext = strtolower(ltrim((string) $r->query('ext'), '.'));
        $name = trim((string) $r->query('name'));
        abort_unless(in_array($ext, ['ttf', 'otf', 'woff', 'woff2'], true) && preg_match('/^[\pL\pN _-]{1,60}$/u', $name), 422);
        $bytes = $r->getContent();
        abort_if(strlen($bytes) > 8 * 1024 * 1024 || strlen($bytes) < 4, 413);
        $signature = bin2hex(substr($bytes, 0, 4));
        $valid = ['ttf' => ['00010000', '74727565'], 'otf' => ['4f54544f'], 'woff' => ['774f4646'], 'woff2' => ['774f4632']];
        abort_unless(in_array($signature, $valid[$ext], true), 415);
        $s = Scoreboard::data()['state'];
        $revision = filter_var($r->header('X-Scoreboard-Revision'), FILTER_VALIDATE_INT);
        abort_unless($revision, 422, 'ไม่มีเลขเวอร์ชัน');
        abort_if($revision !== $s['_revision'], 409, 'ข้อมูลถูกแก้ไข กรุณาโหลดหน้าใหม่');
        foreach ($s['customFonts'] ?? [] as $f) {
            abort_if(mb_strtolower($f['name']) === mb_strtolower($name), 409);
        }$file = 'font'.Str::random(24).'.'.$ext;
        Storage::disk('public')->put('fonts/'.$file, $bytes);
        $font = ['name' => $name, 'url' => '/fonts/'.$file];
        $s['customFonts'][] = $font;
        try {
            $saved = Scoreboard::replace($s, $s['_revision'], 'อัปโหลดฟอนต์ '.$name);
        } catch (\Throwable $e) {
            Storage::disk('public')->delete('fonts/'.$file);
            throw $e;
        }

        return response()->json(['font' => $font, 'revision' => $saved['state']['_revision']]);
    }

    public function asset(string $type, string $file)
    {
        abort_unless(in_array($type, ['logos', 'fonts'], true) && preg_match('/^[a-zA-Z0-9_.-]+$/', $file), 404);
        $path = $type.'/'.$file;
        abort_unless(Storage::disk('public')->exists($path), 404);

        return Storage::disk('public')->response($path, null, ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'public, max-age=3600']);
    }
}
