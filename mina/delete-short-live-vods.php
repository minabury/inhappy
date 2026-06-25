<?php
///////////////////////////////////////////////////////
// http://localhost/mina/delete-short-live-vods.php
// live 방송 종료 후 보관된 Live 저장영상 중
// 재생시간이 10분(600초) 이내인 영상 모두 삭제
// + privacyStatus=unlisted 영상도 동일하게 삭제 대상에 포함
// - uploads playlist 기반(언리스트 누락 방지)
// - pageToken=null 전달 금지
// - 날짜 필터는 playlistItems 단계가 아닌 videos.list 이후(snippet.publishedAt)에서 적용
///////////////////////////////////////////////////////

require_once $_SERVER['DOCUMENT_ROOT'].'/mina/vendor/autoload.php';
include_once("./conf/global.php");

/****************************************
 * 로그 파일 + 로테이트(1MB)
 ****************************************/
$LOG_FILE = $WORK_DIR . "log/log.txt";
define('LOG_MAX', 1024 * 1024); // 1MB

function yt_log($msg, $level = 'INFO') {
    global $LOG_FILE;

    $ts   = date('Y-m-d H:i:s');
    $line = "[$ts] [$level] $msg";

    echo htmlspecialchars($line, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . "<br>\n";

    $dir = dirname($LOG_FILE);
    if (!is_dir($dir)) @mkdir($dir, 0777, true);

    if (file_exists($LOG_FILE) && filesize($LOG_FILE) > LOG_MAX) {
        $backup = $LOG_FILE . '.' . date('Ymd_His');
        @rename($LOG_FILE, $backup);
    }

    @file_put_contents($LOG_FILE, $line . "\n", FILE_APPEND);
}

/****************************************
 * quotaExceeded 감지 처리
 ****************************************/
function handle_youtube_exception($e, $prefix = '(delete-short-live-vods.php)') {
    $msg = $e->getMessage();

    if (stripos($msg, 'quotaExceeded') !== false || stripos($msg, 'quota') !== false) {
        yt_log("토큰요청 QUOTA 초과로 금일 사용불가", "FATAL");
    } else {
        yt_log("$prefix YouTube API 오류 발생(감춤처리됨)", "ERROR");
    }
    exit;
}

/****************************************
 * ISO8601 Duration → 초 단위 변환 함수
 ****************************************/
function iso8601ToSeconds($duration) {
    if (!$duration) return 0;
    $pattern = '/^PT(?:(\d+)H)?(?:(\d+)M)?(?:(\d+)S)?$/';
    if (!preg_match($pattern, $duration, $m)) return 0;
    $hours   = isset($m[1]) ? (int)$m[1] : 0;
    $minutes = isset($m[2]) ? (int)$m[2] : 0;
    $seconds = isset($m[3]) ? (int)$m[3] : 0;
    return $hours * 3600 + $minutes * 60 + $seconds;
}

/****************************************
 * 1) token_restore.py 실행 (실패해도 진행)
 ****************************************/
try {
    $pythonExe     = $PYTHON_BIN;
    $restoreScript = $WORK_DIR . 'token_restore.py';
    if (!file_exists($restoreScript)) $restoreScript = __DIR__ . '/token_restore.py';

    if (file_exists($restoreScript)) {
        $cmd = escapeshellcmd($pythonExe) . ' ' . escapeshellarg($restoreScript);
        yt_log("token_restore.py 실행: $cmd", "INFO");

        $out = [];
        $ret = 0;
        @exec($cmd . " 2>&1", $out, $ret);

        if ($ret === 0) yt_log("token_restore.py 완료(OK)", "INFO");
        else yt_log("token_restore.py 실패(ret={$ret}) / " . implode(" | ", $out), "ERROR");
    } else {
        yt_log("token_restore.py 파일 없음: $restoreScript", "ERROR");
    }
} catch (Exception $e) {
    yt_log("token_restore.py 실행 중 예외: " . $e->getMessage(), "ERROR");
}

/****************************************
 * 2) 설정
 ****************************************/
$CLIENT_SECRET_FILE = $WORK_DIR.'client_secret.json';
$TOKEN_FILE         = $WORK_DIR.'token.json';

$MAX_DURATION_SEC = 600;                 // 10분 = 600초
$MAX_DURATION_MIN = (int)($MAX_DURATION_SEC / 60);

// ★ 초기엔 넉넉히(못 찾는 문제 방지). 정상 확인 후 5로 다시 줄여도 됨.
$MAX_DAYS_RANGE  = 10;  // 최근 N일 이내
$MAX_CHECK_COUNT = 30;  // 최대 검사 개수

/****************************************
 * 3) Google Client / 토큰 설정
 ****************************************/
if (!file_exists($CLIENT_SECRET_FILE)) { yt_log("client_secret.json 없음: {$CLIENT_SECRET_FILE}", "FATAL"); exit; }
if (!file_exists($TOKEN_FILE))         { yt_log("token.json 없음 (복원 실패 또는 미인증)", "FATAL"); exit; }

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

// 토큰 만료 시 갱신 + refresh_token 보존
if ($client->isAccessTokenExpired()) {
    $refreshToken = $client->getRefreshToken();
    if (!$refreshToken && isset($tokenData['refresh_token'])) {
        $refreshToken = $tokenData['refresh_token'];
        $client->setRefreshToken($refreshToken);
    }

    if ($refreshToken) {
        try {
            $newToken = $client->fetchAccessTokenWithRefreshToken($refreshToken);

            if (isset($newToken['error'])) {
                $err = isset($newToken['error_description']) ? $newToken['error_description'] : $newToken['error'];

                if (stripos($err, 'quota') !== false) {
                    yt_log("토큰요청 QUOTA 초과로 금일 사용불가", "FATAL");
                    exit;
                }

                yt_log("(delete-short-live-vods.php) AccessToken 갱신 실패(감춤): {$err}", "ERROR");
                exit;
            }

            if (!isset($newToken['refresh_token']) && isset($tokenData['refresh_token'])) {
                $newToken['refresh_token'] = $tokenData['refresh_token'];
            }

            $merged = array_merge($tokenData, $newToken);
            @file_put_contents($TOKEN_FILE, json_encode($merged, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            $client->setAccessToken($merged);
            yt_log("AccessToken 갱신됨", "INFO");
        } catch (Google_Service_Exception $e) {
            handle_youtube_exception($e);
        } catch (Exception $e) {
            yt_log("AccessToken 갱신 실패(감춤): " . $e->getMessage(), "ERROR");
            exit;
        }
    } else {
        yt_log("AccessToken 만료 + refresh_token 없음. 토큰 재인증 필요", "FATAL");
        exit;
    }
} else {
    yt_log("AccessToken 유효함", "INFO");
}

$youtube = new Google_Service_YouTube($client);

/****************************************
 * 4) 업로드 플레이리스트 ID 조회
 ****************************************/
try {
    $channelsResponse = $youtube->channels->listChannels('contentDetails', ['mine' => true]);
} catch (Google_Service_Exception $e) {
    handle_youtube_exception($e);
} catch (Exception $e) {
    yt_log("채널 조회 실패(감춤): " . $e->getMessage(), "ERROR");
    exit;
}

$channels = $channelsResponse->getItems();
if (!$channels || !count($channels)) {
    yt_log("내 채널 정보를 찾을 수 없습니다.", "FATAL");
    exit;
}

$contentDetails    = $channels[0]->getContentDetails();
$relatedPlaylists  = $contentDetails ? $contentDetails->getRelatedPlaylists() : null;
$uploadsPlaylistId = $relatedPlaylists ? $relatedPlaylists->getUploads() : null;

if (!$uploadsPlaylistId) {
    yt_log("업로드 플레이리스트 ID를 찾을 수 없습니다.", "FATAL");
    exit;
}

yt_log("Uploads Playlist ID: {$uploadsPlaylistId}", "INFO");

/****************************************
 * 5) uploads playlist 기반 라이브 VOD 검색
 ****************************************/
$totalChecked  = 0;
$totalDeleted  = 0;
$totalSkipped  = 0;
$totalFailed   = 0;
$nextPageToken = null;

// 날짜 필터 기준(이제 videos.list snippet.publishedAt 기준으로 적용)
$publishedAfterTs = strtotime('-' . $MAX_DAYS_RANGE . ' days');
yt_log("검색 범위: 최근 {$MAX_DAYS_RANGE}일 이내, 최대 {$MAX_CHECK_COUNT}개까지 검사 (uploads playlist 기반)", "INFO");

do {
    try {
        // ★ pageToken=null 전달 금지
        $params = [
            'playlistId' => $uploadsPlaylistId,
            'maxResults' => 50, // playlistItems는 넉넉히 받아서 videos.list에서 걸러야 안전
        ];
        if ($nextPageToken) $params['pageToken'] = $nextPageToken;

        $plResponse = $youtube->playlistItems->listPlaylistItems('contentDetails', $params);
    } catch (Google_Service_Exception $e) {
        handle_youtube_exception($e);
    } catch (Exception $e) {
        yt_log("playlistItems.list 실패(감춤): " . $e->getMessage(), "ERROR");
        break;
    }

    $plItems = $plResponse->getItems();
    if (!$plItems || !count($plItems)) {
        yt_log("더 이상 업로드 플레이리스트 결과 없음.", "INFO");
        break;
    }

    // ★ playlistItems 단계에서는 날짜로 거르지 말고 videoId만 모음(누락 방지)
    $videoIds = [];
    foreach ($plItems as $plItem) {
        $cd = $plItem->getContentDetails(); // videoId 포함
        if (!$cd) continue;
        $vid = $cd->getVideoId();
        if ($vid) $videoIds[] = $vid;
    }

    if (!$videoIds) {
        $nextPageToken = $plResponse->getNextPageToken();
        continue;
    }

    /****************************************
     * 5-1) videos.list 로 상세 정보 조회
     ****************************************/
    try {
        $videosResponse = $youtube->videos->listVideos(
            'contentDetails,liveStreamingDetails,snippet,status',
            ['id' => implode(',', $videoIds)]
        );
    } catch (Google_Service_Exception $e) {
        handle_youtube_exception($e);
    } catch (Exception $e) {
        yt_log("videos.list 실패(감춤): " . $e->getMessage(), "ERROR");
        break;
    }

    $videos = $videosResponse->getItems();
    if (!$videos) {
        $nextPageToken = $plResponse->getNextPageToken();
        continue;
    }

    foreach ($videos as $video) {
        $vid     = $video->getId();

        $snippet = $video->getSnippet();
        $title   = $snippet ? $snippet->getTitle() : '(제목 없음)';
        $pubStr  = $snippet ? $snippet->getPublishedAt() : null;
        $pubTs   = $pubStr ? strtotime($pubStr) : 0;

        // ★ 날짜 필터는 여기서 적용(snippet.publishedAt 기준)
        //    pubTs가 0이면(파싱 실패) 안전을 위해 통과시켜 검사 진행
        if ($pubTs && $pubTs < $publishedAfterTs) {
            continue;
        }

        $details  = $video->getContentDetails();
        $duration = $details ? $details->getDuration() : null;
        $seconds  = iso8601ToSeconds($duration);

        $status  = $video->getStatus();
        $privacy = $status ? $status->getPrivacyStatus() : '(unknown)';

        $liveDetail = $video->getLiveStreamingDetails();
        $hasEndTime = ($liveDetail && $liveDetail->getActualEndTime()); // 라이브 종료 확인

        $totalChecked++;

        if (!$liveDetail || !$hasEndTime) {
            $totalSkipped++;
//            yt_log("[SKIP] {$vid} | {$title} | pub={$pubStr} | privacy={$privacy} | duration={$duration} ({$seconds}s) - 라이브 종료 저장영상 아님", "INFO");
        } else {
            if ($seconds <= $MAX_DURATION_SEC) {
                yt_log("[DELETE-TRY] {$vid} | {$title} | pub={$pubStr} | privacy={$privacy} | duration={$duration} ({$seconds}s)", "INFO");
                try {
                    $youtube->videos->delete($vid);
                    $totalDeleted++;
                    yt_log("[DELETE-OK ] {$vid} | {$title}", "INFO");
                } catch (Google_Service_Exception $e) {
                    handle_youtube_exception($e);
                } catch (Exception $e) {
                    $totalFailed++;
                    yt_log("[DELETE-FAIL] {$vid} | {$title} (감춤): " . $e->getMessage(), "ERROR");
                }
            } else {
                $totalSkipped++;
             //   yt_log("[KEEP] {$vid} | {$title} | pub={$pubStr} | privacy={$privacy} | duration={$duration} ({$seconds}s) -  {$MAX_DURATION_MIN}분 이상", "INFO");
            }
        }

        if ($totalChecked >= $MAX_CHECK_COUNT) {
            yt_log("최대 검사 개수 {$MAX_CHECK_COUNT}개에 도달하여 검색 중단.", "INFO");
            break 2;
        }
    }

    $nextPageToken = $plResponse->getNextPageToken();

} while ($nextPageToken);

/****************************************
 * 6) 요약 출력
 ****************************************/
yt_log("전체 검사 개수 : {$totalChecked}", "INFO");
yt_log("삭제한 영상 : {$totalDeleted}", "INFO");
yt_log("유지/스킵 : {$totalSkipped}", "INFO"); 
if($totalFailed > 0 ){  yt_log("삭제 실패 : {$totalFailed}", "INFO"); }
?>
