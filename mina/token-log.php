<?php
# https://www.inhappy.org:9443/mina/token-log.php

include_once("./conf/global.php");

// 화면 출력
header('Content-Type: text/html; charset=utf-8');

$filename = $WORK_DIR . "log/log.txt";

/** ✅ N분 단위 블럭(예: 5분) */
define('BLOCK_MINUTES', 5);

/**
 * 라인에서 datetime 문자열(표시용) 추출
 * 지원:
 * [2025-11-22 16:39:25] ...
 * [2025.11.22 16:39:25] ...
 * 2025-11-22 16:39:25 ...
 * 2025.11.22 16:39:25 ...
 */
function extract_dt_string($line){
    if (preg_match('/(\d{4})[.\-](\d{2})[.\-](\d{2})\s+(\d{2}:\d{2}:\d{2})/', $line, $m)) {
        return sprintf('%04d-%02d-%02d %s', $m[1], $m[2], $m[3], $m[4]);
    }
    return '';
}

/** ✅ 라인에서 HH:MM:SS 추출 */
function extract_hms_from_line($line){
    // 1) 이미 [HH:MM:SS] 로 시작하면 그대로 사용
    if (preg_match('/^\[(\d{2}:\d{2}:\d{2})\]\s*/', $line, $m)) {
        return $m[1];
    }
    // 2) [YYYY.. HH:MM:SS] 또는 "YYYY.. HH:MM:SS" 에서 추출
    if (preg_match('/\d{4}[.\-]\d{2}[.\-]\d{2}\s+(\d{2}:\d{2}:\d{2})/', $line, $m)) {
        return $m[1];
    }
    return '';
}

/** ✅ N분 단위 timestamp(블럭 구분용) */
function extract_ts_block($line){
    $dt = extract_dt_string($line);
    if ($dt === '') return 0;

    $ts = strtotime($dt);
    if ($ts === false) return 0;

    $blockSeconds = BLOCK_MINUTES * 60;
    return (int)(floor($ts / $blockSeconds) * $blockSeconds);
}

/**
 * 본문 출력용: 라인 맨 앞의 "[YYYY.MM.DD HH:MM:SS]" 또는 "[YYYY-MM-DD HH:MM:SS]" 제거
 */
function strip_leading_datetime_brackets($line){
    return preg_replace('/^\[\d{4}[.\-]\d{2}[.\-]\d{2}\s+\d{2}:\d{2}:\d{2}\]\s*/', '', $line);
}

/** ✅ 헤더 표시용: "01월 23일 15시 10분 ~ 15시 15분" */
function format_block_header_range($block_ts){
    if ($block_ts <= 0) return date('m월 d일 H시 i분');

    $start = $block_ts;
    $end   = $block_ts + (BLOCK_MINUTES * 60);

    $start_txt = date('m월 d일 H시 i분', $start);
    $end_txt   = date('H시 i분', $end);

    return $start_txt . ' ~ ' . $end_txt;
}

?>
<link rel="stylesheet" href="https://fonts.googleapis.com/earlyaccess/nanumgothic.css">
<link rel="stylesheet" href="https://fonts.googleapis.com/earlyaccess/hanna.css">

<style>
.hanna { font-family: 'hanna'; }
.nanum { font-family: 'Nanum Barun Gothic', 'Nanum Gothic', sans-serif; }

.log-container{
    max-width: 1200px;
    margin: 0 auto;
    padding: 12px 10px 10px;
    height: 950vh;
    overflow-y: auto;
    overflow-x: auto;
    box-sizing: border-box;
    background: #f3f3f3;
}

.log-card{
    background: #fff;
    border: 1px solid #e1e1e1;
    border-radius: 14px;
    padding: 16px 18px;
    margin: 12px 6px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.08);
}

.log-card-header{
    font-size: 14px;
    font-weight: 800;
    color: #111;
    margin-bottom: 10px;
    display: flex;
    align-items: center;
    gap: 5px;
}

.log-dot{
    width: 10px;
    height: 10px;
    background: #000;
    border-radius: 50%;
    display: inline-block;
    flex: 0 0 auto;
}

.log-card-body{
    font-size: 13px;
    font-weight: 700;
    color: #000;
    line-height: 1.2;
    white-space: pre;
    overflow-x: auto;
}

.log-file-title{
    font-size:10px;
    font-weight:400;
    padding: 6px 8px;
    color:#003;
}
</style>

<div class="log-container nanum">
<?php
//echo "<div class='log-file-title'><strong>{$filename}</strong></div><hr>";

if (!file_exists($filename)) {
    echo "Log 파일이 없습니다.";
    echo "</div>";
    exit;
}

$lines = file($filename, FILE_IGNORE_NEW_LINES);
$count = count($lines);

/* =========================
 * 실행 단위(N분 단위 시각)별 블럭 생성
 * ========================= */
$blocks = [];
$current = [];
$current_ts = 0;

for ($i=0; $i<$count; $i++) {
    $line = $lines[$i];

    // (옵션) <br>로 시작하는 특수 라인은 다음줄과 병합하여 단일 라인으로 처리
    if (strpos($line, '<br>') === 0) {
        $dateText = substr($line, 4);
        $nextLine = $lines[$i + 1] ?? '';
        $line = $dateText . ' ' . $nextLine;
        $i++;
    }

    // 블럭 경계선은 강제 분리(출력에는 포함하지 않음)
    if (trim($line) === '==============================') {
        if (!empty($current)) {
            $blocks[] = ['ts' => $current_ts, 'lines' => $current];
            $current = [];
            $current_ts = 0;
        }
        continue;
    }

    $ts = extract_ts_block($line);

    if (empty($current)) {
        $current[] = $line;
        $current_ts = $ts;
        continue;
    }

    if ($current_ts > 0 && $ts > 0 && $ts != $current_ts) {
        $blocks[] = ['ts' => $current_ts, 'lines' => $current];
        $current = [$line];
        $current_ts = $ts;
        continue;
    }

    if ($current_ts == 0 && $ts > 0) {
        $current_ts = $ts;
    }

    $current[] = $line;
}

if (!empty($current)) $blocks[] = ['ts' => $current_ts, 'lines' => $current];

$blocks = array_reverse($blocks);

/* =========================
 * 카드 출력
 * ========================= */
foreach ($blocks as $b) {
    $block_ts = $b['ts'];
    $block = $b['lines'];

    $header_dt = format_block_header_range($block_ts);

    // ✅ 본문: 각 줄마다 자기 시각(HH:MM:SS) 붙이고, 원래 날짜시각은 제거
    $body_lines = [];
    foreach ($block as $ln) {
        $hms = extract_hms_from_line($ln);               // 이 줄의 시각
        $ln2 = strip_leading_datetime_brackets($ln);     // 날짜시각 제거

        if ($hms !== '') {
            $ln2 = "[{$hms}] " . $ln2;
        }

        $body_lines[] = $ln2;
    }

    $body = implode("\n", $body_lines);
    $body_safe = htmlspecialchars($body, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

    echo "<div class='log-card'>";
    echo "  <div class='log-card-header'><span class='log-dot'></span>{$header_dt}</div>";
    echo "  <div class='log-card-body'>{$body_safe}</div>";
    echo "</div>";
}

echo "</div>";
?>
</div>
