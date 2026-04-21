<?php
include_once("./conf/global.php");
?>
<?php
require_once __DIR__ . '/vendor/autoload.php';

// 설정값
$latencyType = 'low'; // normal, low, ultraLow 중 택1
$title = '자동 생성된 방송 테스트';
$startTime = date("c", strtotime("+5 minutes")); // 10분 후 시작

// 유효성 체크
$allowedTypes = ['normal', 'low', 'ultraLow'];
if (!in_array($latencyType, $allowedTypes)) {
    exit("Error: latencyType 값은 'normal', 'low', 'ultraLow' 중 하나여야 합니다.");
}

// 인증 준비
$clientSecretFile = 'client_secret.json';
$tokenFile = 'token.json';

$client = new Google_Client();
$client->setAuthConfig($clientSecretFile);
$client->addScope('https://www.googleapis.com/auth/youtube.force-ssl');
$client->setAccessType('offline');
$client->setRedirectUri('https://www.inhappy.org:9443/mina/youtube-create.php');

// 토큰 설정
if (file_exists($tokenFile)) {
    $accessToken = json_decode(file_get_contents($tokenFile), true);
    $client->setAccessToken($accessToken);
}

/*
if ($client->isAccessTokenExpired()) {
    if ($client->getRefreshToken()) {
        $client->fetchAccessTokenWithRefreshToken($client->getRefreshToken());
        file_put_contents($tokenFile, json_encode($client->getAccessToken()));
        echo "(create.php) Access Token 갱신됨\n";
    } else {
        exit('(create.php) Refresh Token이 없습니다. 인증 다시 진행하세요.');
    }
} else {
    echo "(create.php) Access Token 유효함\n";
}
*/
$youtube = new Google_Service_YouTube($client);

try {
    // 1. snippet 설정 (제목 및 예약시간)
    $snippet = new Google_Service_YouTube_LiveBroadcastSnippet();
    $snippet->setTitle($title);
    $snippet->setScheduledStartTime($startTime);

    // 2. contentDetails 설정 (latency 및 충돌 옵션 false)
    $contentDetails = new Google_Service_YouTube_LiveBroadcastContentDetails();
    $contentDetails->setLatencyPreference($latencyType);
    $contentDetails->setEnableDvr(false);
    $contentDetails->setEnableClosedCaptions(false);
    $contentDetails->setEnableContentEncryption(false);
    $contentDetails->setStartWithSlate(false);

    // 3. 방송 객체 구성
    $broadcast = new Google_Service_YouTube_LiveBroadcast();
    $broadcast->setSnippet($snippet);
    //$broadcast->setStatus((new Google_Service_YouTube_LiveBroadcastStatus())->setPrivacyStatus('unlisted')); // 공개범위: public, unlisted, private
	$status = new Google_Service_YouTube_LiveBroadcastStatus();
	$status->setPrivacyStatus('unlisted');
	$broadcast->setStatus($status);
    $broadcast->setContentDetails($contentDetails);

    // 4. 방송 생성
    $broadcastResponse = $youtube->liveBroadcasts->insert('snippet,status,contentDetails', $broadcast);

    $broadcastId = $broadcastResponse->getId();
    echo "(create.php) 방송 생성 완료. ID: {$broadcastId}\n";

} catch (Google_Service_Exception $e) {
    echo '(create.php) API 오류: ' . $e->getMessage() . "\n";
} catch (Exception $e) {
    echo '(create.php) 일반 오류: ' . $e->getMessage() . "\n";
}
?>
