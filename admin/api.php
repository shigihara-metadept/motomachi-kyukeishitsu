<?php
/* ============================================================
   元町休憩室 管理サイト — サーバー側の中継プログラム
   画面(JS)からの指示を受けて SwitchBot のAPIを呼ぶ。
   トークンはこのサーバーの中だけに置き、画面側には出さない。
   ============================================================ */

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

$cfg = dirname(__FILE__) . '/config.php';
if (!file_exists($cfg)) {
    echo json_encode(array('ok' => false, 'error' => 'config.php がありません。config.sample.php をコピーして作ってください。'));
    exit;
}
require_once $cfg;

define('SB_BASE', 'https://api.switch-bot.com/v1.1');
define('DATA_DIR', dirname(__FILE__) . '/data');

session_name('mk_admin');
session_set_cookie_params(0, '/', '', !empty($_SERVER['HTTPS']), true);
session_start();

/* ---------- 入力の読み取り ---------- */
$raw = file_get_contents('php://input');
$in  = json_decode($raw, true);
if (!is_array($in)) { $in = array(); }
$action = isset($in['action']) ? (string)$in['action'] : '';

/* ---------- 返す ---------- */
function out($arr) {
    echo json_encode($arr, JSON_UNESCAPED_UNICODE);
    exit;
}
function fail($msg, $code = 400) {
    http_response_code($code);
    out(array('ok' => false, 'error' => $msg));
}

/* ---------- 操作ログ ---------- */
function write_log($who, $text, $result) {
    $file = DATA_DIR . '/log.json';
    $list = array();
    if (file_exists($file)) {
        $j = json_decode(file_get_contents($file), true);
        if (is_array($j)) { $list = $j; }
    }
    array_unshift($list, array(
        'at'     => date('Y-m-d H:i:s'),
        'who'    => $who,
        'text'   => $text,
        'result' => $result,
    ));
    if (count($list) > 300) { $list = array_slice($list, 0, 300); }
    @file_put_contents($file, json_encode($list, JSON_UNESCAPED_UNICODE), LOCK_EX);
}

/* ---------- SwitchBot 呼び出し ---------- */
function sb_headers() {
    $token  = SWITCHBOT_TOKEN;
    $secret = SWITCHBOT_SECRET;
    $t      = (string)round(microtime(true) * 1000);
    $nonce  = sprintf(
        '%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
        mt_rand(0, 0xffff), mt_rand(0, 0xffff), mt_rand(0, 0xffff),
        mt_rand(0, 0x0fff) | 0x4000, mt_rand(0, 0x3fff) | 0x8000,
        mt_rand(0, 0xffff), mt_rand(0, 0xffff), mt_rand(0, 0xffff)
    );
    $sign = strtoupper(base64_encode(hash_hmac('sha256', $token . $t . $nonce, $secret, true)));
    return array(
        'Authorization: ' . $token,
        'sign: ' . $sign,
        't: ' . $t,
        'nonce: ' . $nonce,
        'Content-Type: application/json; charset=utf8',
    );
}

function sb_call($method, $path, $body = null) {
    $ch = curl_init(SB_BASE . $path);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, sb_headers());
    curl_setopt($ch, CURLOPT_TIMEOUT, 15);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 8);
    if ($method === 'POST') {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
    }
    $res  = curl_exec($ch);
    $err  = curl_error($ch);
    $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($res === false) {
        return array('ok' => false, 'error' => '通信できませんでした（' . $err . '）');
    }
    $j = json_decode($res, true);
    if (!is_array($j)) {
        return array('ok' => false, 'error' => 'SwitchBotの応答を読めませんでした（HTTP ' . $http . '）');
    }
    $sc = isset($j['statusCode']) ? (int)$j['statusCode'] : 0;
    if ($sc !== 100) {
        $map = array(
            401 => 'トークンが正しくありません',
            151 => '機器の種類が違います',
            152 => '機器が見つかりません',
            160 => 'その操作には対応していません',
            161 => '機器がオフラインです',
            171 => 'ハブがオフラインです',
            190 => '機器側のエラー、または指定の形式が違います',
        );
        $m = isset($map[$sc]) ? $map[$sc] : (isset($j['message']) ? $j['message'] : '不明なエラー');
        return array('ok' => false, 'error' => $m . '（コード ' . $sc . '）');
    }
    return array('ok' => true, 'body' => isset($j['body']) ? $j['body'] : array());
}

/* ---------- 機器の取り出し ---------- */
function device_by_key($key) {
    global $DEVICES;
    foreach ($DEVICES as $d) {
        if ($d['key'] === $key && $d['deviceId'] !== '') { return $d; }
    }
    return null;
}

/* ---------- 操作の組み立て（画面からは key と op だけ受け取る） ---------- */
function build_command($dev, $op, $opt) {
    $type = $dev['type'];

    if ($type === 'lock') {
        if ($op === 'lock')   { return array('command' => 'lock',   'parameter' => 'default', 'commandType' => 'command'); }
        if ($op === 'unlock') {
            if (!ALLOW_REMOTE_UNLOCK) { return array('__error' => '遠隔での解錠は設定で止めています'); }
            return array('command' => 'unlock', 'parameter' => 'default', 'commandType' => 'command');
        }
        return array('__error' => '鍵に対する操作ではありません');
    }

    if ($type === 'plug' || $type === 'light') {
        if ($op === 'on')  { return array('command' => 'turnOn',  'parameter' => 'default', 'commandType' => 'command'); }
        if ($op === 'off') { return array('command' => 'turnOff', 'parameter' => 'default', 'commandType' => 'command'); }
        return array('__error' => 'この機器にはない操作です');
    }

    if ($type === 'ac') {
        $temp = isset($opt['temp']) ? (int)$opt['temp'] : AC_DEFAULT_TEMP;
        $mode = isset($opt['mode']) ? (int)$opt['mode'] : AC_DEFAULT_MODE;
        $fan  = isset($opt['fan'])  ? (int)$opt['fan']  : AC_DEFAULT_FAN;
        if ($temp < 16) { $temp = 16; }
        if ($temp > 30) { $temp = 30; }
        if ($mode < 1 || $mode > 5) { $mode = AC_DEFAULT_MODE; }
        if ($fan  < 1 || $fan  > 4) { $fan  = AC_DEFAULT_FAN; }
        if ($op === 'on') {
            return array('command' => 'setAll', 'parameter' => $temp . ',' . $mode . ',' . $fan . ',on', 'commandType' => 'command');
        }
        if ($op === 'off') {
            return array('command' => 'turnOff', 'parameter' => 'default', 'commandType' => 'command');
        }
        return array('__error' => 'この機器にはない操作です');
    }

    return array('__error' => '機器の種類の設定が違います');
}

function op_label($dev, $op, $opt) {
    $n = $dev['name'];
    if ($dev['type'] === 'lock') { return $n . 'を' . ($op === 'lock' ? '施錠' : '解錠'); }
    if ($dev['type'] === 'ac' && $op === 'on') {
        $modes = array(1 => '自動', 2 => '冷房', 3 => '除湿', 4 => '送風', 5 => '暖房');
        $t = isset($opt['temp']) ? (int)$opt['temp'] : AC_DEFAULT_TEMP;
        $m = isset($opt['mode']) ? (int)$opt['mode'] : AC_DEFAULT_MODE;
        return $n . 'をオン（' . (isset($modes[$m]) ? $modes[$m] : '') . ' ' . $t . '℃）';
    }
    return $n . 'を' . ($op === 'on' ? 'オン' : 'オフ');
}

/* ============================================================
   ここから動作の振り分け
   ============================================================ */

/* ---- ログイン状態の確認 ---- */
if ($action === 'session') {
    out(array('ok' => true, 'loggedIn' => !empty($_SESSION['mk_ok'])));
}

/* ---- ログイン ---- */
if ($action === 'login') {
    $uid = isset($in['uid'])      ? (string)$in['uid']      : '';
    $pw  = isset($in['password']) ? (string)$in['password'] : '';
    usleep(400000); /* 総当たり対策に少し待つ */
    $idOk = defined('ADMIN_ID') ? hash_equals(ADMIN_ID, $uid) : true;
    if ($idOk && $pw !== '' && password_verify($pw, ADMIN_PASSWORD_HASH)) {
        session_regenerate_id(true);
        $_SESSION['mk_ok'] = true;
        write_log('管理者', 'ログイン', '成功');
        out(array('ok' => true));
    }
    write_log('不明', 'ログイン', '失敗');
    fail('管理者IDまたはパスワードが違います', 401);
}

/* ---- ログアウト ---- */
if ($action === 'logout') {
    $_SESSION = array();
    session_destroy();
    out(array('ok' => true));
}

/* ---- ここから先はログイン必須 ---- */
if (empty($_SESSION['mk_ok'])) {
    fail('ログインしてください', 401);
}

/* ---- 画面に渡す機器一覧（deviceIdは渡さない） ---- */
if ($action === 'config') {
    $list = array();
    foreach ($DEVICES as $d) {
        if ($d['deviceId'] === '') { continue; }
        $list[] = array(
            'key'  => $d['key'],
            'name' => $d['name'],
            'type' => $d['type'],
            'note' => isset($d['note']) ? $d['note'] : '',
        );
    }
    out(array(
        'ok'      => true,
        'devices' => $list,
        'ac'      => array('temp' => AC_DEFAULT_TEMP, 'mode' => AC_DEFAULT_MODE, 'fan' => AC_DEFAULT_FAN),
        'allowUnlock' => ALLOW_REMOTE_UNLOCK ? true : false,
        'now'     => date('Y-m-d H:i'),
    ));
}

/* ---- 機器の現在の状態 ---- */
if ($action === 'status') {
    $res = array();
    foreach ($DEVICES as $d) {
        if ($d['deviceId'] === '') { continue; }
        if ($d['type'] === 'ac' || $d['type'] === 'light') {
            /* 赤外線リモコンは状態を取得できない */
            $res[$d['key']] = array('known' => false);
            continue;
        }
        $r = sb_call('GET', '/devices/' . rawurlencode($d['deviceId']) . '/status');
        if (!$r['ok']) {
            $res[$d['key']] = array('known' => false, 'error' => $r['error']);
            continue;
        }
        $b = $r['body'];
        $item = array('known' => true);
        if (isset($b['power']))     { $item['power']   = $b['power']; }
        if (isset($b['lockState'])) { $item['lock']    = $b['lockState']; }
        if (isset($b['doorState'])) { $item['door']    = $b['doorState']; }
        if (isset($b['battery']))   { $item['battery'] = $b['battery']; }
        $res[$d['key']] = $item;
    }
    out(array('ok' => true, 'status' => $res, 'at' => date('H:i:s')));
}

/* ---- 手動操作 ---- */
if ($action === 'command') {
    $key = isset($in['key']) ? (string)$in['key'] : '';
    $op  = isset($in['op'])  ? (string)$in['op']  : '';
    $opt = isset($in['opt']) && is_array($in['opt']) ? $in['opt'] : array();

    $dev = device_by_key($key);
    if ($dev === null) { fail('その機器は登録されていません'); }

    $cmd = build_command($dev, $op, $opt);
    if (isset($cmd['__error'])) { fail($cmd['__error']); }

    $label = op_label($dev, $op, $opt);
    $r = sb_call('POST', '/devices/' . rawurlencode($dev['deviceId']) . '/commands', $cmd);
    write_log('管理者（手動）', $label, $r['ok'] ? '成功' : ('失敗：' . $r['error']));
    if (!$r['ok']) { fail($r['error'], 502); }
    out(array('ok' => true, 'message' => $label . 'しました'));
}

/* ---- 機器を調べる（deviceIdの確認用） ---- */
if ($action === 'discover') {
    $r = sb_call('GET', '/devices');
    if (!$r['ok']) { fail($r['error'], 502); }
    out(array('ok' => true, 'body' => $r['body']));
}

/* ---- スケジュールの読み書き ---- */
if ($action === 'schedule.get') {
    $file = DATA_DIR . '/schedule.json';
    $list = array();
    if (file_exists($file)) {
        $j = json_decode(file_get_contents($file), true);
        if (is_array($j)) { $list = $j; }
    }
    out(array('ok' => true, 'items' => $list));
}

if ($action === 'schedule.save') {
    $items = isset($in['items']) && is_array($in['items']) ? $in['items'] : array();
    $clean = array();
    foreach ($items as $it) {
        $key = isset($it['key']) ? (string)$it['key'] : '';
        $op  = isset($it['op'])  ? (string)$it['op']  : '';
        $tm  = isset($it['time']) ? (string)$it['time'] : '';
        if (device_by_key($key) === null) { continue; }
        if (!preg_match('/^([01][0-9]|2[0-3]):[0-5][0-9]$/', $tm)) { continue; }
        if (!in_array($op, array('on', 'off', 'lock', 'unlock'), true)) { continue; }
        if ($op === 'unlock' && !ALLOW_REMOTE_UNLOCK) { continue; }
        $days = array();
        if (isset($it['days']) && is_array($it['days'])) {
            foreach ($it['days'] as $d) {
                $d = (int)$d;
                if ($d >= 0 && $d <= 6 && !in_array($d, $days, true)) { $days[] = $d; }
            }
        }
        sort($days);
        if (count($days) === 0) { continue; }
        $e = array(
            'id'      => isset($it['id']) ? preg_replace('/[^a-zA-Z0-9_-]/', '', (string)$it['id']) : uniqid('s'),
            'key'     => $key,
            'op'      => $op,
            'time'    => $tm,
            'days'    => $days,
            'enabled' => !empty($it['enabled']),
        );
        if (isset($it['opt']) && is_array($it['opt'])) {
            $e['opt'] = array(
                'temp' => isset($it['opt']['temp']) ? (int)$it['opt']['temp'] : AC_DEFAULT_TEMP,
                'mode' => isset($it['opt']['mode']) ? (int)$it['opt']['mode'] : AC_DEFAULT_MODE,
                'fan'  => isset($it['opt']['fan'])  ? (int)$it['opt']['fan']  : AC_DEFAULT_FAN,
            );
        }
        $clean[] = $e;
    }
    if (!is_dir(DATA_DIR)) { @mkdir(DATA_DIR, 0700, true); }
    @file_put_contents(DATA_DIR . '/schedule.json', json_encode($clean, JSON_UNESCAPED_UNICODE), LOCK_EX);
    write_log('管理者', 'タイマー設定を保存（' . count($clean) . '件）', '成功');
    out(array('ok' => true, 'items' => $clean));
}

/* ---- 操作ログ ---- */
if ($action === 'log.get') {
    $file = DATA_DIR . '/log.json';
    $list = array();
    if (file_exists($file)) {
        $j = json_decode(file_get_contents($file), true);
        if (is_array($j)) { $list = array_slice($j, 0, 60); }
    }
    out(array('ok' => true, 'items' => $list));
}

fail('不明な操作です');
