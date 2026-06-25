<?php
include_once("./conf/global.php");

/////////////////////////////////////////////
// 실시간 스트리밍 제목 변경 처리
// https://www.inhappy.org:8443/mina/youtube-title.php
/////////////////////////////////////////////

require_once __DIR__ . '/vendor/autoload.php';

/****************************************
 * 로그 파일 + 로테이트(1MB)
 ****************************************/
$LOG_FILE = $WORK_DIR . "log/log.txt";
define('MINA_LOG_MAX', 1024 * 1024); // 1MB

/* --------------------------------------------
   화면 + 로그 기록 공통 로그 함수 (로테이트 포함)
-------------------------------------------- */
function yt_log($msg, $level = 'INFO') {
    global $LOG_FILE;

    $ts   = date('Y-m-d H:i:s');
    $line = "[$ts] [$level] $msg";

    // 화면 출력 (HTML)
    echo htmlspecialchars($line, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . "<br>\n";

    // 디렉토리 생성
    $dir = dirname($LOG_FILE);
    if (!is_dir($dir)) @mkdir($dir, 0777, true);

    // 로테이트
    if (file_exists($LOG_FILE) && filesize($LOG_FILE) > MINA_LOG_MAX) {
        $backup = $LOG_FILE . '.' . date('Ymd_His');
        @rename($LOG_FILE, $backup);
    }

    // 파일 기록
    @file_put_contents($LOG_FILE, $line . "\n", FILE_APPEND);
}

/* --------------------------------------------
   quotaExceeded 감지 처리
-------------------------------------------- */
function handle_youtube_exception($e, $prefix = '(title.php)') {
    $msg = $e->getMessage();

    // 쿼터 초과 → 상세 오류 감추고 한 줄만
    if (stripos($msg, 'quotaExceeded') !== false || stripos($msg, 'quota') !== false) {
        $out = "토큰요청 QUOTA 초과로 금일 사용불가";
        yt_log($out, "FATAL");
    } else {
        // 기타 오류는 내용은 남기되, 필요시 여기서도 축약 가능
        yt_log("$prefix YouTube API 오류 발생(감춤처리됨)", "ERROR");
    }
    exit;
}

/* =========================================================
   1) 가장 먼저 실행: token_restore.py
   - token.json / token.pickle 무결성 복원
   - 실패해도 중단하지 않고, 로그만 남김
========================================================= */
try {
    $pythonExe = $PYTHON_BIN;               // global.php 에서 세팅된 파이썬 경로 사용
    $restoreScript = $WORK_DIR . 'token_restore.py';
    if (!file_exists($restoreScript)) {
        $restoreScript = __DIR__ . '/token_restore.py';
    }

    if (file_exists($restoreScript)) {
        $cmd = escapeshellcmd($pythonExe) . ' ' . escapeshellarg($restoreScript);
        yt_log("token_restore.py 실행: $cmd", "INFO");

        $out = [];
        $ret = 0;
        @exec($cmd . " 2>&1", $out, $ret);

        if ($ret === 0) {
            yt_log("token_restore.py 완료(OK)", "INFO");
        } else {
            yt_log("token_restore.py 실패(ret={$ret}) / " . implode(" | ", $out), "ERROR");
            // 여기서는 중단하지 않고 계속 진행
        }
    } else {
        yt_log("token_restore.py 파일 없음: $restoreScript", "ERROR");
    }
} catch (Exception $e) {
    yt_log("token_restore.py 실행 중 예외: " . $e->getMessage(), "ERROR");
}

/* =========================================================
   2) YouTube Client / 토큰 설정
========================================================= */
$clientSecretFile = $WORK_DIR . 'client_secret.json';
$tokenFile        = $WORK_DIR . 'token.json';

if (!file_exists($clientSecretFile)) {
    yt_log("client_secret.json 없음: {$clientSecretFile}", "FATAL");
    exit;
}
if (!file_exists($tokenFile)) {
    yt_log("token.json 없음 (복원 실패 또는 미인증)", "FATAL");
    exit;
}

// 기존 토큰 로드
$accessToken = json_decode(@file_get_contents($tokenFile), true);
if (!is_array($accessToken) || empty($accessToken['access_token'])) {
    yt_log("token.json 형식 오류 또는 access_token 없음", "FATAL");
    exit;
}

$client = new Google_Client();
$client->setAuthConfig($clientSecretFile);
$client->addScope('https://www.googleapis.com/auth/youtube.force-ssl');
$client->setAccessType('offline');
$client->setRedirectUri('https://www.inhappy.org:8443/mina/youtube-title.php');
$client->setAccessToken($accessToken);

// 만료 시 refresh (이 부분이 토큰 Grant 소모 지점)
if ($client->isAccessTokenExpired()) {
    $refreshToken = $client->getRefreshToken();

    if ($refreshToken) {
        try {
            $newToken = $client->fetchAccessTokenWithRefreshToken($refreshToken);

            // refresh 과정에서 쿼터 초과/오류
            if (isset($newToken['error'])) {
                $err = isset($newToken['error_description']) ? $newToken['error_description'] : $newToken['error'];

                if (stripos($err, 'quota') !== false) {
                    $out = "토큰요청 QUOTA 초과로 금일 사용불가";
                    yt_log($out, "FATAL");
                    exit;
                }

                yt_log("(title.php) Access Token 갱신 실패(감춤): {$err}", "ERROR");
                exit;
            }

            // 기존 토큰과 병합 후 저장 (refresh_token 유지)
            $merged = array_merge($accessToken, $newToken);
            @file_put_contents($tokenFile, json_encode($merged, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

            $client->setAccessToken($merged);
            yt_log("Access Token 갱신 성공", "INFO");

        } catch (Google_Service_Exception $e) {
            handle_youtube_exception($e);
        } catch (Exception $e) {
            yt_log("Access Token 갱신 중 예외: " . $e->getMessage(), "ERROR");
            exit;
        }
    } else {
        yt_log("Refresh Token이 없습니다. 다시 인증하세요.", "FATAL");
        exit;
    }
} else {
    yt_log("Access Token 유효함", "INFO");
}

/* =========================================================
   3) 라이브 방송 조회
========================================================= */
$youtube = new Google_Service_YouTube($client);

try {
    $liveBroadcastsResponse = $youtube->liveBroadcasts->listLiveBroadcasts(
        'id,snippet,status',
        ['mine' => true]
    );
} catch (Google_Service_Exception $e) {
    handle_youtube_exception($e);
} catch (Exception $e) {
    yt_log("라이브 방송 조회 실패: " . $e->getMessage(), "ERROR");
    exit;
}

$liveBroadcast = null;
foreach ($liveBroadcastsResponse->getItems() as $item) {
    if ($item->getStatus()->getLifeCycleStatus() === 'live') {
        $liveBroadcast = $item;
        break;
    }
}

if (!$liveBroadcast) {
    yt_log("현재 진행 중인 라이브 방송이 없습니다.", "INFO");
    exit;
}

/* =========================================================
   4) 제목 생성 로직
========================================================= */
$snippet = $liveBroadcast->getSnippet();

$hh   = date('H');
$mm   = date('i');
$date = date('Y-m-d');
$wd   = get_yoil($date);

// 기본
$newTitle = "▣{$date}({$wd})| 대전유성 행복한교회";

if ($hh == "05" || $hh == "06") {
    $newTitle = "▣{$date}({$wd}) | 새벽기도회 | 대전유성 행복한교회";
} elseif ($hh == "09" || ($hh == "10" && $mm <= "30")) {
    $newTitle = "▣{$date}({$wd}) | 주일1부예배 | 대전유성 행복한교회";
} elseif (($hh == "10" && $mm > "30") || $hh == "11" || $hh == "12") {
    $newTitle = "▣{$date}({$wd}) | 주일2부예배 | 대전유성 행복한교회";
} elseif ($hh == "19" || $hh == "20") {
    $newTitle = "▣{$date}({$wd}) | 수요기도회 | 대전유성 행복한교회";
}

$snippet->setTitle($newTitle);

/* =========================================================
   5) 제목 업데이트
========================================================= */
$broadcastUpdate = new Google_Service_YouTube_LiveBroadcast();
$broadcastUpdate->setId($liveBroadcast->getId());
$broadcastUpdate->setSnippet($snippet);

try {
    $youtube->liveBroadcasts->update('snippet', $broadcastUpdate);
} catch (Google_Service_Exception $e) {
    handle_youtube_exception($e);
} catch (Exception $e) {
    yt_log("제목 업데이트 중 예외: " . $e->getMessage(), "ERROR");
    exit;
}

yt_log("제목 변경 성공 → $newTitle", "INFO");


/* =========================================================
   6) 요일 함수
========================================================= */
function get_yoil($date){
    $arr = array("일", "월", "화", "수", "목", "금", "토");
    return $arr[date("w", strtotime($date))];
}
?>
