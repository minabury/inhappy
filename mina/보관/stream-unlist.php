<?php
include_once("./conf/global.php");
?>
<?php
/////////////////////////////////////////////
// 실시간방송 영상 입부공개설정
// https://www.inhappy.org:9443/mina/stream-unlist.php
require_once __DIR__ . '/vendor/autoload.php';

// 설정
$clientSecretFile = 'client_secret.json';
$tokenFile = 'token.json';

// OAuth2 인증을 위한 설정
$client = new Google_Client();
$client->setAuthConfig($clientSecretFile);
$client->addScope('https://www.googleapis.com/auth/youtube.force-ssl');
$client->setAccessType('offline');
$client->setRedirectUri('https://www.inhappy.org:9443/mina/stream-unlist.php');

// 토큰 세팅
if (file_exists($tokenFile)) {
    echo "- (stream-unlist.php) Access Token 있음\n";
    $accessToken = json_decode(file_get_contents($tokenFile), true);
    $client->setAccessToken($accessToken);
}

// 만료되었으면 리프레시
/*
if ($client->isAccessTokenExpired()) {
    if ($client->getRefreshToken()) {
        $client->fetchAccessTokenWithRefreshToken($client->getRefreshToken());
        file_put_contents($tokenFile, json_encode($client->getAccessToken()));
        echo "- (stream-unlist.php) Access Token 갱신\n";
    } else {
        exit('- (stream-unlist.php) Refresh Token이 없습니다. 다시 인증하세요.\n');
    }
} else{
    echo "- (stream-unlist.php) Access Token 유효함\n";
}
*/
$youtube = new Google_Service_YouTube($client);
$keyword = '수요기도회'; // 찾고 싶은 키워드
$nextPageToken = null;
$matchedVideos = [];

do {
    $searchResponse = $youtube->search->listSearch('id,snippet', [
        'forMine' => true,
        'type' => 'video',
        'maxResults' => 10,
        'pageToken' => $nextPageToken,
        'order' => 'date'
    ]);

    foreach ($searchResponse['items'] as $item) {
        $videoId = $item['id']['videoId'];
        $title = $item['snippet']['title'];
        $description = $item['snippet']['description'];

        // video 상태 확인
        $videoResponse = $youtube->videos->listVideos('status,snippet', [
            'id' => $videoId
        ]);

        if (count($videoResponse['items']) === 0) continue;

        $video = $videoResponse['items'][0];
        $status = $video['status'];

//            (strpos($title, $keyword) !== false || strpos($description, $keyword) !== false)) {
        if ($status['privacyStatus'] === 'public' &&
            strpos($title, $keyword) !== false) {			
            
            // 일부공개로 상태 변경
            $status['privacyStatus'] = 'unlisted';

            $updateVideo = new Google_Service_YouTube_Video();
            $updateVideo->setId($videoId);
            $updateVideo->setStatus($status);
            $updateVideo->setSnippet($video['snippet']);

            $youtube->videos->update('snippet,status', $updateVideo);

            echo "🔄 공개 → 일부공개: $title ($videoId)<br>\n";
        }
    }

    $nextPageToken = $searchResponse['nextPageToken'] ?? null;

} while ($nextPageToken);







