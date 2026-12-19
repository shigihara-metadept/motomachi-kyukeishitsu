<?php
/* ============================================================
   パスワードを変換するだけの道具。
   ブラウザで admin/hash.php を開いて、決めたパスワードを入れると
   config.php に貼り付ける文字列が出ます。
   設定が済んだら、このファイルは消すかリネームしてください。
   ============================================================ */
header('Content-Type: text/html; charset=utf-8');
$out = '';
if (isset($_POST['pw']) && $_POST['pw'] !== '') {
    $out = password_hash($_POST['pw'], PASSWORD_DEFAULT);
}
?>
<!DOCTYPE html><html lang="ja"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>パスワード変換</title>
<style>
body{font-family:-apple-system,"Hiragino Sans",sans-serif;background:#1b1714;color:#f3ece4;
 margin:0;padding:24px;line-height:1.8}
.box{max-width:560px;margin:0 auto}
input{width:100%;padding:14px;font-size:16px;border-radius:10px;border:1px solid #4a3b2e;
 background:#241e1a;color:#fff;box-sizing:border-box}
button{width:100%;margin-top:12px;padding:14px;font-size:16px;border:0;border-radius:10px;
 background:#B85042;color:#fff;font-weight:700}
code{display:block;word-break:break-all;background:#241e1a;padding:14px;border-radius:10px;
 margin-top:16px;border:1px solid #4a3b2e;font-size:14px}
h1{font-size:19px}
p{font-size:14px;color:#c9b9a8}
</style></head><body><div class="box">
<h1>管理画面のパスワード変換</h1>
<p>決めたパスワードを入れて「変換する」を押してください。出てきた文字列を config.php の ADMIN_PASSWORD_HASH に貼り付けます。</p>
<form method="post">
<input type="text" name="pw" placeholder="決めたパスワード" autocomplete="off">
<button type="submit">変換する</button>
</form>
<?php if ($out !== '') { echo '<code>' . htmlspecialchars($out, ENT_QUOTES, 'UTF-8') . '</code>'; } ?>
<p style="margin-top:24px">設定が終わったら、このファイル（hash.php）は削除してください。</p>
</div></body></html>
