<?php
// 入口。ログインしていれば着色ツール、していなければパスワードの画面
declare(strict_types=1);
require __DIR__ . '/lib.php';
header('Cache-Control: no-store');
header('X-Frame-Options: SAMEORIGIN');
data_ready();
$msg = ''; $first = !has_password();
if (!is_writable(DATA)) { http_response_code(500); $msg = 'サーバーの data フォルダに書き込めません。WinSCPで data のパーミッションを 755 にしてください。'; }
elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $site = $_SERVER['HTTP_SEC_FETCH_SITE'] ?? 'same-origin';
    $pw = (string)($_POST['pw'] ?? '');
    if (!in_array($site, ['same-origin', 'none'], true)) { http_response_code(403); $msg = 'もう一度やり直してください。'; }
    elseif (isset($_POST['out'])) { logout(); header('Location: ./'); exit; }
    elseif ($first) {
        if (mb_strlen($pw) < 4) $msg = '4文字以上にしてください。';
        elseif ($pw !== (string)($_POST['pw2'] ?? '')) $msg = '2つのパスワードが違います。';
        elseif (first_password($pw)) { header('Location: ./'); exit; }
        else $msg = '設定できませんでした。画面を開き直してください。';
    } else {
        $r = login($pw);
        if ($r === 'ok') { header('Location: ./'); exit; }
        $msg = ['bad' => 'パスワードが違います。', 'wait' => '間違いが続いたので、15分ほど待ってからやり直してください。'][$r] ?? 'ログインできませんでした。';
    }
}
if (logged_in()) {
    $v = (string)filemtime(__DIR__ . '/server.js');
    echo str_replace('<!--server-->', '<script>window.nuriVer="' . build() . '"</script><script src="server.js?v=' . $v . '"></script>', (string)file_get_contents(__DIR__ . '/app.html'));
    exit;
}
?><!DOCTYPE html>
<html lang="ja"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">
<title>ドローイング着色ツール</title><link rel="manifest" href="manifest.webmanifest"><link rel="apple-touch-icon" href="icons/apple-touch-icon.png"><link rel="icon" href="icons/icon-192.png">
<script>if(location.protocol==='http:'&&!/^(localhost|127\.)/.test(location.hostname))location.replace('https:'+location.href.slice(5))</script>
<style>:root{color-scheme:light dark;--bg:light-dark(#fff,#1d1d1d);--ink:light-dark(#0d0d0d,#f2f2f2)}*{box-sizing:border-box}[hidden]{display:none!important}body{margin:0;min-height:100dvh;background:#f5e400;color:var(--ink);font:16px/1.6 "Hiragino Sans","Yu Gothic",sans-serif;display:grid;place-items:center;padding:20px}main{width:min(400px,100%);background:var(--bg);border-radius:14px;padding:26px}h1{font-size:22px;margin:0 0 6px}p{margin:0 0 18px}label{display:block;font-weight:700;margin-bottom:14px}input{display:block;width:100%;margin-top:6px;min-height:48px;padding:8px 12px;font-size:17px;border:1px solid #767676;border-radius:8px;background:var(--bg);color:inherit}button{width:100%;min-height:50px;border:0;border-radius:10px;background:#d20047;color:#fff;font-size:17px;font-weight:700}:focus-visible{outline:3px solid #009ca8;outline-offset:2px}.e{background:#d20047;color:#fff;border-radius:8px;padding:10px 12px;font-weight:700}</style></head>
<body><main><h1>ドローイング着色ツール</h1>
<?php if ($msg): ?><p class="e" role="alert"><?= htmlspecialchars($msg) ?></p><?php endif ?>
<form method="post"><input type="text" name="user" value="paint" autocomplete="username" hidden>
<?php if ($first): ?><p>はじめに、このツールのパスワードを決めてください。次からはこのパスワードで開きます。</p>
<label>パスワード（4文字以上）<input type="password" name="pw" autocomplete="new-password" minlength="4" required autofocus></label><label>もう一度<input type="password" name="pw2" autocomplete="new-password" required></label><button>決めて始める</button>
<?php else: ?><p>一度入れば、この端末では<?= KEEP_DAYS ?>日間そのまま開けます。</p><label>パスワード<input type="password" name="pw" autocomplete="current-password" required autofocus></label><button>開く</button><?php endif ?>
</form></main></body></html>
