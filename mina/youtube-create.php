<?php
# https://www.inhappy.org:9443/mina/youtube-create.php
require_once $_SERVER['DOCUMENT_ROOT'].'/mina/vendor/autoload.php';
include_once("./conf/global.php");

$msg_title = "MINA|create.php";

/****************************************
 * 로그 함수 + 로테이트(1MB)
 ****************************************/
define('MINA_LOG', $WORK_DIR . 'log/log.txt');
define('MINA_LOG_MAX', 1024 * 1024); // 1MB

function mina_log($msg) {
    $ts = date('Y-m-d H:i:s');
    $line = "[$ts] $msg\n";

    $dir = dirname(MINA_LOG);
    if (!is_dir($dir)) @mkdir($dir, 0777, true);

    // 로테이트
    if (file_exists(MINA_LOG) && filesize(MINA_LOG) > MINA_LOG_MAX) {
        $backup = MINA_LOG . '.' . date('Ymd_His');
        @rename(MINA_LOG, $backup);
    }

    @file_put_contents(MINA_LOG, $line, FILE_APPEND);
}

/****************************************
 * 1) 안전 토큰 복원: d:/work/mina/token_restore.py
 *   - 실패해도 기존 token.json 있으면 계속 진행
 ****************************************/
$pythonBin    = 'python'; // 필요시 python 전체 경로로 변경
$restoreScript = $WORK_DIR .'token_restore.py';

$cmd = $pythonBin . ' ' . escapeshellarg($restoreScript) . ' 2>&1';
$restoreOutput = [];
$restoreCode   = 0;
@exec($cmd, $restoreOutput, $restoreCode);

if ($restoreCode === 0) {
    mina_log("$msg_title token_restore.py 실행 완료(OK)");
} else {
    $outStr = trim(implode(' | ', $restoreOutput));
    mina_log("$msg_title token_restore.py 실패(code={$restoreCode}) OUTPUT={$outStr}");
    // 여기서는 중단하지 않고, 아래 token.json 검사에서 최종 판단
}

/****************************************
 * 2) 기본 설정
 ****************************************/
$date = date('Y-m-d');
$wd   = get_yoil($date);

$latencyType = 'low'; // normal, low, ultraLow 중 택1
$title = "▣{$date}({$wd})| 대전유성 행복한교회 | 방송채널[2]";
$startTime = date("c", strtotime("+5 minutes")); // 5분 후 시작

$allowedTypes = array('normal', 'low', 'ultraLow');
if (!in_array($latencyType, $allowedTypes, true)) {
    $msg = "latencyType 값 오류: {$latencyType}";
    mina_log("$msg_title $msg");
    exit("Error: latencyType 값은 'normal', 'low', 'ultraLow' 중 하나여야 합니다.\n");
}

/****************************************
 * 3) OAuth / 토큰 설정
 ****************************************/
$clientSecretFile = $WORK_DIR . 'client_secret.json';
$tokenFile        = $WORK_DIR . 'token.json';

if (!file_exists($clientSecretFile)) {
    $msg = "client_secret.json 없음: {$clientSecretFile}";
    mina_log("$msg_title $msg");
    exit("({$msg_title}) client_secret.json 파일을 찾을 수 없습니다.\n");
}

if (!file_exists($tokenFile)) {
    $msg = "token.json 없음 (복원 실패 또는 미인증)";
    mina_log("$msg_title $msg");
    exit("({$msg_title}) token.json 파일이 없습니다. 먼저 인증을 완료하세요.\n");
}

// token.json 읽기
$accessToken = json_decode(@file_get_contents($tokenFile), true);
if (!is_array($accessToken) || empty($accessToken['access_token'])) {
    $msg = "token.json 형식 오류 또는 access_token 없음";
    mina_log("$msg_title $msg");
    exit("({$msg_title}) token.json 형식이 잘못되었거나 access_token이 없습니다.\n");
}

$client = new Google_Client();
$client->setAuthConfig($clientSecretFile);
$client->addScope('https://www.googleapis.com/auth/youtube.force-ssl');
$client->setAccessType('offline');
$client->setRedirectUri('https://www.inhappy.org:9443/mina/oauth2callback.php');
$client->setAccessToken($accessToken);

// 만료 여부 체크 후 필요 시에만 refresh (이 부분이 '토큰 부여' 한도 사용)
if ($client->isAccessTokenExpired()) {
    $refreshToken = $client->getRefreshToken();
    if ($refreshToken) {
        $newToken = $client->fetchAccessTokenWithRefreshToken($refreshToken);

        if (isset($newToken['error'])) {
            $err = isset($newToken['error_description']) ? $newToken['error_description'] : $newToken['error'];

            // quotaExceeded 계열 감지
            if (stripos($err, 'quota') !== false) {
                $out = "토큰요청 QUOTA 초과로 금일 사용불가";
                mina_log("$msg_title $out");
                exit($out . "\n");
            }

            // 기타 오류는 감추고 로그에만 기록
            mina_log("$msg_title Access Token 갱신 실패(감춤): {$err}");
            exit("({$msg_title}) 오류 발생\n");
        }

        // 기존 토큰과 병합 후 저장 (refresh_token 유지)
        $merged = array_merge($accessToken, $newToken);
        @file_put_contents($tokenFile, json_encode($merged, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

        $client->setAccessToken($merged);
        mina_log("$msg_title Access Token 갱신됨");
    } else {
        $msg = "Refresh Token 없음 (재인증 필요)";
        mina_log("$msg_title $msg");
        exit("({$msg_title}) Refresh Token이 없습니다. 재인증이 필요합니다.\n");
    }
} else {
    mina_log("$msg_title Access Token 유효함");
}

/****************************************
 * 4) YouTube 방송 생성
 ****************************************/
$youtube = new Google_Service_YouTube($client);

try {
    // snippet (제목, 예약시간)
    $snippet = new Google_Service_YouTube_LiveBroadcastSnippet();
    $snippet->setTitle($title);
    $snippet->setScheduledStartTime($startTime);

    // contentDetails
    $contentDetails = new Google_Service_YouTube_LiveBroadcastContentDetails();
    $contentDetails->setLatencyPreference($latencyType);
    $contentDetails->setEnableDvr(false);
    $contentDetails->setEnableClosedCaptions(false);
    $contentDetails->setEnableContentEncryption(false);
    $contentDetails->setStartWithSlate(false);

    // status (공개범위)
    $status = new Google_Service_YouTube_LiveBroadcastStatus();
    $status->setPrivacyStatus('public'); // public, unlisted, private

    // broadcast 객체 구성
    $broadcast = new Google_Service_YouTube_LiveBroadcast();
    $broadcast->setSnippet($snippet);
    $broadcast->setStatus($status);
    $broadcast->setContentDetails($contentDetails);

    // 방송 생성 호출
    $broadcastResponse = $youtube->liveBroadcasts->insert('snippet,status,contentDetails', $broadcast);
    $broadcastId = $broadcastResponse->getId();

    mina_log("$msg_title 방송 생성 성공: {$broadcastId}");
    echo "({$msg_title}) 방송 생성 완료. ID: {$broadcastId}\n";

} catch (Google_Service_Exception $e) {
    $msg = $e->getMessage();

    // quotaExceeded → 화면에는 한 줄, 로그 남김
    if (strpos($msg, 'quotaExceeded') !== false) {
        $out = "토큰요청 QUOTA 초과로 금일 사용불가";
        mina_log("$msg_title $out");
        exit($out . "\n");
    }

    // 기타 오류는 감추고 로그에만 기록
    mina_log("$msg_title API 오류 발생(감춤처리됨)");
    exit("({$msg_title}) 오류 발생\n");

} catch (Exception $e) {
    mina_log("$msg_title 일반 오류 발생(감춤처리됨)");
    exit("({$msg_title}) 오류 발생\n");
}

/****************************************
 * 요일 함수
 ****************************************/
function get_yoil($date){
    $arr = array("일","월","화","수","목","금","토");
    return $arr[date("w", strtotime($date))];
}
?>
