<?php
include_once("./conf/global.php");
?>
<pre>
<?php
ini_set('max_execution_time', 300); // 5분으로 설정

require 'vendor/autoload.php';
use WebSocket\Client;
use PDO;

$OBS_WS_URI = "ws://localhost:4455";
$TOKEN_FILE = __DIR__ . '/access_token.json';
$CLIENT_SECRET_FILE = __DIR__ . '/client_secret.json';

$DB_CONFIG = [
    'host' => 'localhost',
    'dbname' => 'xmcs',
    'user' => 'root',
    'pass' => '!kbsi1234',
    'charset' => 'utf8mb4'
];

function loadClientSecrets($path) {
    if (!file_exists($path)) throw new Exception("❌ client_secret.json 없음");
    $data = json_decode(file_get_contents($path), true);
    $block = $data['installed'] ?? $data['web'] ?? null;
    if (!$block || empty($block['client_id']) || empty($block['client_secret'])) {
        throw new Exception("❌ client_id 또는 client_secret 누락");
    }
    return [
        'client_id' => $block['client_id'],
        'client_secret' => $block['client_secret']
    ];
}

function getValidAccessToken($tokenPath, $clientSecrets) {
    if (!file_exists($tokenPath)) throw new Exception("❌ token.json 없음");
    $data = json_decode(file_get_contents($tokenPath), true);
    if (!$data || empty($data['access_token']) || empty($data['expires_at'])) {
        throw new Exception("❌ access_token 정보 불완전");
    }
    if (time() >= ($data['expires_at'] - 60)) {
        echo "🔁 access_token 만료 감지 → 갱신 중...\n";
        $data = refreshAccessToken($data, $tokenPath, $clientSecrets);
    } else {
        echo "✅ access_token 유효함\n";
    }
    return $data['access_token'];
}

function refreshAccessToken($data, $path, $clientSecrets) {
    $post = http_build_query([
        'client_id' => $clientSecrets['client_id'],
        'client_secret' => $clientSecrets['client_secret'],
        'refresh_token' => $data['refresh_token'],
        'grant_type' => 'refresh_token'
    ]);
    $ch = curl_init("https://oauth2.googleapis.com/token");
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $post,
        CURLOPT_HTTPHEADER => ["Content-Type: application/x-www-form-urlencoded"]
    ]);
    $res = curl_exec($ch);
    curl_close($ch);
    $json = json_decode($res, true);
    if (!isset($json['access_token'])) throw new Exception("❌ access_token 갱신 실패: $res");
    $data['access_token'] = $json['access_token'];
    $data['expires_at'] = time() + $json['expires_in'];
    file_put_contents($path, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    echo "✅ access_token 갱신 완료\n";
    return $data;
}

function createLiveBroadcast($accessToken) {
    $title = "자동 방송 " . date("Y-m-d H:i:s");
    $startTime = date("c", strtotime("+1 minutes"));

    $body = [
        "snippet" => [
            "title" => $title,
            "scheduledStartTime" => $startTime
        ],
        "status" => [
            "privacyStatus" => "public"
        ],
        "contentDetails" => [
            "enableAutoStart" => false,
            "enableAutoStop" => false
        ]
    ];

    $headers = [
        "Authorization: Bearer $accessToken",
        "Accept: application/json",
        "Content-Type: application/json"
    ];

    $url = "https://www.googleapis.com/youtube/v3/liveBroadcasts?part=snippet,status,contentDetails";
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_POSTFIELDS => json_encode($body)
    ]);
    $res = curl_exec($ch);
    curl_close($ch);
    $json = json_decode($res, true);
    if (!isset($json['id'])) {
        throw new Exception("❌ 방송 생성 실패: " . ($json['error']['message'] ?? '응답 없음'));
    }
    echo "📡 방송 생성 완료: {$json['id']}\n";

    patchLiveChatDisable($accessToken, $json['id']);

    return $json['id'];
}

function createLiveStream($accessToken) {
    $streamTitle = "자동 스트림 " . date("Y-m-d H:i:s");
    $body = [
        "snippet" => [
            "title" => $streamTitle
        ],
        "cdn" => [
            "frameRate" => "30fps",
            "ingestionType" => "rtmp",
            "resolution" => "720p"
        ]
    ];
    $headers = [
        "Authorization: Bearer $accessToken",
        "Accept: application/json",
        "Content-Type: application/json"
    ];
    $url = "https://www.googleapis.com/youtube/v3/liveStreams?part=snippet,cdn";
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_POSTFIELDS => json_encode($body)
    ]);
    $res = curl_exec($ch);
    curl_close($ch);
    $json = json_decode($res, true);
    if (!isset($json['id'])) throw new Exception("❌ 스트림 생성 실패");
    echo "✅ 스트림 생성 완료: {$json['id']}\n";
    return $json['id'];
}

function bindBroadcastToStream($accessToken, $broadcastId, $streamId) {
    $url = "https://www.googleapis.com/youtube/v3/liveBroadcasts/bind?id={$broadcastId}&part=id,contentDetails&streamId={$streamId}";
    $headers = [
        "Authorization: Bearer $accessToken",
        "Accept: application/json"
    ];
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => $headers
    ]);
    $res = curl_exec($ch);
    curl_close($ch);
    $json = json_decode($res, true);
    if (!isset($json['id'])) throw new Exception("❌ 방송과 스트림 바인딩 실패");
    echo "🔗 방송과 스트림 바인딩 완료\n";
}


function patchLiveChatDisable($accessToken, $broadcastId) {
    $url = "https://www.googleapis.com/youtube/v3/liveBroadcasts?part=contentDetails";
    $data = [
        "id" => $broadcastId,
        "contentDetails" => ["enableLiveChat" => false]
    ];
    $headers = [
        "Authorization: Bearer $accessToken",
        "Accept: application/json",
        "Content-Type: application/json"
    ];
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST => "PUT",
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_POSTFIELDS => json_encode($data)
    ]);
    curl_exec($ch);
    curl_close($ch);
    echo "🙅‍♀️ 실시간 채팅 비활성화 완료\n";
}

function getBoundStreamId($accessToken, $broadcastId) {
    $url = "https://www.googleapis.com/youtube/v3/liveBroadcasts?part=contentDetails&id=$broadcastId";
    $headers = ["Authorization: Bearer $accessToken", "Accept: application/json"];
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $headers]);
    $res = curl_exec($ch);
    curl_close($ch);
    $json = json_decode($res, true);
    return $json['items'][0]['contentDetails']['boundStreamId'] ?? null;
}

function waitUntilStreamIsActive($accessToken, $streamId, $timeout = 90) {
    $headers = [
        "Authorization: Bearer $accessToken",
        "Accept: application/json"
    ];
    $url = "https://www.googleapis.com/youtube/v3/liveStreams?part=status&id={$streamId}";
    
    for ($i = 0; $i < $timeout; $i++) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $headers
        ]);
        $res = curl_exec($ch);
        curl_close($ch);
        $json = json_decode($res, true);

        $status = $json['items'][0]['status']['streamStatus'] ?? 'unknown';
        echo "⏳ [{$i}s] streamStatus: {$status}\n";

        if ($status === 'active') {
            echo "📡 RTMP 스트림 활성화됨\n";
            return;
        }

        sleep(1);
    }
    throw new Exception("❌ RTMP 스트림이 제한 시간 내 활성화되지 않음");
}

function startYoutubeBroadcast($accessToken, $broadcastId) {
    $url = "https://www.googleapis.com/youtube/v3/liveBroadcasts/transition?broadcastStatus=live&id={$broadcastId}&part=status";
    $headers = ["Authorization: Bearer $accessToken", "Accept: application/json"];
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_HTTPHEADER => $headers]);
    $response = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($code === 200) {
        echo "✅ YouTube 방송 시작됨\n";
    } else {
        $msg = json_decode($response, true)['error']['message'] ?? '알 수 없는 오류';
        throw new Exception("❌ YouTube 방송 시작 실패: $msg");
    }
}

function identify(Client $client) {
    $client->send(json_encode(['op' => 1, 'd' => ['rpcVersion' => 1]]));
    $client->receive();
}

function getStreamKey($config) {
    $pdo = new PDO("mysql:host={$config['host']};dbname={$config['dbname']};charset={$config['charset']}", $config['user'], $config['pass']);
    $stmt = $pdo->query("SELECT stream_key FROM youtube_stream_info WHERE sno = 1");
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) throw new Exception("❌ stream_key 없음");
    return $row['stream_key'];
}

function setStreamKey(Client $client, $streamKey) {
    $client->send(json_encode([
        'op' => 6,
        'd' => [
            'requestType' => 'SetStreamSettings',
            'requestId' => 'set_stream',
            'requestData' => [
                'streamServiceType' => 'rtmp_custom',
                'streamSettings' => [
                    'server' => 'rtmp://a.rtmp.youtube.com/live2',
                    'key' => $streamKey,
                    'use_auth' => false
                ],
                'save' => true
            ]
        ]
    ]));
    $client->receive();
    echo "✅ OBS 스트림 키 설정 완료".$streamKey."\n";
}

function switchSceneByIndex(Client $client, $index) {
    $client->send(json_encode(['op' => 6, 'd' => ['requestType' => 'GetSceneList', 'requestId' => 'scene_list']]));
    $scenes = json_decode($client->receive(), true)['d']['responseData']['scenes'] ?? [];
    if (!isset($scenes[$index])) throw new Exception("❌ 장면 인덱스 오류");
    $sceneName = $scenes[$index]['sceneName'];
    $client->send(json_encode([
        'op' => 6,
        'd' => [
            'requestType' => 'SetCurrentProgramScene',
            'requestId' => 'switch_scene',
            'requestData' => ['sceneName' => $sceneName]
        ]
    ]));
    $client->receive();
    echo "✅ OBS 장면 전환: $sceneName\n";
}

function startOBSStream(Client $client) {
    $client->send(json_encode(['op' => 6, 'd' => ['requestType' => 'StartStream', 'requestId' => 'start_stream']]));
    $client->receive();
    echo "✅ OBS 방송 시작됨\n";
}

try {
    echo "🚀 자동화 시작\n";

    // 1. 토큰과 클라이언트 시크릿 불러오기
    $clientSecrets = loadClientSecrets($CLIENT_SECRET_FILE);
    $accessToken = getValidAccessToken($TOKEN_FILE, $clientSecrets);

    // 2. YouTube 방송 생성 및 스트림 ID 조회
    $broadcastId = createLiveBroadcast($accessToken);            // ✅ 한 번만 생성
    $streamId = createLiveStream($accessToken);
    bindBroadcastToStream($accessToken, $broadcastId, $streamId);

    echo "📡 방송 ID : $broadcastId\n";
    echo "🎥 스트림 ID : $streamId\n";

    // 3. OBS WebSocket 연결 및 스트림 키 설정
    $client = new Client($OBS_WS_URI);
    $client->receive();
    identify($client);
  setStreamKey($client, getStreamKey($DB_CONFIG));

    // 4. OBS 방송 시작
    startOBSStream($client);

    // 5. RTMP 스트림 활성화 대기
   // waitUntilStreamIsActive($accessToken, $streamId, 180);
   //  sleep(90);

    // 6. YouTube 방송 시작
    startYoutubeBroadcast($accessToken, $broadcastId);

    // 7. 장면 전환 (마지막)
    switchSceneByIndex($client, 1);

    // 8. OBS WebSocket 종료
    $client->close();

    echo "🎉 전체 자동화 완료\n";
} catch (Exception $e) {
    echo "❌ 오류 발생: " . $e->getMessage() . "\n";
}

