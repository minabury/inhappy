<?php
include_once("./conf/global.php");
?>
<?php
require_once './vendor/autoload.php';

$client = new Google_Client();
$client->setAuthConfig('client_secret.json');  // 구글 클라이언트 비밀키
$client->addScope('https://www.googleapis.com/auth/youtube.force-ssl');
$client->setRedirectUri('https://www.inhappy.org:9443/mina/oauth2callback.php'); // 자동 리디렉션
$client->setAccessType('offline');
$client->setPrompt('consent');

$authUrl = $client->createAuthUrl();
echo "\n[1] 브라우저에서 다음 URL을 여세요:\n$authUrl\n\n";
echo "[2] 인증 후 자동으로 token.json 파일이 생성됩니다.\n";
