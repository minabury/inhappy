<?php
include_once("./conf/global.php");
require_once __DIR__ . '/vendor/autoload.php';

////////////////////////////////////////////////////////////////////////////////////////
// 실시간 스트리밍 예정 VOD 삭제
// https://www.inhappy.org:9443/mina/delete-upcoming.php
////////////////////////////////////////////////////////////////////////////////////////

/****************************************
 * 로그 파일 + 로테이트(1MB)
 ****************************************/
$LOG_FILE = $WORK_DIR . "log/log.txt";
define('MINA_LOG_MAX', 1024 * 1024); // 1MB

function yt_log($msg, $level = 'INFO') {
    global $LOG_FILE;

    $ts   = date('Y-m-d H:i:s');
    $line = "[$ts] [$level] $msg";

    echo htmlspecialchars($line, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . "<br>\n";

    $dir = dirname($LOG_FILE);
    if (!is_dir($dir)) @mkdir($dir, 0777, true);

    if (file_exists($LOG_FILE) && filesize($LOG_FILE) > MINA_LOG_MAX) {
        $backup = $LOG_FILE . '.' . date('Ymd_His');
        @rename($LOG_FILE, $backup);
    }

    @file_put_contents($LOG_FILE, $line . "\n", FILE_APPEND);
}

/****************************************
 * quotaExceeded 감지 처리
 ****************************************/
function handle_youtube_exception($e, $prefix = '(delete-upcoming.php)') {
    $msg = $e->getMessage();

    if (stripos($msg, 'quotaExceeded') !== false || stripos($msg, 'quota') !== false) {
        $out = "토큰요청 QUOTA 초과로 금일 사용불가";
        yt_log($out, "FATAL");
    } else {
        yt_log("$prefix YouTube API 오류 발생(감춤처리됨)", "ERROR");
    }
    exit;
}

/****************************************
 * 1) token_restore.py 실행 (실패해도 진행)
 ****************************************/
try {
    $pythonExe     = $PYTHON_BIN;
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
        }
    } else {
        yt_log("token_restore.py 파일 없음: $restoreScript", "ERROR");
    }
} catch (Exception $e) {
    yt_log("token_restore.py 실행 중 예외: " . $e->getMessage(), "ERROR");
}

/****************************************
 * 2) Google Client / 토큰 설정
 ****************************************/
$CLIENT_SECRET_FILE = $WORK_DIR . 'client_secret.json';
$TOKEN_FILE         = $WORK_DIR . 'token.json';

if (!file_exists($CLIENT_SECRET_FILE)) {
    yt_log("client_secret.json 없음: {$CLIENT_SECRET_FILE}", "FATAL");
    exit;
}
if (!file_exists($TOKEN_FILE)) {
    yt_log("token.json 없음 (복원 실패 또는 미인증)", "FATAL");
    exit;
}

$tokenData = @json_decode(@file_get_contents($TOKEN_FILE), true);
if (!is_array($tokenData) || empty($tokenData['access_token'])) {
    yt_log("token.json 을 읽을 수 없거나 형식이 잘못되었습니다.", "FATAL");
    exit;
}

$client = new Google_Client();
$client->setAuthConfig($CLIENT_SECRET_FILE);
$client->addScope('https://www.googleapis.com/auth/youtube.force-ssl');
$client->setAccessType('offline');
$client->setAccessToken($tokenData);

// 토큰 만료 시 갱신 (여기가 토큰 Grant 소모 지점)
if ($client->isAccessTokenExpired()) {
    $refreshToken = $client->getRefreshToken();
    if (!empty($refreshToken)) {
        try {
            $newToken = $client->fetchAccessTokenWithRefreshToken($refreshToken);

            if (isset($newToken['error'])) {
                $err = isset($newToken['error_description']) ? $newToken['error_description'] : $newToken['error'];

                if (stripos($err, 'quota') !== false) {
                    $out = "토큰요청 QUOTA 초과로 금일 사용불가";
                    yt_log($out, "FATAL");
                    exit;
                }

                yt_log("(delete-upcoming.php) AccessToken 갱신 실패(감춤): {$err}", "ERROR");
                exit;
            }

            if (!isset($newToken['refresh_token']) && isset($tokenData['refresh_token'])) {
                $newToken['refresh_token'] = $tokenData['refresh_token'];
            }

            $merged = array_merge($tokenData, $newToken);
            @file_put_contents(
                $TOKEN_FILE,
                json_encode($merged, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
            );
            $client->setAccessToken($merged);
            yt_log("AccessToken 갱신 완료", "INFO");

        } catch (Google_Service_Exception $e) {
            handle_youtube_exception($e);
        } catch (Exception $e) {
            yt_log("토큰 갱신 중 예외 발생(감춤): " . $e->getMessage(), "ERROR");
            exit;
        }
    } else {
        yt_log("AccessToken 만료 + refresh_token 없음. 토큰 재인증 필요", "FATAL");
        exit;
    }
} else {
    yt_log("Access Token 유효함", "INFO");
}

/****************************************
 * 3) YouTube 서비스 객체
 ****************************************/
$yt = new Google_Service_YouTube($client);

/****************************************
 * 4) 예정 방송 조회
 ****************************************/
try {
    $list = $yt->liveBroadcasts->listLiveBroadcasts(
        'id,snippet,status',
        [
            'broadcastStatus' => 'upcoming',
            'maxResults'      => 50,
        ]
    );
} catch (Google_Service_Exception $e) {
    handle_youtube_exception($e);
} catch (Exception $e) {
    yt_log("예정 방송 목록 조회 실패: " . $e->getMessage(), "ERROR");
    exit;
}

$items = $list->getItems();
if (!$items || !count($items)) {
    yt_log("삭제할 예정 방송 없음", "INFO");
    exit;
}

/****************************************
 * 5) 삭제 처리
 ****************************************/
foreach ($items as $item) {
    $id      = $item->getId();
    $snippet = $item->getSnippet();
    $title   = $snippet ? $snippet->getTitle() : '(제목 없음)';

    yt_log("삭제 중 : {$title} ({$id})", "INFO");

    try {
        $yt->liveBroadcasts->delete($id);
        yt_log(" → 삭제 완료: {$id}", "INFO");
    } catch (Google_Service_Exception $e) {
        handle_youtube_exception($e);
    } catch (Exception $e) {
        yt_log(" → 삭제 실패(감춤): " . $e->getMessage(), "ERROR");
    }
}
?>

::contentReference[oaicite:0]{index=0}
