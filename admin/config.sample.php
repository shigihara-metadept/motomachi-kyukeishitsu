<?php
/* ============================================================
   元町休憩室 管理サイト — 設定ファイル（見本）
   ------------------------------------------------------------
   このファイルを config.php という名前でコピーして、
   中身を実際の値に書き換えてください。
   config.php は絶対に公開リポジトリに入れないでください。
   ============================================================ */

/* ---- ① 管理画面のログインパスワード ----
   ADMIN_ID は管理者ID。パスワードは下の手順で変換します。
   ブラウザで admin/hash.php を開くと変換後の文字列が出ます。
   その文字列を ADMIN_PASSWORD_HASH に貼り付けてください。      */
define('ADMIN_ID', 'motomachikanri');
define('ADMIN_PASSWORD_HASH', '$2y$10$ここに変換後の文字列を貼る');

/* ---- ② SwitchBot のトークン ----
   SwitchBotアプリ → プロフィール → 設定 → アプリバージョンを10回タップ
   → 開発者向けオプション → トークンを取得                      */
define('SWITCHBOT_TOKEN',  'ここにトークン');
define('SWITCHBOT_SECRET', 'ここにシークレット');

/* ---- ③ 操作する機器 ----
   deviceId は、管理画面の「機器を調べる」ボタンで一覧が出ます。
   type は plug / ac / lock / light のいずれか。
     plug  … プラグミニ・ボット（コンセントのオンオフ）
     light … ハブ経由の赤外線照明
     ac    … ハブ経由の赤外線エアコン
     lock  … スマートロック（ロック Pro）
   使わない機器は deviceId を空のままにすれば、画面に出ません。 */
$DEVICES = array(
    array(
        'key'      => 'light',
        'name'     => '照明',
        'type'     => 'light',
        'deviceId' => '',
        'note'     => '店内の照明',
    ),
    array(
        'key'      => 'ac',
        'name'     => 'エアコン',
        'type'     => 'ac',
        'deviceId' => '',
        'note'     => '店内の空調',
    ),
    array(
        'key'      => 'usen',
        'name'     => 'USEN',
        'type'     => 'plug',
        'deviceId' => '',
        'note'     => '店内BGM（プラグミニで電源を切る）',
    ),
    array(
        'key'      => 'lock',
        'name'     => 'オートロック',
        'type'     => 'lock',
        'deviceId' => '',
        'note'     => '入口の鍵',
    ),
);

/* ---- ④ エアコンの初期設定 ----
   mode: 1=自動 2=冷房 3=除湿 4=送風 5=暖房
   fan : 1=自動 2=弱 3=中 4=強                                   */
define('AC_DEFAULT_TEMP', 26);
define('AC_DEFAULT_MODE', 2);
define('AC_DEFAULT_FAN',  1);

/* ---- ⑤ 安全装置 ----
   解錠（鍵を開ける）を管理画面から行えるようにするか。
   false にすると、施錠だけができて解錠はできなくなります。      */
define('ALLOW_REMOTE_UNLOCK', true);

/* ---- ⑥ タイムゾーン ---- */
date_default_timezone_set('Asia/Tokyo');

/* ---- ⑦ 定時実行の鍵 ----
   サーバーのcronが使えず、外部のサービスから時報代わりに
   admin/cron.php?key=... を叩いてもらう場合に使います。
   適当な長い文字列（英数字20文字くらい）にしてください。     */
define('CRON_KEY', 'ここに長い英数字');
