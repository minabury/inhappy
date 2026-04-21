<?php
include_once("./conf/global.php");
?>
<?php
/////////////////////////////////////////////
// 실시간 스트리밍 제목 변경 처리
// https://www.inhappy.org:9443/mina/youtube-title.php
/////////////////////////////////////////////

require_once __DIR__ . '/vendor/autoload.php';
// 설정
$clientSecretFile = $WORK_DIR.'client_secret.json';
$tokenFile = $WORK_DIR.'token.json';

echo "<font style='font-weight:400;font-size:14px;'><strong>".$clientSecretFile;
echo "<br>".$tokenFile;
echo "</font><hr>";


// OAuth2 인증을 위한 설정
$client = new Google_Client();
$client->setAuthConfig($clientSecretFile);
$client->addScope('https://www.googleapis.com/auth/youtube.force-ssl');
$client->setAccessType('offline');
$client->setRedirectUri('https://www.inhappy.org:9443/mina/youtube-title.php');

// 토큰 세팅
if (file_exists($tokenFile)) {
//    echo "<br>- (title.php) Access Token 있음\n";
    $accessToken = json_decode(file_get_contents($tokenFile), true);
    $client->setAccessToken($accessToken);
}

// 만료되었으면 리프레시
if ($client->isAccessTokenExpired()) {
    if ($client->getRefreshToken()) {
        $client->fetchAccessTokenWithRefreshToken($client->getRefreshToken());
        file_put_contents($tokenFile, json_encode($client->getAccessToken()));
        echo "(title.php) Access Token 갱신";
    } else {
        exit('(title.php) Refresh Token이 없습니다. 다시 인증하세요.');
    }
} else{
//    echo "<br>- (title.php) Access Token 유효함\n";
}

$youtube = new Google_Service_YouTube($client);

$liveBroadcastsResponse = $youtube->liveBroadcasts->listLiveBroadcasts('id,snippet,status', [
    'mine' => true
]);

$liveBroadcast = null;
foreach ($liveBroadcastsResponse->getItems() as $item) {
    if ($item->getStatus()->getLifeCycleStatus() === 'live') {
        $liveBroadcast = $item;
        break;
    }
}

if (!$liveBroadcast) {
    echo "(title.php) 현재 진행 중인 라이브 방송이 없습니다.\n";
    exit;
}

// 새 Snippet 객체 생성 및 설정
$snippet = $liveBroadcast->getSnippet();

$hh = date('H');

$date = date('Y-m-d');
$wd = get_yoil($date);

#$hh = "09";
$newTitle = "▣" . date('Y-m-d') ."(".$wd.") | 예배 LIVE | 행복한TV";

if($hh == "05") {
	$newTitle = "▣" . date('Y-m-d') ."(".$wd.") | 새벽기도회 | 대전유성 행복한교회 | 행복한TV";	
	
} elseif($hh == "09") {
	$newTitle = "▣" . date('Y-m-d')  ."(".$wd.") | 주일 9시 예배 LIVE | 행복한TV";		
	
} elseif($hh == "11") {
	$newTitle = "▣" . date('Y-m-d') ."(".$wd.") | 주일 11시 예배 LIVE | 행복한TV ";		

	} elseif($hh == "19") {
	$newTitle = "▣" . date('Y-m-d')  ."(".$wd.") | 수요기도회 LIVE | 행복한TV ";		
	
} else{
     $newTitle = "▣" . date('Y-m-d') ."(".$wd.") |  행복한TV";
}
//$newTitle = "▣" . date('Y-m-d') ."(".$wd.") | 추수감사절 전교인 감사찬양예배 | 행복한교회 방송채널2";
$snippet->setTitle($newTitle);

// 새 LiveBroadcast 객체 생성 (필요한 필드만 포함)
$broadcastUpdate = new Google_Service_YouTube_LiveBroadcast();
$broadcastUpdate->setId($liveBroadcast->getId());
$broadcastUpdate->setSnippet($snippet);

// 업데이트 호출 (snippet만 업데이트)
$updateResponse = $youtube->liveBroadcasts->update('snippet', $broadcastUpdate);

echo "(title.php) 제목이 성공적으로 변경되었습니다: \n" . $newTitle;


function get_yoil($date){
	$arr = array("일", "월", "화", "수", "목", "금", "토");
	return $arr[date("w", strtotime($date))];
}




