<?php
include_once("./conf/global.php");
?>
<pre>
<?php
require_once __DIR__ . '/vendor/autoload.php';

$latencyType = 'low'; // 'normal', 'low', 'ultraLow' 중 하나

$allowedTypes = ['normal', 'low', 'ultraLow'];
if (!in_array($latencyType, $allowedTypes)) {
    exit("Error: latencyType 값은 'normal', 'low', 'ultraLow' 중 하나여야 합니다.");
}

// 설정
$clientSecretFile = 'client_secret.json';
$tokenFile = 'token.json';

// OAuth2 인증을 위한 설정
$client = new Google_Client();
$client->setAuthConfig($clientSecretFile);
$client->addScope('https://www.googleapis.com/auth/youtube.force-ssl');
$client->setAccessType('offline');
$client->setRedirectUri('https://www.inhappy.org:9443/mina/youtube-latency.php');

// 토큰 세팅
if (file_exists($tokenFile)) {
//    echo "<br>- (latency.php) Access Token 있음\n";
    $accessToken = json_decode(file_get_contents($tokenFile), true);
    $client->setAccessToken($accessToken);
}

// 만료되었으면 리프레시
if ($client->isAccessTokenExpired()) {
    if ($client->getRefreshToken()) {
        $client->fetchAccessTokenWithRefreshToken($client->getRefreshToken());
        file_put_contents($tokenFile, json_encode($client->getAccessToken()));
        echo "(latency.php) Access Token 갱신";
    } else {
        exit('(latency.php) Refresh Token이 없습니다. 다시 인증하세요.\n');
    }
} else{
    echo "(latency.php) Access Token 유효함\n";
}

$youtube = new Google_Service_YouTube($client);

try {
    // 내 계정에서 예약된 방송 1건 조회
    $response = $youtube->liveBroadcasts->listLiveBroadcasts('id,snippet,contentDetails', [
        'broadcastStatus' => 'upcoming', // 또는 'live'
//		'broadcastStatus' => 'all',  // 또는 'live', 'upcoming' 등 필요에 따라	
        'maxResults' => 1
    ]);
		
	
    $items = $response->getItems();

    if (count($items) > 0) {
        $broadcastId = $items[0]->getId();
        echo "(latency.php)Broadcast ID: " . $broadcastId."\n";
    } else {
        echo "(latency.php)No upcoming broadcasts found."."\n";
		exit;
    }


// 방송 정보 가져오기
$broadcasts = $youtube->liveBroadcasts->listLiveBroadcasts('id,snippet,contentDetails,status', [
    'id' => $broadcastId
]);

if (count($broadcasts->getItems()) === 0) {
    echo "(latency.php)No broadcast found.\n";
    exit;
}

$broadcast = $broadcasts->getItems()[0];
$contentDetails = $broadcast->getContentDetails();

echo "--- 방송 상태 확인 ---\n";
echo "EnableDvr: " . var_export($contentDetails->getEnableDvr(), true) . "\n";
echo "EnableClosedCaptions: " . var_export($contentDetails->getEnableClosedCaptions(), true) . "\n";
echo "EnableContentEncryption: " . var_export($contentDetails->getEnableContentEncryption(), true) . "\n";
echo "StartWithSlate: " . var_export($contentDetails->getStartWithSlate(), true) . "\n";
echo "RecordFromStart: " . var_export($contentDetails->getRecordFromStart(), true) . "\n";
echo "LatencyPreference: " . var_export($contentDetails->getLatencyPreference(), true) . "\n";



// ❗ 모든 충돌 항목을 정확히 false 처리
$contentDetails->setEnableDvr(false);
$contentDetails->setEnableClosedCaptions(false);
$contentDetails->setEnableContentEncryption(false);
$contentDetails->setStartWithSlate(false);

// ⚠️ 이 줄은 절대 사용하지 마세요 (금지된 상태 많음)
 $contentDetails->setRecordFromStart(false);

// ✅ latencyPreference 설정
$contentDetails->setLatencyPreference($latencyType);

// 반영
$broadcast->setContentDetails($contentDetails);

// 반드시 전체 파트 명시
$updated = $youtube->liveBroadcasts->update('snippet,contentDetails,status', $broadcast);
echo "(latency.php)Latency 설정이 '{$latencyType}' 으로 변경되었습니다.\n";


} catch (Google_Service_Exception $e) {
    echo '(latency.php)API Error: ' . $e->getMessage()."\n";
} catch (Exception $e) {
    echo '(latency.php)General Error: ' . $e->getMessage()."\n";
}

?>