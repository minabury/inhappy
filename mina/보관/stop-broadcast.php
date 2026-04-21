<?php
include_once("./conf/global.php");
?>
<?php
require 'vendor/autoload.php';

use WebSocket\Client;
use PDO;

$OBS_WS_URI = "ws://localhost:4455";
$DB_CONFIG = [
    'host' => 'localhost',
    'dbname' => 'xmcs',
    'user' => 'root',
    'pass' => '!kbsi1234',
    'charset' => 'utf8mb4'
];

// ✅ DB에서 스트림 키 가져오기
function getStreamKeyFromDB($config) {
    $dsn = "mysql:host={$config['host']};dbname={$config['dbname']};charset={$config['charset']}";
    $pdo = new PDO($dsn, $config['user'], $config['pass']);
    $stmt = $pdo->query("SELECT stream_key FROM youtube_stream_info WHERE sno = 1");
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        throw new Exception("❌ stream_key가 DB에 없습니다.");
    }
    return $row['stream_key'];
}

// ✅ identify 메시지 전송
function identify(Client $client) {
    $client->send(json_encode([
        'op' => 1,
        'd' => ['rpcVersion' => 1]
    ]));
    $client->receive();
}

// ✅ 스트림 키 설정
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
    echo "✅ 스트림 키 설정 완료\n";
}

// ✅ 방송 중이면 중단
function stopStreamIfActive(Client $client) {
    $client->send(json_encode([
        'op' => 6,
        'd' => [
            'requestType' => 'GetStreamStatus',
            'requestId' => 'status'
        ]
    ]));
    $resp = json_decode($client->receive(), true);
    $isStreaming = $resp['d']['responseData']['outputActive'] ?? false;

    if ($isStreaming) {
        $client->send(json_encode([
            'op' => 6,
            'd' => [
                'requestType' => 'StopStream',
                'requestId' => 'stop'
            ]
        ]));
        $client->receive();
        echo "🛑 방송 중단 완료\n";
    } else {
        echo "ℹ️ 방송 중이 아닙니다\n";
    }
}

// ✅ 장면 목록 가져오기
function getSceneList(Client $client) {
    $client->send(json_encode([
        'op' => 6,
        'd' => [
            'requestType' => 'GetSceneList',
            'requestId' => 'scene_list'
        ]
    ]));
    $resp = json_decode($client->receive(), true);
    return $resp['d']['responseData']['scenes'] ?? [];
}

// ✅ 장면 인덱스로 전환
function switchSceneByIndex(Client $client, $index) {
    $scenes = getSceneList($client);
    if (!isset($scenes[$index])) {
        throw new Exception("❌ 해당 인덱스의 장면이 없습니다.");
    }
    $sceneName = $scenes[$index]['sceneName'];

    $client->send(json_encode([
        'op' => 6,
        'd' => [
            'requestType' => 'SetCurrentProgramScene',
            'requestId' => 'switch_scene',
            'requestData' => [
                'sceneName' => $sceneName
            ]
        ]
    ]));
    $client->receive();
    echo "✅ 장면 전환 완료: $sceneName\n";
}

// ✅ 메인 실행
try {
    $streamKey = getStreamKeyFromDB($DB_CONFIG);
    $client = new Client($OBS_WS_URI);

    $client->receive(); // hello 메시지 수신
    identify($client);
    setStreamKey($client, $streamKey);
    stopStreamIfActive($client);
    switchSceneByIndex($client, 0); // 0번 장면으로 전환

    $client->close();
} catch (Exception $e) {
    echo "❌ 오류: " . $e->getMessage() . "\n";
}
