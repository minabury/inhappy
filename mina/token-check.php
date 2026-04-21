<?php
include_once("./conf/global.php");
# https://www.inhappy.org:9443/mina/token-check.php
require_once __DIR__ . '/vendor/autoload.php';

// ▣ 설정
define('LOG_FILE', $WORK_DIR.'log/log.txt');
define('LOG_MAX_SIZE', 102400); // 1MB
define('LOG_BACKUP_COUNT', 15);       // 최대 백업 파일 수

// ▣ 로그 기록 함수
function log_msg($level, $message) {
    $datetime = date('Y-m-d H:i:s');
    $formatted = "[$datetime] [PHP] [token-check.php]$message\n";

    // 표준 출력
    echo nl2br($formatted);

    // 로그 회전 확인
    rotate_log_file_if_needed();

    // 파일에 기록
    file_put_contents(LOG_FILE, $formatted, FILE_APPEND | LOCK_EX);
}

// ▣ 로그 회전 함수
function rotate_log_file_if_needed() {
    GLOBAL $WORK_DIR;
    if (file_exists(LOG_FILE) && filesize(LOG_FILE) >= LOG_MAX_SIZE) {
        // 기존 로그 백업
        for ($i = LOG_BACKUP_COUNT - 1; $i >= 1; $i--) {
            $src = $WORK_DIR . "log/log_$i.txt";
            $dst = $WORK_DIR . "log/log_" . ($i + 1) . ".txt";
            if (file_exists($src)) {
                rename($src, $dst);
            }
        }
        rename(LOG_FILE, $WORK_DIR . "log/log_1.txt");
    }
}

// ▣ 전역 예외/에러 핸들러
set_exception_handler(function($e) {
    log_msg("ERROR", " 오류: " . $e->getMessage());
});

set_error_handler(function($errno, $errstr, $errfile, $errline) {
    log_msg("오류", "[$errno] $errstr in $errfile:$errline");
});


/* =========================================================
   ★ 가장 먼저 실행됨: d:/work/mina/token_restore.py 호출
   - token.json / token.pickle 무결성 복원
========================================================= */
try {
    // 1순위: MINA_PYTHON 환경변수
#    $pythonExe = getenv('MINA_PYTHON');
	$pythonExe = $PYTHON_BIN;	

    // 2순위: python.exe 절대경로 후보들(필요 시 추가)
    if (!$pythonExe) {
        $candidates = [
            'C:\\Python313\\python.exe',
            'c:\\Users\\Administrator\\AppData\\Local\\Programs\\Python\\Python313\python.exe',
        ];
        foreach ($candidates as $c) {
            if (file_exists($c)) { $pythonExe = $c; break; }
        }
    }

    // 3순위: 그냥 python
    $pythonExe = $pythonExe ?: 'python';

    // token_restore.py 위치 (요청 경로 고정)
    $restoreScript = 'd:/work/mina/token_restore.py';

    if (file_exists($restoreScript)) {

$cmd = escapeshellcmd($pythonExe) . ' ' . escapeshellarg($restoreScript);
log_msg("INFO", "token_restore.py 실행: $cmd");

$out = [];
$ret = 0;
@exec($cmd . " > NUL 2>&1", $out, $ret);

$outStr = implode("\n", $out);
#log_msg("INFO", "token_restore.py 실행 결과 ret=$ret");
#if ($outStr !== '') log_msg("INFO", "token_restore.py 출력:\n$outStr");

// 1차가 "파이썬 명령 자체를 못 찾은 경우"에만 재시도
$pythonNotFound =
    ($ret === 9009 || $ret === 127) ||
    stripos($outStr, "not recognized as an internal or external command") !== false ||
    stripos($outStr, "not recognized") !== false;

if ($pythonNotFound) {
    $cmd2 = 'py -3 ' . escapeshellarg($restoreScript);
    log_msg("INFO", "python 미인식 → 재시도: $cmd2");

    $out2 = [];
    $ret2 = 0;
    @exec($cmd2 . " 2>&1", $out2, $ret2);

    $outStr2 = implode("\n", $out2);
    log_msg("INFO", "재시도 결과 ret=$ret2");
    if ($outStr2 !== '') log_msg("INFO", "재시도 출력:\n$outStr2");
}

        if ($ret === 0) {
            log_msg("INFO", " token_restore.py 완료(OK)");
        } else {
            log_msg("ERROR", " token_restore.py 실패(ret=$ret) / " . implode(" | ", $out));
        }

    } else {
        log_msg("ERROR", " token_restore.py 파일 없음: $restoreScript");
    }

} catch (Exception $e) {
    log_msg("ERROR", " token_restore.py 실행 중 예외: " . $e->getMessage());
}



/* =========================================================
   이하 기존 토큰 처리 로직 그대로
========================================================= */

// ▣ 예제 로직: 토큰 처리
$clientSecretFile = $WORK_DIR . 'client_secret.json';
$tokenFile = $WORK_DIR . 'token.json';

$client = new Google_Client();
$client->setAuthConfig($clientSecretFile);
$client->addScope('https://www.googleapis.com/auth/youtube.force-ssl');
$client->setAccessType('offline');

if (file_exists($tokenFile)) {
    $accessToken = json_decode(file_get_contents($tokenFile), true);
    $client->setAccessToken($accessToken);
//    log_msg("알림", " ".$tokenFile."<br>");
    if ($client->isAccessTokenExpired()) {
        if (isset($accessToken['refresh_token'])) {
            $client->fetchAccessTokenWithRefreshToken($accessToken['refresh_token']);
            $newToken = $client->getAccessToken();
            $newToken['refresh_token'] = $accessToken['refresh_token'];
            file_put_contents($tokenFile, json_encode($newToken));
            log_msg("알림", "Access token 갱신!");
        } else {
            log_msg("오류", "refresh_token 없음. 재인증 필요");
            errmsg_Send();			
            $re_msg = re_Auth($client);
        }
    } else {
        log_msg("알림", "Access token 유효!");
    }

} else {
    log_msg("경고", "token.json 없음!");
    errmsg_Send();	
    $re_msg = re_Auth($client);
}


function re_Auth($client) {
    $client->setPrompt('consent'); // 매번 refresh_token 받기 위함
    $client->setRedirectUri('https://www.inhappy.org:9443/mina/oauth2callback.php'); // 자동 리디렉션
    // 최초 인증 링크 출력
    $authUrl = $client->createAuthUrl();
    $re_msg = "";
    $re_msg .= "<br>\n구글 크롬에서 아래 URL을 열어서 인증하세요.\n"; 	
    $re_msg .= "계정은 minabury@gmail.com <br>\n";
    $re_msg .= "[<a href=\"$authUrl\" target=_new>인증실행</a>]<br><br>\n\n";

    echo $re_msg;
    return $re_msg;
}

function errmsg_Send() {
    return;
    $db_conn = new mysqli("localhost", "root", "!kbsi1234", "xmcs"); 
    mysqli_query($db_conn,"SET NAMES utf8");
    $db_select = mysqli_select_db($db_conn,'xmcs');

    $login_nm = "행복한채널";
    $SCHEDULE_TYPE = 0;
    $SUBJECT = "YOUTUBE DATA API 토큰만료 알림";
    $NOW_DATE = date('YmdHi'); //DB 추가시각
    $SEND_DATE = date('YmdHi'); //발송희망시각(예약발송시)//발송희망시각(예약발송시)
    $CALLBACK = "0428269191";
    $DEST_INFO = "민안기^01043190730"; 
    $dest_count = 1;
    $msg_type = 0;
    $RESERVED1 = "토큰만료알림";
    $RESERVED3 = "개인별발송";
    
    $CONTENT = "토큰 만료됨. 토큰인증을 실행하세요.\n https://www.inhappy.org:9443/mina/youtube-token.php"; 

    $stmt = $db_conn->prepare("INSERT INTO SDK_MMS_SEND (
    USER_ID, SCHEDULE_TYPE, SUBJECT, NOW_DATE, SEND_DATE,
    CALLBACK, DEST_COUNT, DEST_INFO, MSG_TYPE, MMS_MSG,
    RESERVED1, RESERVED3
    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    $stmt->bind_param("sissssisisss",
    $login_nm, $SCHEDULE_TYPE, $SUBJECT, $NOW_DATE, $SEND_DATE,
    $CALLBACK, $dest_count, $DEST_INFO, $msg_type, $CONTENT,
    $RESERVED1, $RESERVED3
    );

    $stmt->execute();
}
?>
