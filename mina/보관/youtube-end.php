<?php
include_once("./conf/global.php");
?>
<?php
/////////////////////////////////////////////
// 실시간 스트리밍 종료 처리 (블랙화면 시)
// https://www.inhappy.org:9443/mina/youtube-end.php
// 클라이언트 ID : 326181373524-0fb2vnbrm71spcqamopp0s9tehnlh0lv.apps.googleusercontent.com
// 클라이언트 보안 비밀번호 : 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
/////////////////////////////////////////////
//require_once 'vendor/autoload.php'; // Google API Client
require_once __DIR__ . '/vendor/autoload.php';

// 설정
$clientSecretFile = 'client_secret.json';
$tokenFile = 'token.json';

// Access Token 자동 갱신 추가하기
// 자동 토큰 갱신  버전

// OAuth2 인증을 위한 설정
$client = new Google_Client();
$client->setAuthConfig($clientSecretFile);
$client->addScope('https://www.googleapis.com/auth/youtube.force-ssl');
$client->setAccessType('offline');
$client->setRedirectUri('https://www.inhappy.org:9443/mina/youtube-end.php');

//copy('d:/youtube_token/token.json', $_SERVER['DOCUMENT_ROOT'].'/youtube/token.json' );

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
        echo "<br>- (end.php) Access Token이 갱신되었습니다.\n";
    } else {
        exit('<br>- (end.php) Refresh Token이 없습니다. 다시 인증하세요.\n');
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
		$message = "(end.php) [현재 진행 중인 라이브 방송이 없습니다.]";
		echo $message;		
        exit;
    }

 $broadcastId = $liveBroadcast->getId();
$thumbnails = $liveBroadcast->getSnippet()->getThumbnails();

if ($thumbnails->getMaxres()) {
    $thumbnailUrl = $thumbnails->getMaxres()->getUrl();
} elseif ($thumbnails->getHigh()) {
    $thumbnailUrl = $thumbnails->getHigh()->getUrl();
} else {
    $thumbnailUrl = $thumbnails->getDefault()->getUrl();
}

// 캐시 무효화용 쿼리 추가
$thumbnailUrl .= '?t=' . time();

$imageContent = file_get_contents($thumbnailUrl);


//    echo "방송 ID: $broadcastId\n";
//    echo "썸네일 URL: $thumbnailUrl\n";
//	echo "<img src='$thumbnailUrl' width=100 height=80>\n";	

    // 썸네일 이미지 다운로드
    $imageContent = file_get_contents($thumbnailUrl);
    if ($imageContent === false) {
        exit("<br>- 썸네일을 가져오지 못했습니다.\n");
    }

    // 이미지 저장 (임시)
    $tempImage = tempnam(sys_get_temp_dir(), 'thumb_') . '.jpg';
    file_put_contents($tempImage, $imageContent);

    // 이미지 로드
    $image = imagecreatefromjpeg($tempImage);
    if (!$image) {
        exit("<br>- 이미지를 로드할 수 없습니다.\n");
    }
    $width = imagesx($image);
    $height = imagesy($image);

    $blackPixelCount = 0;
    $totalPixelCount = $width * $height;

    // 픽셀 하나하나 검사
    for ($x = 0; $x < $width; $x += 10) { // 10px 단위 샘플링 (속도 개선)
        for ($y = 0; $y < $height; $y += 10) {
            $rgb = imagecolorat($image, $x, $y);
            $r = ($rgb >> 16) & 0xFF;
            $g = ($rgb >> 8) & 0xFF;
            $b = $rgb & 0xFF;

			//echo "R: $r, G:$g, B:$b\n";
            // 매우 어두운 색이면 블랙으로 판정
            if ($r < 30 && $g < 30 && $b < 30) {
                $blackPixelCount++;
            }
        }
    }

    // 샘플링한 총 픽셀 수
    $sampledPixelCount = ($width / 10) * ($height / 10);
    $blackRatio = $blackPixelCount / $sampledPixelCount;

   // echo "블랙 비율: " . round($blackRatio * 100, 2) . "%\n";

    if ($blackRatio >= 0.90) {
        echo "<br>- (end.php) 90% 이상 블랙! 스트리밍을 중단합니다.\n";

        // 스트리밍 중단 (transition)
        $youtube->liveBroadcasts->transition('complete', $broadcastId, ['part' => 'status']);
        echo "<br>- (end.php) 스트리밍 중단 요청 완료.\n";
    } else {
        echo "<br>- (end.php) 블랙 비율이 기준 미달. 스트리밍 유지.\n";
    }

    // 임시 파일 정리
    unlink($tempImage);

} catch (Google_Service_Exception $e) {
    echo '<br>- (end.php) Google API 오류: ' . $e->getMessage();
} catch (Exception $e) {
    echo '<br>- (end.php) 일반 오류: ' . $e->getMessage();
}

?>
