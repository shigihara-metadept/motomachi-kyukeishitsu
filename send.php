<?php
/* ============================================================
   元町休憩室 SELF CAFE — お申込みフォーム 送信処理
   apply.html から POST されたデータを
   ① 店舗（info@kyuukeizyo.com）へ通知
   ② お申込みされた方へ自動返信（差出人 info@kyuukeizyo.com）
   ------------------------------------------------------------
   設置場所：apply.html と同じ階層にアップロードしてください
   必要環境：PHP が動くサーバー（mail 関数が使えること）
   ============================================================ */

mb_language('Japanese');
mb_internal_encoding('UTF-8');

/* ---------- 設定（必要ならここだけ変更） ---------- */
$TO_MAIL   = 'info@kyuukeizyo.com';   // 申込みの通知先
$FROM_MAIL = 'info@kyuukeizyo.com';   // 差出人（必ず自社ドメインのアドレス）
$SHOP_NAME = '元町休憩室 SELF CAFE';

/* ---------- レスポンス ---------- */
header('Content-Type: application/json; charset=UTF-8');

function fail($code, $msg) {
    http_response_code($code);
    echo json_encode(array('ok' => false, 'message' => $msg), JSON_UNESCAPED_UNICODE);
    exit;
}

if (!isset($_SERVER['REQUEST_METHOD']) || $_SERVER['REQUEST_METHOD'] !== 'POST') {
    fail(405, 'POSTでアクセスしてください。');
}

/* ---------- 入力の取り出し（ヘッダーインジェクション対策込み） ---------- */
function pick($key, $max, $oneline) {
    $v = isset($_POST[$key]) ? (string)$_POST[$key] : '';
    $v = str_replace(array("\r", "\0"), '', $v);   // CR・NUL を除去
    if ($oneline) {
        $v = str_replace("\n", ' ', $v);           // 1行項目は改行も潰す
    }
    $v = trim($v);
    return mb_substr($v, 0, $max);
}

$plan     = pick('plan',     200,  true);
$name     = pick('name',     100,  true);
$kana     = pick('kana',     100,  true);
$email    = pick('email',    200,  true);
$tel      = pick('tel',       40,  true);
$pay      = pick('pay',       40,  true);
$start    = pick('start',     40,  true);
$lineName = pick('lineName', 100,  true);
$message  = pick('message', 3000, false);
$agree    = pick('agree',     10,  true);

/* ---------- サーバー側の入力チェック ---------- */
$errors = array();
if ($plan  === '') { $errors[] = 'プラン'; }
if ($name  === '') { $errors[] = 'お名前'; }
if ($kana  === '') { $errors[] = 'フリガナ'; }
if ($tel   === '') { $errors[] = '電話番号'; }
if ($pay   === '') { $errors[] = 'お支払い方法'; }
if ($agree === '') { $errors[] = '個人情報の取り扱いへの同意'; }
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) { $errors[] = 'メールアドレス'; }

if (count($errors) > 0) {
    fail(400, '入力に不足があります：' . implode('／', $errors));
}

/* ---------- 簡易スパム対策（本文のURLが多すぎる場合ははじく） ---------- */
if (preg_match_all('#https?://#i', $message) > 3) {
    fail(400, '送信内容を確認できませんでした。');
}

/* ---------- 空欄を読みやすい表記に ---------- */
$startTxt    = ($start    === '') ? '（指定なし）' : $start;
$lineNameTxt = ($lineName === '') ? '（未記入）'   : $lineName;
$messageTxt  = ($message  === '') ? '（なし）'     : $message;

date_default_timezone_set('Asia/Tokyo');
$when = date('Y年n月j日 H:i');
$ip   = isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '不明';
$line = '──────────────────────────────';

/* ============================================================
   ① 店舗への通知メール
   ============================================================ */
$body  = $SHOP_NAME . " ウェブサイトのお申込みフォームから、\n";
$body .= "新しいお申込みが届きました。\n\n";
$body .= $line . "\n";
$body .= "■ ご希望のプラン\n"       . $plan        . "\n\n";
$body .= "■ お名前\n"               . $name . '（' . $kana . "）\n\n";
$body .= "■ メールアドレス\n"       . $email       . "\n\n";
$body .= "■ 電話番号\n"             . $tel         . "\n\n";
$body .= "■ お支払い方法\n"         . $pay         . "\n\n";
$body .= "■ ご利用開始の希望日\n"   . $startTxt    . "\n\n";
$body .= "■ 公式LINEのご登録名\n"   . $lineNameTxt . "\n\n";
$body .= "■ ご質問・ご要望\n"       . $messageTxt  . "\n";
$body .= $line . "\n";
$body .= "受信日時：" . $when . "\n";
$body .= "送信元IP：" . $ip . "\n";

$headers  = 'From: ' . mb_encode_mimeheader($SHOP_NAME) . ' <' . $FROM_MAIL . '>' . "\r\n";
$headers .= 'Reply-To: ' . $email . "\r\n";
$headers .= 'X-Mailer: PHP/' . phpversion();

$subject = '【元町休憩室】メンバーシップお申込み（' . $name . ' 様）';

$sent = mb_send_mail($TO_MAIL, $subject, $body, $headers, '-f' . $FROM_MAIL);

if (!$sent) {
    fail(500, 'メールの送信に失敗しました。時間をおいてお試しください。');
}

/* ============================================================
   ② お申込者への自動返信
   ============================================================ */
$auto  = $name . " 様\n\n";
$auto .= "このたびは " . $SHOP_NAME . " のメンバーシップにお申込みいただき、\n";
$auto .= "誠にありがとうございます。\n\n";
$auto .= "以下の内容でお申込みを受け付けいたしました。\n";
$auto .= "担当者が確認のうえ、通常1〜2営業日以内にご連絡いたします。\n\n";
$auto .= $line . "\n";
$auto .= "■ ご希望のプラン ：" . $plan  . "\n";
$auto .= "■ お名前         ：" . $name . '（' . $kana . "）\n";
$auto .= "■ メールアドレス ：" . $email . "\n";
$auto .= "■ 電話番号       ：" . $tel   . "\n";
$auto .= "■ お支払い方法   ：" . $pay   . "\n";
$auto .= $line . "\n\n";
$auto .= "【このあとの流れ】\n";
$auto .= "1. 担当者よりお支払い方法のご案内をお送りします\n";
$auto .= "2. お手続き完了後、あなた専用のQRコードをお届けします\n";
$auto .= "3. 店内では受付不要。機械で商品を選んでQRをかざすだけです\n\n";
$auto .= "※本メールにそのままご返信いただけます。\n";
$auto .= "※お心当たりのない場合は、お手数ですが本メールへご返信ください。\n\n";
$auto .= $line . "\n";
$auto .= $SHOP_NAME . "\n";
$auto .= "〒650-0022 兵庫県神戸市中央区元町通3丁目11-9 2階\n";
$auto .= "営業時間 8:00〜20:00（年中無休）\n";
$auto .= "お問い合わせ：" . $FROM_MAIL . "\n";
$auto .= "運営：株式会社leap\n";
$auto .= $line . "\n";

$autoHeaders  = 'From: ' . mb_encode_mimeheader($SHOP_NAME) . ' <' . $FROM_MAIL . '>' . "\r\n";
$autoHeaders .= 'Reply-To: ' . $FROM_MAIL . "\r\n";
$autoHeaders .= 'X-Mailer: PHP/' . phpversion();

@mb_send_mail($email, '【' . $SHOP_NAME . '】お申込みを受け付けました', $auto, $autoHeaders, '-f' . $FROM_MAIL);

/* ---------- 完了 ---------- */
echo json_encode(array('ok' => true), JSON_UNESCAPED_UNICODE);
