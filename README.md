# ドローイング着色ツール

線画を取り込み、線を掃除して、決めたパレットの色だけで塗るツール。`main` に送ると、GitHub Actions が FTP で `/public_html/paint/` に自動でアップする。

- `app.html` 画面とツール本体（vanilla JS、外部ライブラリなし。画像の処理は端末の中だけ）
- `server.js` サーバーとのつなぎ（保存・端末どうしの共有・共有画面）
- `index.php` 入口とログイン / `api.php` 作品の保存 / `lib.php` 共通処理
- `data/` サーバー上にだけある保存データ（作品・パスワード・前の状態）。Git にもアップにも含めない

自動アップに必要な Secrets: `FTP_SERVER` `FTP_USERNAME` `FTP_PASSWORD`

パスワードを忘れたら、サーバーの `data/auth.php` だけを消して開き直すと、決め直せる（作品は消えない）。
