<?php
/* ============================================================
   元町休憩室 SELF CAFE — お問い合わせフォーム 送信処理
   index.html の #contact から POST されたデータを
   ① 店舗（info@kyuukeizyo.com）へ通知
   ② 送信者へ自動返信（差出人 info@kyuukeizyo.com）
   ------------------------------------------------------------
   設置場所：index.html と同じ階層にアップロードしてください
   必要環境：PHP が動くサーバー（mail 関数が使えること）
   ============================================================ */

mb_language('Japanese');
mb_internal_encoding('UTF-8');

$TO_MAIL   = 'info@kyuukeizyo.com';
$FROM_MAIL = 'info@kyuukeizyo.com';
$SHOP_NAME = '元町休憩室 SELF CAFE';

header('Content-Type: application/json; charset=UTF-8');

function fail($code, $msg) {
    http_response_code($code);
    echo json_encode(array('ok' => false, 'message' => $msg), JSON_UNESCAPED_UNICODE);
    exit;
}

if (!isset($_SERVER['REQUEST_METHOD']) || $_SERVER['REQUEST_METHOD'] !== 'POST') {
    fail(405, 'POSTでアクセスしてください。');
}

function pick($key, $max, $oneline) {
    $v = isset($_POST[$key]) ? (string)$_POST[$key] : '';
    $v = str_replace(array("\r", "\0"), '', $v);
    if ($oneline) { $v = str_replace("\n", ' ', $v); }
    return mb_substr(trim($v), 0, $max);
}

$type    = pick('type',    100,  true);
$name    = pick('name',    100,  true);
$email   = pick('email',   200,  true);
$tel     = pick('tel',      40,  true);
$message = pick('message', 5000, false);
$agree   = pick('agree',    10,  true);

$errors = array();
if ($type    === '') { $errors[] = 'お問い合わせの種類'; }
if ($name    === '') { $errors[] = 'お名前'; }
if ($message === '') { $errors[] = 'お問い合わせ内容'; }
if ($agree   === '') { $errors[] = '個人情報の取り扱いへの同意'; }
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) { $errors[] = 'メールアドレス'; }

if (count($errors) > 0) {
    fail(400, '入力に不足があります：' . implode('／', $errors));
}

if (preg_match_all('#https?://#i', $message) > 5) {
    fail(400, '送信内容を確認できませんでした。');
}

date_default_timezone_set('Asia/Tokyo');
$when = date('Y年n月j日 H:i');
$ip   = isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '不明';
$line = '──────────────────────────────';
$telTxt = ($tel === '') ? '（未記入）' : $tel;

/* ---------- 店舗への通知 ---------- */
$body  = $SHOP_NAME . " ウェブサイトのお問い合わせフォームから、\n";
$body .= "新しいお問い合わせが届きました。\n\n";
$body .= $line . "\n";
$body .= "■ お問い合わせの種類\n" . $type  . "\n\n";
$body .= "■ お名前\n"             . $name  . "\n\n";
$body .= "■ メールアドレス\n"     . $email . "\n\n";
$body .= "■ 電話番号\n"           . $telTxt . "\n\n";
$body .= "■ お問い合わせ内容\n"   . $message . "\n";
$body .= $line . "\n";
$body .= "受信日時：" . $when . "\n";
$body .= "送信元IP：" . $ip . "\n";

$headers  = 'From: ' . mb_encode_mimeheader($SHOP_NAME) . ' <' . $FROM_MAIL . '>' . "\r\n";
$headers .= 'Reply-To: ' . $email . "\r\n";
$headers .= 'X-Mailer: PHP/' . phpversion();

$sent = mb_send_mail($TO_MAIL, '【元町休憩室】お問い合わせ（' . $name . ' 様）', $body, $headers, '-f' . $FROM_MAIL);

if (!$sent) {
    fail(500, 'メールの送信に失敗しました。時間をおいてお試しください。');
}

/* ---------- 送信者への自動返信 ---------- */
$auto  = $name . " 様\n\n";
$auto .= "このたびは " . $SHOP_NAME . " へお問い合わせいただき、\n";
$auto .= "誠にありがとうございます。\n\n";
$auto .= "以下の内容でお問い合わせを受け付けいたしました。\n";
$auto .= "担当者が確認のうえ、通常1〜2営業日以内にご返信いたします。\n\n";
$auto .= $line . "\n";
$auto .= "■ お問い合わせの種類：" . $type . "\n";
$auto .= "■ お名前            ：" . $name . "\n";
$auto .= "■ メールアドレス    ：" . $email . "\n";
$auto .= "■ 電話番号          ：" . $telTxt . "\n\n";
$auto .= "■ お問い合わせ内容\n" . $message . "\n";
$auto .= $line . "\n\n";
$auto .= "※本メールにそのままご返信いただけます。\n";
$auto .= "※お心当たりのない場合は、お手数ですが本メールへご返信ください。\n\n";
$auto .= $line . "\n";
$auto .= $SHOP_NAME . "\n";
$auto .= "〒650-0022 兵庫県神戸市中央区元町通3丁目11-9 2階\n";
$auto .= "営業時間 8:00〜20:00（年中無休）\n";
$auto .= "お問い合わせ：" . $FROM_MAIL . "\n";
$auto .= "運営：東方一永株式会社\n";
$auto .= $line . "\n";

$autoHeaders  = 'From: ' . mb_encode_mimeheader($SHOP_NAME) . ' <' . $FROM_MAIL . '>' . "\r\n";
$autoHeaders .= 'Reply-To: ' . $FROM_MAIL . "\r\n";
$autoHeaders .= 'X-Mailer: PHP/' . phpversion();

@mb_send_mail($email, '【' . $SHOP_NAME . '】お問い合わせを受け付けました', $auto, $autoHeaders, '-f' . $FROM_MAIL);

echo json_encode(array('ok' => true), JSON_UNESCAPED_UNICODE);
