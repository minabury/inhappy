<?php
die();
exit;
include_once("./conf/global.php");
?>
<?php
/////////////////////////////////////////////
// 실시간 스트리밍 강제종료 처리
// https://www.inhappy.org:9443/mina/youtube-cancel.php
/////////////////////////////////////////////
require_once __DIR__ . '/vendor/autoload.php';

// 설정
$clientSecretFile = $WORK_DIR.'client_secret.json';
$tokenFile = $WORK_DIR.'token.json';

echo "<font style='font-weight:400;font-size:14px;'><strong>".$clientSecretFile;
echo "<br>".$tokenFile;
echo "</font><hr>";

date_default_timezone_set('Asia/Seoul');
$weekn = date('N');
$weekday = date('l', strtotime($date)); 
$Hour = date('H');
$minu = date('i');
$Hourminu = date('H:i');
$weekdays = ['', '월요일', '화요일', '수요일', '목요일', '금요일', '토요일','주일'];
$dayIndex = date('w', strtotime($date));
//$Hour = 12;
//$minu = 30;
//$weekn = 7;
$allowed = false;

// 주일 오후 12:05 이후
if ($weekn == 7 && $Hourminu >= "12:05") {
    $allowed = true;
}
// 평일 새벽 05:40 ~ 06:40
elseif ($weekn >= 1 && $weekn <= 5 && $Hourminu >= "05:40" && $Hourminu <= "06:40") {
    $allowed = true;
}
// 수요일 오후 20:20 이후
elseif ($weekn == 3 && $Hourminu >= "20:20") {
    $allowed = true;
}

if (!$allowed) {
    echo "<font color=blue>- 현재 시각 ".$Hourminu."(".$weekdays[$weekn].") -</font><br>";
    echo "<font color=black>&nbsp;⁂강제종료 가능시간⁂</font><br>";
    echo "- 평일 새벽 05시 40분 ~ 06시 40분<br>";
    echo "- 주일 오후 12시 05분 이후<br>";
    echo "- 수 20시 20분 이후<br>";
    exit;
}

// OAuth2 인증을 위한 설정
$client = new Google_Client();
$client->setAuthConfig($clientSecretFile);
$client->addScope('https://www.googleapis.com/auth/youtube.force-ssl');
$client->setAccessType('offline');
$client->setRedirectUri('https://www.inhappy.org:9443/mina/main.php');

// 토큰 세팅
if (file_exists($tokenFile)) {
    $accessToken = json_decode(file_get_contents($tokenFile), true);
    $client->setAccessToken($accessToken);
}

// 만료되었으면 리프레시
if ($client->isAccessTokenExpired()) {
    if ($client->getRefreshToken()) {
        $client->fetchAccessTokenWithRefreshToken($client->getRefreshToken());
        file_put_contents($tokenFile, json_encode($client->getAccessToken()));
        echo "(cancel.php) Access Token 갱신함.";
    } else {
        exit('(cancel.php) Refresh Token 없음. 구글계정으로 새로 인증하세요.');
    }
}

$youtube = new Google_Service_YouTube($client);

try {
    // 현재 사용자 본인의 모든 방송 조회
    $liveBroadcastsResponse = $youtube->liveBroadcasts->listLiveBroadcasts('id,snippet,status', [
        'mine' => true
    ]);

    // "active" 상태인 방송 찾기
    $liveBroadcast = null;
    foreach ($liveBroadcastsResponse->getItems() as $item) {
        if ($item->getStatus()->getLifeCycleStatus() === 'live') {
            $liveBroadcast = $item;
            break;
        }
    }
    if (!$liveBroadcast) {
		$message = "(cancel.php)진행 중인 라이브 방송이 없습니다.";
		echo $message;		
        exit;
    }

	$broadcastId = $liveBroadcast->getId();
 
 
	// 스트리밍 강제중단 (transition)
	$youtube->liveBroadcasts->transition('complete', $broadcastId, ['part' => 'status']);
	echo "(cancel.php) 스트리밍 강제종료 요청함. 종료여부는 라이브영상을 확인하세요.\n";
 
  
} catch (Google_Service_Exception $e) {
    echo '(cancel.php) Google API 오류: ' . $e->getMessage();
	
} catch (Exception $e) {
    echo '(cancel.php) 일반 오류: ' . $e->getMessage();
}



?>
