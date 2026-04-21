<?php
/////////////////////////////////////////////////////////////////////////////
// 실시간 스트리밍 종료 처리 (블랙화면 시)
// 60초 간격으로 루프 실행
// https://www.inhappy.org:9443/mina/youtube-quit.php
/////////////////////////////////////////////////////////////////////////////
include_once("./conf/global.php");

set_time_limit(0); // 무제한 실행

require_once __DIR__ . '/vendor/autoload.php';

// 설정 파일
$WORK_DIR = "d:/work/mina";
$clientSecretFile = $WORK_DIR.'client_secret.json';
$tokenFile        = $WORK_DIR.'token.json';

// Google Client 초기화
$client = new Google_Client();
$client->setAuthConfig($clientSecretFile);
$client->addScope('https://www.googleapis.com/auth/youtube.force-ssl');
$client->setAccessType('offline');
$client->setRedirectUri('https://www.inhappy.org:9443/mina/youtube-quit.php');

//copy('d:/youtube_token/token.json', $_SERVER['DOCUMENT_ROOT'].'/youtube/token.json' );

// 기존 토큰 로드
if (file_exists($tokenFile)) {
    $accessToken = json_decode(file_get_contents($tokenFile), true);
    $client->setAccessToken($accessToken);
} else {
    exit('(quit.php)토큰 파일이 없습니다. 먼저 인증을 진행하세요.');
}
 // 토큰 만료 시 자동 갱신
 if ($client->isAccessTokenExpired()) {
            if ($client->getRefreshToken()) {
                $client->fetchAccessTokenWithRefreshToken($client->getRefreshToken());
                file_put_contents($tokenFile, json_encode($client->getAccessToken()));
//                echo "- (quit.php)[" . date('Y-m-d H:i:s') . "] Access Token 갱신됨\n";
            } else {
                throw new Exception('(quit.php)Refresh Token이 없습니다. 다시 인증하세요.');
//				 break;
        }
 }
// YouTube 서비스 객체
$youtube = new Google_Service_YouTube($client);

while (true) {
    try {

        // 현재 진행 중인 라이브 조회
        $response = $youtube->liveBroadcasts->listLiveBroadcasts('id,snippet,status', [
            'mine' => true
        ]);
        $liveBroadcast = null;
        foreach ($response->getItems() as $item) {
            if ($item->getStatus()->getLifeCycleStatus() === 'live') {
                $liveBroadcast = $item;
                break;
            }
        }

        if (!$liveBroadcast) {
			// echo "[" . date('Y-m-d H:i:s') . "] 진행 중인 라이브 방송이 없습니다. 60초 후 재시도합니다.\n";
			// sleep(60);
			// continue;
//            echo "<br>- (quit.php)[" . date('Y-m-d H:i:s') . "] 진행 중인 라이브 방송이 없습니다. \n";   
            echo "(quit.php) 현재 진행 중인 라이브 방송이 없습니다. ";   			
			  break;
        }

        $broadcastId = $liveBroadcast->getId();
        $thumbs      = $liveBroadcast->getSnippet()->getThumbnails();
        // 해상도 우선순위 선택
        if ($thumbs->getMaxres()) {
            $thumbnailUrl = $thumbs->getMaxres()->getUrl();
        } elseif ($thumbs->getHigh()) {
            $thumbnailUrl = $thumbs->getHigh()->getUrl();
        } else {
            $thumbnailUrl = $thumbs->getDefault()->getUrl();
        }
        // 캐시 방지
        $thumbnailUrl .= '?t=' . time();

        // 썸네일 다운로드
        $imageData = @file_get_contents($thumbnailUrl);
        if ($imageData === false) {
            throw new Exception(' 썸네일을 가져오지 못했습니다.');
		    break;
        }
        $tempImage = tempnam(sys_get_temp_dir(), 'thumb_') . '.jpg';
        file_put_contents($tempImage, $imageData);

        // 이미지 로드
        $img = @imagecreatefromjpeg($tempImage);
        if (!$img) {
            @unlink($tempImage);
            throw new Exception('이미지를 로드할 수 없습니다.');
			 break;
        }

        $w = imagesx($img);
        $h = imagesy($img);

        $blackCount   = 0;
        $sampledCount = 0;
        // 10px 간격 샘플링
        for ($x = 0; $x < $w; $x += 10) {
            for ($y = 0; $y < $h; $y += 10) {
                $rgb = imagecolorat($img, $x, $y);
                $r   = ($rgb >> 16) & 0xFF;
                $g   = ($rgb >> 8) & 0xFF;
                $b   = $rgb & 0xFF;
                $sampledCount++;
                if ($r < 30 && $g < 30 && $b < 30) {
                    $blackCount++;
                }
            }
        }

        $blackRatio = $blackCount / $sampledCount;
        //echo "[" . date('Y-m-d H:i:s') . "] 블랙 비율: " . round($blackRatio * 100, 2) . "%\n";

        // 90% 이상일 때 스트리밍 종료
        if ($blackRatio >= 0.90) {
            echo "<br>- (quit.php)[" . date('Y-m-d H:i:s') . "] 90% 이상 블랙! 스트리밍 중지 처리합니다.\n";
            $youtube->liveBroadcasts->transition('complete', $broadcastId, ['part' => 'status']);
            echo "<br>- (quit.php)[" . date('Y-m-d H:i:s') . "] 스트리밍 중지 완료.\n";
            // 리소스 정리
            imagedestroy($img);
            unlink($tempImage);
            break; // 루프 종료
        }

        // 리소스 정리
        imagedestroy($img);
        unlink($tempImage);

    } catch (Google_Service_Exception $e) {
        echo "<br>- (quit.php)[" . date('Y-m-d H:i:s') . "] Google API 오류입니다.: " . $e->getMessage() . "\n";
		break;
    } catch (Exception $e) {
        echo "<br>- (quit.php)[" . date('Y-m-d H:i:s') . "] 오류: " . $e->getMessage() . "\n";
		break;
    }
	 // 60초 대기 후 다음 반복
    sleep(20);
}
