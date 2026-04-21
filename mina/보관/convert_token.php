<?php
include_once("./conf/global.php");
?>
<?php
// 입력: 원본 응답 파일
$inputFile = __DIR__ . '/token.json';
$outputFile = __DIR__ . '/access_token.json';

// 파일 로드
if (!file_exists($inputFile)) {
    exit("❌ 원본 토큰 파일이 존재하지 않습니다: $inputFile\n");
}

$raw = json_decode(file_get_contents($inputFile), true);
if (!isset($raw['access_token'], $raw['refresh_token'], $raw['expires_in'], $raw['created'])) {
    exit("❌ 필수 항목 누락 (access_token, refresh_token, expires_in, created)\n");
}

// 변환
$converted = [
    'access_token'  => $raw['access_token'],
    'refresh_token' => $raw['refresh_token'],
    'expires_at'    => $raw['created'] + $raw['expires_in']
];

// 저장
file_put_contents($outputFile, json_encode($converted, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
echo "✅ 변환 완료 → token.json 생성됨\n";