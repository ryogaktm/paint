<?php
// 作品の保存と読み出し。works=一覧、blobs=中身（線・色）、history=前の状態
declare(strict_types=1);
require __DIR__ . '/lib.php';
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
function send($v, int $code = 200): void { http_response_code($code); header('Content-Type: application/json; charset=utf-8'); echo json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); exit; }

if (!logged_in()) send(['error' => 'auth'], 401);
$post = $_SERVER['REQUEST_METHOD'] === 'POST';
// 古い版のまま開いている画面には、開き直してもらう（古い作りで保存すると、新しい機能の中身が消えるため）
if (!preg_match('/^[0-9a-f]{12}$/', $_SERVER['HTTP_X_NURI_V'] ?? '')) send(['error' => 'old'], 401);
// よそのページから勝手に書き込ませない（この見出しは、別サイトからは付けられない）
if ($post && ($_SERVER['HTTP_X_NURI'] ?? '') !== '1') send(['error' => 'header'], 403);

/* 席: 今使っている端末を1台だけ覚える（data/seat.php）。
   {cid,name,at=最後の連絡,act=最後に触った時刻,dirty=まだ送っていない変更がある,prev=譲った端末,took=交代した時刻} */
const CID = '/^[0-9a-z]{6,30}-[0-9a-z]{4,20}$/';
function seat(string $me, array $q): array {
    return locked(function () use ($me, $q) {
        $n = microtime(true); $s = read_store('seat') ?: null; $want = (string)($q['want'] ?? '');
        $name = mb_substr(preg_replace('/[^\p{L}\p{N} ]/u', '', (string)($q['nm'] ?? '')) ?: '別の端末', 0, 20);
        $new = ['cid' => $me, 'name' => $name, 'at' => $n, 'act' => $n - max(0, (int)($q['idle'] ?? 0)), 'dirty' => !empty($q['dirty'])];
        $same = $s && strtok($s['cid'], '-') === strtok($me, '-');
        $here = $s && $s['at'] > $n - 20;                   // 画面が開いている
        if ($s && $s['cid'] === $me) $s = $new + array_intersect_key($s, ['prev' => 1, 'took' => 1]);
        elseif ($want === 'force' || ($want === '1' && (!$here || $same || $s['act'] < $n - 60))) { // 60秒触っていなければ、押さなくても譲る
            $busy = $here && !$same && ($s['dirty'] || $s['act'] > $n - 12);
            $s = $new + ($busy ? ['prev' => $s['cid'], 'took' => $n] : []);
        } else return ['mine' => false, 'name' => $here ? $s['name'] : '', 'same' => $same];
        if (isset($s['prev']) && $s['took'] < $n - 14) unset($s['prev'], $s['took']);
        write_store('seat', $s);
        return ['mine' => true, 'wait' => isset($s['prev'])]; // wait=前の端末が、描いた分を送り終えるのを待つ
    });
}
const ID = '/^[0-9a-z]{6,40}$/', BLOB = '/^[0-9a-f]{32}$/';
$a = (string)($_GET['a'] ?? '');
$id = (string)($_GET['id'] ?? '');
$body = fn() => json_decode((string)file_get_contents('php://input'), true);
$bf = fn(string $i) => DATA . "/blobs/$i.php";
$works = fn() => read_store('works') ?? ['rev' => 0, 'docs' => []];
$save = function (array $w) { $w['rev'] = max((int)$w['rev'] + 1, (int)(microtime(true) * 1000)); if (!write_store('works', $w)) send(['error' => 'write'], 507); return $w['rev']; };
$used = function (array $w): array { $u = []; foreach ($w['docs'] as $d) foreach (['fl', 'fs', 'fr'] as $k) if (isset($d[$k])) $u[$d[$k]] = 1;
    foreach (read_store('history') ?? [] as $l) foreach ($l as $h) foreach (['fl', 'fs', 'fr'] as $k) if (isset($h['d'][$k])) $u[$h['d'][$k]] = 1; return $u; };
$clean = function (array $w) use ($used, $bf) { $u = $used($w); // どこからも使われていない中身を片づける（送りかけは1日待つ）
    foreach (glob(DATA . '/blobs/*.php') ?: [] as $f) if (!isset($u[basename($f, '.php')]) && filemtime($f) < time() - 86400) @unlink($f); };
function clean_doc($d): ?array {
    if (!is_array($d)) return null;
    if (!empty($d['del'])) return ['del' => true, 't' => (int)($d['t'] ?? 0), 'v' => substr((string)($d['v'] ?? ''), 0, 40)];
    if (!preg_match(BLOB, (string)($d['fl'] ?? '')) || !preg_match(BLOB, (string)($d['fs'] ?? '')) || !preg_match(ID, (string)($d['v'] ?? ''))) return null;
    $pic = (string)($d['pic'] ?? ''); if (strlen($pic) > 200000 || !preg_match('#^(data:image/jpeg;base64,[A-Za-z0-9+/=]+)?$#', $pic)) $pic = '';
    return ['name' => mb_substr((string)($d['name'] ?? '作品'), 0, 40), 't' => (int)($d['t'] ?? 0), 'W' => (int)($d['W'] ?? 0), 'H' => (int)($d['H'] ?? 0), 'pic' => $pic, 'fl' => $d['fl'], 'fs' => $d['fs'], 'v' => $d['v']] + (preg_match(BLOB, (string)($d['fr'] ?? '')) ? ['fr' => $d['fr']] : []); // fr=参考の画像（ないこともある）
}

try {
    data_ready();
    if (!$post) switch ($a) {
        case 'list': $me = (string)($_GET['me'] ?? ''); $x = ['ver' => build()] + (preg_match(CID, $me) ? ['seat' => seat($me, $_GET)] : []); // 席を決めてから一覧を読む
            $w = $works(); if ((string)($_GET['rev'] ?? '') === (string)$w['rev']) send(['same' => true] + $x); send($x + ['rev' => $w['rev'], 'docs' => (object)$w['docs']]);
        case 'get': send(['doc' => $works()['docs'][$id] ?? null]);
        case 'blob':
            if (!preg_match(BLOB, $id) || !is_file($bf($id))) send(['error' => 'missing'], 404);
            header('Content-Type: application/json'); header('Cache-Control: private, max-age=31536000, immutable');
            $h = fopen($bf($id), 'rb'); fseek($h, strlen(GUARD)); fpassthru($h); exit;
        case 'history': send(['list' => array_map(fn($h) => ['at' => $h['at'], 'name' => $h['d']['name'], 'pic' => $h['d']['pic']], (read_store('history') ?? [])[$id] ?? [])]);
    } else switch ($a) {
        case 'upload':
            $in = fopen('php://input', 'rb'); $i = bin2hex(random_bytes(16)); $t = $bf($i) . '.tmp.php'; $o = @fopen($t, 'wb');
            if (!$o) send(['error' => 'write'], 507);
            $n = (int)fwrite($o, GUARD); $c = stream_copy_to_stream($in, $o, 60000000); $ok = fclose($o);
            $want = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
            if (!$ok || !$c || ($want && $c !== $want)) { @unlink($t); send(['error' => $want > 60000000 ? 'too_large' : 'write'], 507); }
            rename($t, $bf($i)); send(['id' => $i]);
        case 'leave': // 席を立つ／譲った端末が送り終えた
            if (preg_match(CID, $id)) locked(function () use ($id) { $s = read_store('seat'); if (!$s) return; if (($s['cid'] ?? '') === $id) write_store('seat', []); elseif (($s['prev'] ?? '') === $id) { unset($s['prev'], $s['took']); write_store('seat', $s); } });
            send(['ok' => true]);
        case 'set':
            $q = $body(); $d = clean_doc($q['doc'] ?? null); if (!$d || !preg_match(ID, $id)) send(['error' => 'bad'], 400);
            locked(function () use ($q, $d, $id, $works, $save, $clean, $bf) {
                $w = $works(); $old = $w['docs'][$id] ?? null;
                if (($old['v'] ?? '') !== (string)($q['prev'] ?? '')) send(['error' => 'conflict'], 409); // ほかの端末が先に直していた
                if (empty($d['del'])) foreach (['fl', 'fs', 'fr'] as $k) if (isset($d[$k]) && !is_file($bf($d[$k]))) send(['error' => 'missing'], 409);
                $h = read_store('history') ?? [];
                if (!empty($d['del'])) unset($h[$id]);
                elseif ($old && empty($old['del'])) { $l = $h[$id] ?? []; if (!$l || $l[0]['at'] < time() - HISTORY_GAP) { array_unshift($l, ['at' => time(), 'd' => $old]); $h[$id] = array_slice($l, 0, HISTORY_MAX); } }
                write_store('history', $h);
                $w['docs'][$id] = $d; $r = $save($w); if (random_int(1, 20) === 1) $clean($w);
                send(['ok' => true, 'rev' => $r]);
            });
        case 'rm': // 今の作品・前の状態のどちらかで使っていれば残す
            if (!preg_match(BLOB, $id)) send(['error' => 'bad'], 400);
            locked(function () use ($id, $works, $used, $bf) { if (!isset($used($works())[$id])) @unlink($bf($id)); });
            send(['ok' => true]);
        case 'restore': // 前の状態を、別の作品として取り出す
            locked(function () use ($id, $works, $save) {
                $at = (int)($_GET['at'] ?? 0); $w = $works();
                foreach ((read_store('history') ?? [])[$id] ?? [] as $h) if ($h['at'] === $at) {
                    $d = $h['d']; $d['name'] = mb_substr($d['name'], 0, 28) . '（' . date('n/j G:i', $at) . '）'; $d['t'] = (int)(microtime(true) * 1000); $d['v'] = 'r' . bin2hex(random_bytes(8));
                    $w['docs']['r' . bin2hex(random_bytes(8))] = $d; $save($w); send(['ok' => true, 'name' => $d['name']]);
                }
                send(['error' => 'missing'], 404);
            });
    }
    send(['error' => 'unknown'], 400);
} catch (Throwable $e) { error_log('paint: ' . $e->getMessage()); send(['error' => 'server'], 500); }
