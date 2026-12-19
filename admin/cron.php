<?php
/* ============================================================
   元町休憩室 管理サイト — 定時オンオフの実行役
   サーバーのcronから1分ごとに呼ばれて、
   その時刻に設定されたタイマーがあれば実行する。
   例）* * * * * /usr/bin/php /home/あなた/admin/cron.php >/dev/null 2>&1
   ブラウザから直接開かれても動かないように鍵を付けています。
   ============================================================ */

$isCli = (php_sapi_name() === 'cli');
require_once dirname(__FILE__) . '/config.php';
define('DATA_DIR', dirname(__FILE__) . '/data');
define('SB_BASE', 'https://api.switch-bot.com/v1.1');

/* ブラウザから呼ぶ場合は ?key=（CRON_KEY）が要る */
if (!$isCli) {
    header('Content-Type: text/plain; charset=utf-8');
    $given = isset($_GET['key']) ? (string)$_GET['key'] : '';
    if (!defined('CRON_KEY') || CRON_KEY === '' || $given !== CRON_KEY) {
        http_response_code(403);
        echo "NG";
        exit;
    }
}

function c_log($who, $text, $result) {
    $file = DATA_DIR . '/log.json';
    $list = array();
    if (file_exists($file)) {
        $j = json_decode(file_get_contents($file), true);
        if (is_array($j)) { $list = $j; }
    }
    array_unshift($list, array(
        'at' => date('Y-m-d H:i:s'), 'who' => $who, 'text' => $text, 'result' => $result,
    ));
    if (count($list) > 300) { $list = array_slice($list, 0, 300); }
    @file_put_contents($file, json_encode($list, JSON_UNESCAPED_UNICODE), LOCK_EX);
}

function c_headers() {
    $token = SWITCHBOT_TOKEN; $secret = SWITCHBOT_SECRET;
    $t = (string)round(microtime(true) * 1000);
    $nonce = sprintf('%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
        mt_rand(0,0xffff), mt_rand(0,0xffff), mt_rand(0,0xffff),
        mt_rand(0,0x0fff)|0x4000, mt_rand(0,0x3fff)|0x8000,
        mt_rand(0,0xffff), mt_rand(0,0xffff), mt_rand(0,0xffff));
    $sign = strtoupper(base64_encode(hash_hmac('sha256', $token . $t . $nonce, $secret, true)));
    return array('Authorization: ' . $token, 'sign: ' . $sign, 't: ' . $t,
                 'nonce: ' . $nonce, 'Content-Type: application/json; charset=utf8');
}

function c_post($deviceId, $body) {
    $ch = curl_init(SB_BASE . '/devices/' . rawurlencode($deviceId) . '/commands');
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, c_headers());
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
    curl_setopt($ch, CURLOPT_TIMEOUT, 15);
    $res = curl_exec($ch);
    $err = curl_error($ch);
    curl_close($ch);
    if ($res === false) { return array(false, '通信できません（' . $err . '）'); }
    $j = json_decode($res, true);
    $sc = is_array($j) && isset($j['statusCode']) ? (int)$j['statusCode'] : 0;
    if ($sc !== 100) { return array(false, 'コード ' . $sc); }
    return array(true, '');
}

/* ---- 設定を読む ---- */
$file = DATA_DIR . '/schedule.json';
if (!file_exists($file)) { if ($isCli) { echo "no schedule\n"; } else { echo "OK (0)"; } exit; }
$items = json_decode(file_get_contents($file), true);
if (!is_array($items)) { if (!$isCli) { echo "OK (0)"; } exit; }

$nowTime = date('H:i');
$nowDay  = (int)date('w');   /* 0=日 … 6=土 */
$stamp   = date('Y-m-d H:i');

/* ---- 二重実行の防止（同じ分に同じタイマーを2回動かさない） ---- */
$doneFile = DATA_DIR . '/cron-done.json';
$done = array();
if (file_exists($doneFile)) {
    $j = json_decode(file_get_contents($doneFile), true);
    if (is_array($j)) { $done = $j; }
}

$ran = 0;
foreach ($items as $it) {
    if (empty($it['enabled'])) { continue; }
    if ($it['time'] !== $nowTime) { continue; }
    if (!in_array($nowDay, $it['days'], true)) { continue; }

    $mark = $it['id'] . '@' . $stamp;
    if (isset($done[$mark])) { continue; }

    /* 機器を探す */
    $dev = null;
    foreach ($DEVICES as $d) {
        if ($d['key'] === $it['key'] && $d['deviceId'] !== '') { $dev = $d; break; }
    }
    if ($dev === null) { continue; }

    /* 送るコマンドを組み立てる */
    $op = $it['op'];
    $body = null; $label = '';
    if ($dev['type'] === 'lock') {
        if ($op === 'unlock' && !ALLOW_REMOTE_UNLOCK) { continue; }
        $body  = array('command' => ($op === 'lock' ? 'lock' : 'unlock'), 'parameter' => 'default', 'commandType' => 'command');
        $label = $dev['name'] . 'を' . ($op === 'lock' ? '施錠' : '解錠');
    } elseif ($dev['type'] === 'ac') {
        if ($op === 'on') {
            $t = isset($it['opt']['temp']) ? (int)$it['opt']['temp'] : AC_DEFAULT_TEMP;
            $m = isset($it['opt']['mode']) ? (int)$it['opt']['mode'] : AC_DEFAULT_MODE;
            $f = isset($it['opt']['fan'])  ? (int)$it['opt']['fan']  : AC_DEFAULT_FAN;
            $body  = array('command' => 'setAll', 'parameter' => $t . ',' . $m . ',' . $f . ',on', 'commandType' => 'command');
            $label = $dev['name'] . 'をオン（' . $t . '℃）';
        } else {
            $body  = array('command' => 'turnOff', 'parameter' => 'default', 'commandType' => 'command');
            $label = $dev['name'] . 'をオフ';
        }
    } else { /* plug / light */
        $body  = array('command' => ($op === 'on' ? 'turnOn' : 'turnOff'), 'parameter' => 'default', 'commandType' => 'command');
        $label = $dev['name'] . 'を' . ($op === 'on' ? 'オン' : 'オフ');
    }

    list($ok, $err) = c_post($dev['deviceId'], $body);
    c_log('タイマー', $label, $ok ? '成功' : ('失敗：' . $err));
    $done[$mark] = time();
    $ran++;
}

/* 古い記録を捨てる（2時間より前） */
$cut = time() - 7200;
foreach ($done as $k => $v) { if ($v < $cut) { unset($done[$k]); } }
@file_put_contents($doneFile, json_encode($done), LOCK_EX);

if ($isCli) { echo "ran=" . $ran . "\n"; } else { echo "OK (" . $ran . ")"; }
