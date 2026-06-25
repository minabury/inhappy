<?php
// /mina/youtube-live-embed.php
include_once(__DIR__ . "/conf/global_nochek.php");

define('MINA_LOG_FILE', $WORK_DIR . '/log/log.txt');

function mina_log($msg, $level = 'INFO') {
    $ts = date('Y.m.d H:i:s');
    $line = "[$ts] [PHP] [youtube-live-embed.php] [$level] $msg" . PHP_EOL;

    $dir = dirname(MINA_LOG_FILE);
    if (!is_dir($dir)) @mkdir($dir, 0777, true);
    @file_put_contents(MINA_LOG_FILE, $line, FILE_APPEND);
}

/**
 * Python 출력에서 YouTube videoId(11자)를 최대한 안전하게 추출
 * - 1) id=videoId 같은 패턴
 * - 2) watch?v=videoId / embed/videoId 패턴
 * - 3) 마지막 fallback: 11자 토큰들 중 첫 번째
 */
function extract_youtube_video_id($text) {
    // 1) id=XXXXXXXXXXX
    if (preg_match('/\bid\s*=\s*([A-Za-z0-9_-]{11})\b/', $text, $m)) return $m[1];

    // 2) watch?v=XXXXXXXXXXX
    if (preg_match('~\bwatch\?v=([A-Za-z0-9_-]{11})\b~', $text, $m)) return $m[1];

    // 3) /embed/XXXXXXXXXXX
    if (preg_match('~\b/embed/([A-Za-z0-9_-]{11})\b~', $text, $m)) return $m[1];

    // 4) 최후: 11자 토큰 아무거나
    if (preg_match('/\b([A-Za-z0-9_-]{11})\b/', $text, $m)) return $m[1];

    return null;
}

/**
 * Python 스크립트 호출해서 현재 라이브 videoId 가져오기
 * 반환: [videoId|null, errorCode(int)]
 *   0  = 정상(라이브 없음 포함)
 *   10 = API 키 파일 없음/형식오류
 *   11 = API 키 내용 없음/읽기 오류
 *   12 = YouTube API 호출 오류
 *   99 = python 자체 실행 실패 등 기타
 */
function get_live_video_id_from_python($channelId) {
    global $WORK_DIR, $PYTHON_BIN;

    $python = $PYTHON_BIN;
    $script = $WORK_DIR . '/youtube_get_live_id.py';

    $cmd = $python . ' ' . escapeshellarg($script) . ' ' . escapeshellarg($channelId);
    mina_log("Python 실행: {$cmd}");

    $output = [];
    $ret = 0;
    exec($cmd . ' 2>&1', $output, $ret); // stderr 포함

    $joined = implode("\n", $output);

    // ✅ (중요) Python 출력 전체를 로그에 남김 — 문제 재발 시 원인 즉시 확인 가능
    // 너무 길어지면 앞/뒤만 남기기
    $maxLen = 2000;
    $logText = $joined;
    if (strlen($logText) > $maxLen) {
        $logText = substr($logText, 0, 1200) . "\n...\n" . substr($logText, -700);
    }
    mina_log("Python RAW OUTPUT(ret={$ret}): " . str_replace("\n", " | ", $logText), "DEBUG");

    // ✅ videoId 추출
    $videoId = extract_youtube_video_id($joined);
    if ($videoId) {
        mina_log("Python 출력에서 videoId 추출 성공: {$videoId}");
        return [$videoId, 0];
    }

    // 정상 종료인데 videoId 못 찾음 → 라이브 없음으로 처리
    if ($ret === 0) {
        mina_log("Python 정상 종료, videoId(11자) 없음 → 라이브 없음 처리", "INFO");
        return [null, 0];
    }

    // ret != 0 → 에러 코드 해석
    mina_log("Python 종료코드 != 0 (ret={$ret})", 'ERROR');

    if ($ret === 10) return [null, 10];
    if ($ret === 11) return [null, 11];
    if ($ret === 12) return [null, 12];

    return [null, 99];
}

// ====================== 실제 처리 ======================

list($videoId, $errCode) = get_live_video_id_from_python($CHANNEL_ID);
$embedSrc = null;

if ($videoId && $errCode === 0) {
    // autoplay 안정화: mute/playsinline/origin 포함
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    $origin = ($isHttps ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? 'localhost');

    $embedSrc = "https://www.youtube.com/embed/" . rawurlencode($videoId)
        . "?autoplay=1"
        . "&mute=1"
        . "&playsinline=1"
        . "&controls=1"
        . "&rel=0"
        . "&origin=" . rawurlencode($origin);

    mina_log("임베드 SRC 생성: {$embedSrc}");
}

?>
<!doctype html>
<html lang="ko">
<head>
<meta charset="utf-8" />
<meta http-equiv="X-UA-Compatible" content="IE=edge" />
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover" />
<title>현재 실시간 방송 보기</title>
<style>
body{margin:0;padding:0;background:#000;color:#fff;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif;}
.video-container{position:relative;width:auto;height:100%;max-width:1280px;aspect-ratio:16/9;margin:0 auto;background:#000;}
.video-container iframe{position:absolute;inset:0;width:100%;height:100%;border:0;}
.info{max-width:1280px;margin:5px auto;padding:15px;font-size:14px;color:#ccc;word-break:break-all;}
code{color:#9fd3ff;}
</style>
</head>
<body>

<?php if ($embedSrc): ?>
    <div class="video-container">
        <iframe
            src="<?php echo htmlspecialchars($embedSrc, ENT_QUOTES, 'UTF-8'); ?>"
            allow="autoplay; encrypted-media; picture-in-picture; fullscreen"
            referrerpolicy="strict-origin-when-cross-origin"
            allowfullscreen
        ></iframe>
    </div>

    <div class="info">
        현재 진행 중인 라이브 방송을 표시합니다.<br>
        videoId = <code><?php echo htmlspecialchars($videoId, ENT_QUOTES, 'UTF-8'); ?></code>
    </div>
<?php else: ?>
    <div class="info">
        <?php
        if ($errCode === 0) {
            echo "현재 진행 중인 라이브 방송이 없습니다.<br>(예약만 있고 실제 LIVE가 없을 수 있습니다.)";
        } elseif ($errCode === 10) {
            echo "유튜브 API 키 파일이 존재하지 않습니다.<br>"
               . "<code>".$WORK_DIR."/conf/youtube_api_key.txt</code> 경로를 확인하세요.";
        } elseif ($errCode === 11) {
            echo "유튜브 API 키 파일 내용에 문제가 있습니다.<br>"
               . "파일 내용이 비어 있거나 읽기 오류가 발생했습니다.";
        } elseif ($errCode === 12) {
            echo "유튜브 Data API 호출 중 오류가 발생했습니다.<br>"
               . "자세한 내용은 <code>".$WORK_DIR."/log/log.txt</code>의 "
               . "<code>[PY] [youtube_get_live_id.py]</code> 로그를 확인하세요.";
        } else {
            echo "Python 실행 자체에 문제가 있습니다.<br>"
               . "서버에서 <code>python</code> 명령이 정상 동작하는지, "
               . "경로/권한을 확인하세요.";
        }
        ?>
    </div>
<?php endif; ?>

</body>
</html>
