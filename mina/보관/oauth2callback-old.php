<?php
include_once("./conf/global.php");
?>
<?php
require_once __DIR__ . '/vendor/autoload.php';

$client = new Google_Client();
$client->setAuthConfig('client_secret.json');
$client->addScope('https://www.googleapis.com/auth/youtube.force-ssl');
$client->setRedirectUri('https://www.inhappy.org:9443/mina/oauth2callback.php');
$client->setAccessType('offline');
$client->setPrompt('consent');

if (!isset($_GET['code'])) {
    echo "❌ 인증 코드가 없습니다.";
    exit;
}

$WORK_DIR = "d:/work/mina";
$tokenPath = 'd:/work/mina/token.json'; 

$accessToken = $client->fetchAccessTokenWithAuthCode($_GET['code']);

if (isset($accessToken['error'])) {
    echo "❌ 인증 실패: " . htmlspecialchars($accessToken['error_description']);
    exit;
}

file_put_contents($tokenPath, json_encode($accessToken, JSON_PRETTY_PRINT));
echo "<h2>✅ 인증 성공!</h2><p>token.json 파일이 생성되었습니다.</p>";


###########################################
/* 토큰 복사 token.json - > access_token.json  */
###########################################
// 입력: 원본 응답 파일
$inputFile = $WORK_DIR . '/token.json';
$outputFile = $WORK_DIR . '/access_token.json';

// 파일 로드
if (!file_exists($inputFile)) {
    exit("❌ 원본 토큰 파일이 존재하지 않습니다: $inputFile\n");
}

$raw = json_decode(file_get_contents($inputFile), true);
if (!isset($raw['access_token'], $raw['refresh_token'], $raw['expires_in'], $raw['created'])) {
    exit("❌ 필수 항목 누락 (access_token, refresh_token, expires_in, created)\n");
}

// 변환
$converted = [
    'access_token'  => $raw['access_token'],
    'refresh_token' => $raw['refresh_token'],
    'expires_at'    => $raw['created'] + $raw['expires_in']
];

// 저장
file_put_contents($outputFile, json_encode($converted, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
echo "✅ 변환 완료 → token.json 생성됨\n";