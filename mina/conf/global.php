<?php
#mina/conf/global.php

// 로그인여부 확인
require $_SERVER['DOCUMENT_ROOT'].'/conf/checklogin.php'; 

// 현재 파일(global.php)의 절대경로 → d:/htdocs/ch1/conf
$currentDir = __DIR__;

// 상위 폴더 경로 → d:/htdocs/ch1
$parentDir = dirname($currentDir); //D:/ htdocs/ch1

// 상위 폴더 이름만 추출 → ch1
$serviceName = basename($parentDir); //CH1


/* ==== 유튜브 채널 ID  ====*/
// $CHANNEL_ID = 'UCbH2cucDwppNmcf7aa_uS6g';    // minabury@gmail.com 인증시 채널ID
//$CHANNEL_ID_DESC= "minabury@gmail.com 인증 채널ID";
$CHANNEL_ID = 'UC-uZtMPSZYAIoXEJMDv6KjA';    // inhappy9191@gmail.com  인증시 채널ID
$CHANNEL_ID_DESC= "inhappy9191@gmail.com 인증 채널ID";

/* ==== 구글 API 인증센터 URL  ====*/
$GOOGLE_API_SITE = "https://console.cloud.google.com/apis/credentials?project=minabury";

$MAX_DURATION_SEC   = 600; // 10분 = 600초
$MAX_DURATION_MIN = $MAX_DURATION_SEC / 60;

/* ====== 환경 설정 ====== */
$WORK_DIR = "d:/work/mina";
$WORK_DIR = "d:/work/".$serviceName."/";
$PY_DIR = "C:\Users\Administrator\AppData\Local\Programs\Python\Python313\python";
$PYTHON_BIN = "c:/Users/Administrator/AppData/Local/Programs/Python/Python313/python.exe";          // 환경에 맞게: 'python', 'py -3', 절대경로 등

$LOG_FILE   = $WORK_DIR . "/log/log.txt";
$CLIENT_SECRET = $WORK_DIR . "/client_secret.json"; // Python 변환에 필요
$TOKEN_JSON = $WORK_DIR . "/token.json";            // PHP가 저장
$ACCESS_JSON= $WORK_DIR . "/access_token.json";     // Python 변환 스크립트의 입력
$TOKEN_PICKLE = $WORK_DIR . "/token.pickle";          // Python 변환 결과
$CONVERT_PYTHON_SCRIPT  = $WORK_DIR . "/convert_token_python.py"; // Python 변환 스크립트 

register_shutdown_function(function() {
    $files = get_included_files();
    
    // vendor 경로 제외
    $filtered = array_filter($files, function($f) {
        return strpos($f, DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR) === false;
    });

    $log = "=== INCLUDED FILES ===\n" . implode("\n", $filtered) . "\n\n";
    file_put_contents("d:/work/mina/log/php_useing.log", $log, FILE_APPEND);
});

// ✅ Do NOT call this again with empty arguments
// register_shutdown_function(); // ❌ REMOVE THIS

//register_shutdown_function();
?>