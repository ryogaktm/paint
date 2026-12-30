<?php
// 着色ツール サーバー側の共通処理（ログイン・保存）
declare(strict_types=1);
date_default_timezone_set('Asia/Tokyo');
const DATA = __DIR__ . '/data';
const GUARD = "<?php http_response_code(404); exit; ?>\n"; // data/ の中を直接開かれても中身を出さない
const COOKIE = 'nuri_login';
const KEEP_DAYS = 180;      // ログインを覚えておく日数
const HISTORY_MAX = 20;     // 作品ごとに残す「前の状態」の数
const HISTORY_GAP = 600;    // 前の状態を残す間隔（秒）

// ツールの版。中身を入れ替えるたびに変わる
function build(): string { $s = ''; foreach (['app.html', 'server.js', 'api.php', 'lib.php'] as $f) $s .= @filemtime(__DIR__ . "/$f") . '-' . @filesize(__DIR__ . "/$f") . '/'; return substr(md5($s), 0, 12); }

function data_ready(): void {
    foreach ([DATA, DATA . '/blobs'] as $d) if (!is_dir($d)) @mkdir($d, 0755, true);
    $h = DATA . '/.htaccess';
    if (!is_file($h)) @file_put_contents($h, "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nOrder allow,deny\nDeny from all\n</IfModule>\n");
}
function read_store(string $name): ?array {
    $s = @file_get_contents(DATA . "/$name.php");
    if ($s === false) return null;
    $a = json_decode(substr($s, strlen(GUARD)), true);
    return is_array($a) ? $a : null;
}
function write_store(string $name, array $v): bool {
    $j = json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($j === false) return false;
    $f = DATA . "/$name.php"; $t = $f . '.' . bin2hex(random_bytes(4)) . '.tmp.php';
    if (@file_put_contents($t, GUARD . $j) !== strlen(GUARD . $j)) { @unlink($t); return false; }
    return @rename($t, $f);
}
// 同時に書き込まないよう、順番に通す
function locked(callable $fn) {
    data_ready();
    $l = @fopen(DATA . '/lock', 'c');
    if (!$l || !flock($l, LOCK_EX)) throw new RuntimeException('lock');
    try { return $fn(); } finally { flock($l, LOCK_UN); fclose($l); }
}

/* ---- ログイン ---- */
function is_https(): bool {
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https' || ($_SERVER['SERVER_PORT'] ?? '') === '443';
}
function cookie_path(): string { return rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/') . '/'; }
function put_cookie(string $v, int $exp): void {
    setcookie(COOKIE, $v, ['expires' => $exp, 'path' => cookie_path(), 'httponly' => true, 'samesite' => 'Lax', 'secure' => is_https()]);
}
function has_password(): bool { return is_file(DATA . '/auth.php'); }
function logged_in(): bool {
    $c = $_COOKIE[COOKIE] ?? '';
    if (!is_string($c) || !preg_match('/^[0-9a-f]{64}$/', $c)) return false;
    $exp = (read_store('auth')['tokens'] ?? [])[hash('sha256', $c)] ?? 0;
    return $exp > time();
}
function new_token(array &$a): void {
    $t = bin2hex(random_bytes(32)); $exp = time() + KEEP_DAYS * 86400;
    $a['tokens'] = array_filter($a['tokens'] ?? [], fn($e) => $e > time());
    $a['tokens'][hash('sha256', $t)] = $exp;
    put_cookie($t, $exp);
}
// 失敗が続いたら15分待たせる
function login(string $pw): string {
    return locked(function () use ($pw) {
        $a = read_store('auth'); if (!$a) return 'error';
        $ip = hash('sha256', $_SERVER['REMOTE_ADDR'] ?? ''); $now = time();
        $f = array_filter(read_store('fails') ?? [], fn($x) => $x[1] > $now - 900);
        if (($f[$ip][0] ?? 0) >= 8 || array_sum(array_column($f, 0)) >= 60) return 'wait';
        if (!password_verify($pw, $a['hash'])) { $f[$ip] = [($f[$ip][0] ?? 0) + 1, $now]; write_store('fails', $f); return 'bad'; }
        unset($f[$ip]); write_store('fails', $f);
        new_token($a);
        return write_store('auth', $a) ? 'ok' : 'error';
    });
}
function first_password(string $pw): bool {
    return locked(function () use ($pw) {
        if (has_password()) return false;
        $a = ['hash' => password_hash($pw, PASSWORD_DEFAULT), 'tokens' => []];
        new_token($a);
        return write_store('auth', $a);
    });
}
function logout(): void {
    $c = $_COOKIE[COOKIE] ?? '';
    if (is_string($c) && $c !== '') locked(function () use ($c) { $a = read_store('auth'); if ($a) { unset($a['tokens'][hash('sha256', $c)]); write_store('auth', $a); } });
    put_cookie('', 1);
}
