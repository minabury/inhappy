<?php
include_once("./conf/global.php");
?>
<?
# https://www.inhappy.org:9443/mina/youtube-token.php

require_once './vendor/autoload.php';

$client = new Google_Client();
$client->setAuthConfig('client_secret.json');
$client->addScope(Google_Service_YouTube::YOUTUBE_FORCE_SSL);
$client->setAccessType('offline');
$client->setPrompt('consent'); // 매번 refresh_token 받기 위함
$client->setRedirectUri('https://www.inhappy.org:9443/mina/oauth2callback.php'); // 자동 리디렉션

// 기존 토큰 로딩
if (file_exists('token.json')) {
    $tokenData = json_decode(file_get_contents('token.json'), true);
    $client->setAccessToken($tokenData);

    // Access Token 만료 시 Refresh Token으로 갱신
    if ($client->isAccessTokenExpired()) {
        if ($client->getRefreshToken()) {
		        $newToken = $client->fetchAccessTokenWithRefreshToken($client->getRefreshToken());
	            file_put_contents('token.json', json_encode($client->getAccessToken()));
	            echo "Refresh token 완료 \n";			
        } else {
            echo "Refresh token 없음 – 다시 인증 필요 \n";
        }
    } else{
	            echo "유효한 token \n";					
	}
} else {
    // 최초 인증 링크 출력
    $authUrl = $client->createAuthUrl();
    echo "* 구글 크롬에서 아래 URL을 열어서 인증하세요. <br>\n"; 	
//	echo " https://www.inhappy.org:9443/mina/youtube-token.php<br><br>\n\n";
    echo "* 계정은 minabury@gmail.com <br>\n";
    echo " [<a href=\"$authUrl\" target=_new>인증실행</a>]<br><br>\n\n";
    echo " [링크복사]<br>\n";	
    echo $authUrl;
}
?>

