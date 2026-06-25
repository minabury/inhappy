<?php
include_once("./conf/global.php");
require_once __DIR__ . '/vendor/autoload.php';

/* ====== 환경 설정 ====== */
$WORK_DIR   = "D:/work/mina";
$LOG_FILE   = $WORK_DIR . "/log/log.txt";
$TOKEN_JSON = $WORK_DIR . "/token.json";            // PHP가 저장
$ACCESS_JSON= $WORK_DIR . "/access_token.json";     // Python 변환 스크립트의 입력
$PICKLE_OUT = $WORK_DIR . "/token.pickle";          // Python 변환 결과
$CLIENT_SECRET = $WORK_DIR . "/client_secret.json"; // Python 변환에 필요
$PYTHON_BIN = "c:\Users\Administrator\AppData\Local\Programs\Python\Python313\python.exe";          // 환경에 맞게: 'python', 'py -3', 절대경로 등
$PY_SCRIPT  = $WORK_DIR . "/convert_token_embedded.py";

/* ====== 로깅 유틸 ====== */
function log_msg($msg) {
    global $LOG_FILE;
    $ts = date('Y.m.d H:i:s');
    $line = "[$ts] [PHP] $msg\n";
    echo nl2br(htmlspecialchars($line));
    if (!is_dir(dirname($LOG_FILE))) {
        @mkdir(dirname($LOG_FILE), 0777, true);
    }
    file_put_contents($LOG_FILE, $line, FILE_APPEND | LOCK_EX);
}

/* ====== 1) OAuth 코드 확인 ====== */
if (!isset($_GET['code'])) {
    log_msg("❌ 인증 코드(code)가 없습니다.");
    exit("❌ 인증 코드가 없습니다.");
}

/* ====== 2) Google Client 초기화 및 토큰 교환 ====== */
$client = new Google_Client();
$client->setAuthConfig($CLIENT_SECRET);
$client->addScope('https://www.googleapis.com/auth/youtube.force-ssl');
$client->setRedirectUri('https://www.inhappy.org:8443/mina/oauth2callback.php');
$client->setAccessType('offline');
$client->setPrompt('consent');

$accessToken = $client->fetchAccessTokenWithAuthCode($_GET['code']);
if (isset($accessToken['error'])) {
    $err = $accessToken['error_description'] ?? $accessToken['error'];
    log_msg("❌ 인증 실패: " . $err);
    exit("❌ 인증 실패: " . htmlspecialchars($err));
}

/* ====== 3) token.json 저장 ====== */
if (!is_dir($WORK_DIR)) {
    @mkdir($WORK_DIR, 0777, true);
}
file_put_contents($TOKEN_JSON, json_encode($accessToken, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
log_msg("✅ token.json 저장 완료: $TOKEN_JSON");

/* ====== 4) access_token.json 준비 (Python 입력용) ======
   - Python 스크립트는 created/expires_in/scope 등을 활용할 수 있으므로
     token.json 내용을 가급적 그대로 보존/copy 합니다.
   - scope가 누락된 경우 보강합니다.
*/
$raw = json_decode(file_get_contents($TOKEN_JSON), true);
if (!isset($raw['scope']) || empty($raw['scope'])) {
    $raw['scope'] = 'https://www.googleapis.com/auth/youtube.force-ssl';
}
file_put_contents($ACCESS_JSON, json_encode($raw, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
log_msg("✅ access_token.json 준비 완료: $ACCESS_JSON");

/* ====== 5) Python 스크립트 호출로 token.pickle 생성 ======
   - convert_token_embedded.py 는 D:/work/mina/ 하드코딩 버전(이전 답변 제공본) 사용 가정
   - 표준출력/에러를 수집해 화면과 로그에 함께 기록
*/
if (!file_exists($CLIENT_SECRET)) {
    log_msg("❌ client_secret.json 이 없습니다: $CLIENT_SECRET");
    exit("❌ client_secret.json 이 없습니다.");
}
if (!file_exists($PY_SCRIPT)) {
    log_msg("❌ Python 변환 스크립트가 없습니다: $PY_SCRIPT");
    exit("❌ 변환 스크립트(convert_token_embedded.py)가 없습니다. 먼저 배치해 주세요.");
}

$cmd = escapeshellarg($PYTHON_BIN) . " " . escapeshellarg($PY_SCRIPT) . " 2>&1";
log_msg("▶ Python 실행: $cmd");

$output = [];
$returnVar = 0;
exec($cmd, $output, $returnVar);

if (!empty($output)) {
    log_msg("── Python 출력 시작 ──");
    foreach ($output as $line) {
        log_msg("[PYT] " . $line);
    }
    log_msg("── Python 출력 끝 ──");
}

if ($returnVar !== 0) {
    log_msg("❌ Python 스크립트 종료 코드: $returnVar");
    exit("❌ 변환 실패 (종료 코드: $returnVar). 로그를 확인하세요.");
}

/* ====== 6) 결과 확인 ====== */
if (file_exists($PICKLE_OUT) && filesize($PICKLE_OUT) > 0) {
    log_msg("✅ token.pickle 생성 완료: $PICKLE_OUT");
    echo "<h2>✅ 인증 및 변환 성공!</h2>";
    echo "<p>token.json &rarr; access_token.json 생성 후, <code>token.pickle</code>까지 완료되었습니다.</p>";
} else {
    log_msg("❌ token.pickle 이 생성되지 않았습니다.");
    exit("❌ token.pickle 생성 실패. 로그를 확인하세요.");
}
 echo "<a href=\"./\"><font size=3>Go 방송센터 </font></a>";	

?>


