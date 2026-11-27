<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class Scoreboard
{
    public static function defaults(): array
    {
        $teams = [];
        for ($i = 1; $i <= 8; $i++) {
            $teams[] = ['id' => $i, 'name' => 'A'.$i, 'full' => '', 'logo' => '', 'adj' => 0, 'color' => ''];
        }

        $pairs = [[[1, 8], [2, 7], [3, 6], [4, 5]], [[1, 7], [6, 8], [2, 5], [3, 4]], [[1, 6], [7, 5], [8, 4], [2, 3]], [[1, 5], [6, 4], [7, 3], [8, 2]], [[1, 4], [5, 3], [6, 2], [7, 8]], [[1, 3], [4, 2], [5, 8], [6, 7]], [[1, 2], [3, 8], [4, 7], [5, 6]]];
        $rounds = array_map(fn ($round) => ['matches' => array_map(fn ($pair) => ['a' => $pair[0], 'b' => $pair[1], 'bo' => 2, 'sa' => null, 'sb' => null, 'games' => [['w' => '', 't' => null], ['w' => '', 't' => null]]], $round)], $pairs);

        return ['title' => 'อัปเดตตารางคะแนน', 'sub' => 'GROUP STAGE', 'group' => 'GROUP A', 'scheduleTitle' => 'โปรแกรมการแข่งขัน', 'round' => 1, 'defaultBo' => 2, 'theme' => ['accent' => '#ff3b4e', 'bg' => '', 'glow' => true, 'transparent' => false, 'font' => 'Kanit', 'fontCustom' => '', 'fontHead' => 'same', 'fontHeadCustom' => ''], 'autoSort' => true, 'rule' => ['win' => 3, 'draw' => 1, 'loss' => 0], 'customFonts' => [], 'timelineDiv' => 0, 'showTimeline' => true, 'teams' => $teams, 'rounds' => $rounds];
    }

    public static function row(): object
    {
        $existing = DB::table('scoreboard_states')->where('id', 1)->first();
        if ($existing) {
            return $existing;
        }
        DB::table('scoreboard_states')->insertOrIgnore(['id' => 1, 'state' => json_encode(self::defaults(), JSON_UNESCAPED_UNICODE), 'revision' => 1, 'created_at' => now(), 'updated_at' => now()]);

        return DB::table('scoreboard_states')->where('id', 1)->first();
    }

    public static function data(): array
    {
        $r = self::row();
        $state = json_decode($r->state, true, 512, JSON_THROW_ON_ERROR);
        $state['_revision'] = (int) $r->revision;

        return ['state' => $state, 'table' => self::table($state)];
    }

    public static function validateState(array $s): array
    {
        Validator::make($s, [
            'title' => 'required|string|max:100', 'sub' => 'nullable|string|max:60', 'group' => 'nullable|string|max:40', 'scheduleTitle' => 'nullable|string|max:100',
            'round' => 'required|integer|min:1|max:99', 'defaultBo' => 'required|integer|in:1,2,3,5', 'autoSort' => 'required|boolean',
            'theme' => 'required|array', 'theme.accent' => 'required|regex:/^#[0-9a-fA-F]{6}$/', 'theme.bg' => 'nullable|regex:/^(#[0-9a-fA-F]{6})?$/', 'theme.glow' => 'nullable|boolean', 'theme.transparent' => 'nullable|boolean', 'theme.font' => 'nullable|string|max:60|regex:/^[\pL\pN _-]+$/u', 'theme.fontCustom' => 'nullable|string|max:60|regex:/^[\pL\pN _-]+$/u', 'theme.fontHead' => 'nullable|string|max:60|regex:/^[\pL\pN _-]+$/u', 'theme.fontHeadCustom' => 'nullable|string|max:60|regex:/^[\pL\pN _-]+$/u',
            'rule' => 'required|array', 'rule.win' => 'required|integer|between:-99,99', 'rule.draw' => 'required|integer|between:-99,99', 'rule.loss' => 'required|integer|between:-99,99',
            'teams' => 'present|array|max:64', 'teams.*.id' => 'required|integer|min:1|distinct', 'teams.*.name' => 'required|string|max:40', 'teams.*.full' => 'nullable|string|max:80', 'teams.*.adj' => 'required|integer|between:-999,999', 'teams.*.color' => 'nullable|regex:/^(#[0-9a-fA-F]{6})?$/', 'teams.*.logo' => 'nullable|regex:~^(/logos/[a-zA-Z0-9_.-]+)?$~',
            'rounds' => 'present|array|max:99', 'rounds.*.label' => 'nullable|string|max:80', 'rounds.*.matches' => 'present|array|max:64', 'rounds.*.matches.*.a' => 'required|integer', 'rounds.*.matches.*.b' => 'required|integer', 'rounds.*.matches.*.bo' => 'required|integer|in:1,2,3,5', 'rounds.*.matches.*.sa' => 'nullable|integer|between:0,3', 'rounds.*.matches.*.sb' => 'nullable|integer|between:0,3', 'rounds.*.matches.*.games' => 'nullable|array|max:5', 'rounds.*.matches.*.games.*.w' => 'nullable|in:a,b,', 'rounds.*.matches.*.games.*.t' => 'nullable|integer|between:0,7200',
            'customFonts' => 'nullable|array|max:30', 'customFonts.*.name' => 'required|string|max:60|regex:/^[\pL\pN _-]+$/u', 'customFonts.*.url' => 'nullable|regex:~^(/fonts/[a-zA-Z0-9_.-]+)?$~', 'timelineDiv' => 'nullable|integer|between:0,99', 'showTimeline' => 'nullable|boolean', '_revision' => 'nullable|integer|min:1',
        ])->validate();
        $ids = array_column($s['teams'], 'id');
        foreach ($s['rounds'] as $round) {
            foreach ($round['matches'] as $m) {
                if (! in_array($m['a'], $ids) || ! in_array($m['b'], $ids) || $m['a'] == $m['b']) {
                    throw ValidationException::withMessages(['rounds' => 'คู่แข่งขันไม่ถูกต้อง']);
                }
                $cap = [1 => 1, 2 => 2, 3 => 2, 5 => 3][$m['bo']];
                if (($m['sa'] !== null && $m['sa'] > $cap) || ($m['sb'] !== null && $m['sb'] > $cap)) {
                    throw ValidationException::withMessages(['rounds' => 'คะแนนเกินจำนวนเกม']);
                }
            }
        }
        unset($s['_revision']);

        return $s;
    }

    public static function replace(array $input, ?int $revision, string $message = 'แก้ไขข้อมูลการแข่งขัน'): array
    {
        $clean = self::validateState($input);

        return DB::transaction(function () use ($clean, $revision, $message) {
            self::row();
            $r = DB::table('scoreboard_states')->where('id', 1)->lockForUpdate()->first();
            if ($revision !== null && (int) $r->revision !== $revision) {
                abort(409, 'ข้อมูลถูกแก้ไขโดยผู้ใช้อื่น กรุณาโหลดหน้าใหม่');
            }
            DB::table('scoreboard_states')->where('id', 1)->update(['state' => json_encode($clean, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), 'revision' => $r->revision + 1, 'updated_at' => now()]);
            self::log($message);

            return self::data();
        });
    }

    public static function log(string $message): void
    {
        $u = auth()->user();
        DB::table('scoreboard_logs')->insert(['user_id' => $u?->id, 'actor' => $u?->name, 'message' => $message, 'created_at' => now(), 'updated_at' => now()]);
    }

    public static function table(array $s): array
    {
        $rows = [];
        foreach ($s['teams'] as $i => $t) {
            $rows[$t['id']] = ['id' => $t['id'], 'ord' => $i, 'name' => $t['name'], 'full' => $t['full'] ?? '', 'logo' => $t['logo'] ?? '', 'color' => $t['color'] ?? '', 'match' => 0, 'mw' => 0, 'md' => 0, 'ml' => 0, 'gw' => 0, 'gl' => 0, 'gd' => 0, 'pts' => $t['adj'] ?? 0, 'ws' => 0, 'wn' => 0, 'tl' => null];
        }
        foreach ($s['rounds'] as $round) {
            foreach ($round['matches'] as $m) {
                $a = $m['sa'];
                $b = $m['sb'];
                $bo = (int) $m['bo'];
                $need = [1 => 1, 2 => 2, 3 => 2, 5 => 3][$bo];
                if ($a === null || $b === null || ! isset($rows[$m['a']],$rows[$m['b']])) {
                    continue;
                }if (! ($bo === 2 ? $a + $b === 2 : (max($a, $b) === $need && min($a, $b) < $need))) {
                    continue;
                }
                $A = &$rows[$m['a']];
                $B = &$rows[$m['b']];
                $A['match']++;
                $B['match']++;
                foreach ($m['games'] ?? [] as $g) {
                    if (($g['t'] ?? null) === null) {
                        continue;
                    }if (($g['w'] ?? '') === 'a') {
                        $A['ws'] += $g['t'];
                        $A['wn']++;
                    } elseif (($g['w'] ?? '') === 'b') {
                        $B['ws'] += $g['t'];
                        $B['wn']++;
                    }
                }
                $A['gw'] += $a;
                $A['gl'] += $b;
                $B['gw'] += $b;
                $B['gl'] += $a;
                if ($a > $b) {
                    $A['mw']++;
                    $B['ml']++;
                    $A['pts'] += $s['rule']['win'];
                    $B['pts'] += $s['rule']['loss'];
                } elseif ($a < $b) {
                    $B['mw']++;
                    $A['ml']++;
                    $B['pts'] += $s['rule']['win'];
                    $A['pts'] += $s['rule']['loss'];
                } else {
                    $A['md']++;
                    $B['md']++;
                    $A['pts'] += $s['rule']['draw'];
                    $B['pts'] += $s['rule']['draw'];
                }unset($A,$B);
            }
        }
        foreach ($rows as &$r) {
            $r['gd'] = $r['gw'] - $r['gl'];
            $r['tl'] = $r['wn'] ? $r['ws'] / (($s['timelineDiv'] ?? 0) ?: $r['wn']) : null;
        }unset($r);
        $sorted = array_values($rows);
        usort($sorted, fn ($a, $b) => ($b['pts'] <=> $a['pts']) ?: (($a['tl'] ?? INF) <=> ($b['tl'] ?? INF)) ?: ($b['gd'] <=> $a['gd']) ?: ($b['gw'] <=> $a['gw']) ?: ($a['ord'] <=> $b['ord']));
        $positions = [];
        foreach ($sorted as $i => $r) {
            $positions[$r['id']] = $i;
        }foreach ($rows as &$r) {
            $r['sortPos'] = $positions[$r['id']];
            $r['pos'] = ($s['autoSort'] ?? true) ? $r['sortPos'] : $r['ord'];
        }

        return array_values($rows);
    }
}
