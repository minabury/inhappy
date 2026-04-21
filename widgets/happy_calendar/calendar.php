<?php
define("PHP_SELF", $_SERVER['PHP_SELF']);

// 라이믹스 코어 초기화 및 세션 정보 로드
define('__XE__', TRUE);
require 'd:/htdocs/config/config.inc.php';

$oContext = Context::getInstance();
$oContext->init();

// 로그인 정보 안전하게 가져오기 (PHP 8.3 Nullsafe 대응)
$logged_info = Context::get('logged_info'); 
$user_name = $logged_info->user_name ?? '손님';
$member_srl = $logged_info->member_srl ?? 0;
$is_admin = $logged_info->is_admin ?? 'N';
$group_list = (array)($logged_info->group_list ?? []); // PHP 8.3 count 대응 캐스팅

include_once 'dbconnect.php'; // mysqli $dbconn 연결 파일

// 1. 관리 권한 체크 로직 최적화
$cal_admin = ($is_admin === "Y") ? "Y" : "N";

if ($cal_admin !== "Y" && $member_srl > 0) {
    // 특정 그룹(꿈꾸는목장 등) 권한 확인 (Prepared Statement)
    $stmt = mysqli_prepare($dbconn, "SELECT COUNT(group_srl) as cnt FROM xe_member_group_member WHERE member_srl = ? AND group_srl IN ('1','12943','12956')");
    mysqli_stmt_bind_param($stmt, "i", $member_srl);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $Row = mysqli_fetch_object($result);
    if (($Row->cnt ?? 0) > 0) {
        $cal_admin = "Y";
    }
    mysqli_stmt_close($stmt);
}

// 2. 날짜 설정 및 범위 검증
$thisyear = date('Y'); 
$thismonth = date('n'); 

$year = (isset($_GET['year']) && is_numeric($_GET['year'])) ? intval($_GET['year']) : $thisyear;
$month = (isset($_GET['month']) && is_numeric($_GET['month'])) ? intval($_GET['month']) : $thismonth;

// 연도 자동 보정 (1월 이전 또는 12월 이후 이동 처리)
if ($month < 1) { $month = 12; $year--; }
if ($month > 12) { $month = 1; $year++; }
if ($year < 2000 || $year > 2100) die("날짜 범위가 허용되지 않습니다.");

// 쿼리 범위를 위한 시작/종료일 계산
$start_date = date("Y-m-01", mktime(0, 0, 0, $month, 1, $year));
$end_date = date("Y-m-t", mktime(0, 0, 0, $month, 1, $year));

// 3. 일정 로드 (PHP 8.3 최적화 쿼리)
$schedule = [];
$stmt = mysqli_prepare($dbconn, "SELECT id, title, content, start, writer FROM tbl_events WHERE start BETWEEN ? AND ? ORDER BY start ASC");
mysqli_stmt_bind_param($stmt, "ss", $start_date, $end_date);
mysqli_stmt_execute($stmt);
$res_sch = mysqli_stmt_get_result($stmt);
while ($R = mysqli_fetch_assoc($res_sch)) {
    $schedule[] = [
        0 => date("m-d", strtotime($R['start'])), 
        1 => $R['title'], 
        2 => $R['content'], 
        3 => $R['writer']
    ];
}
mysqli_stmt_close($stmt);
?>

<!DOCTYPE html>
<html lang="ko">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>일정관리 - 행복한교회</title>
    <script src="https://ajax.googleapis.com/ajax/libs/jquery/3.6.0/jquery.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <style>
        .calendar-table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        .calendar-table th, .calendar-table td { border: 1px solid #ddd; padding: 10px; }
        .cal_cell { height: 120px; vertical-align: top; }
        .cal_cell:hover { background-color: #f9f9f9; }
        .day-num { font-weight: bold; font-size: 1.1em; }
        .sun { color: red; } .sat { color: blue; }
        .add-btn { float: right; cursor: pointer; display: none; }
        .cal_cell:hover .add-btn { display: inline; }
        .event-item { font-size: 12px; background: #e3f2fd; margin-top: 3px; padding: 2px 5px; border-radius: 3px; cursor: pointer; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    </style>
</head>
<body>

<div style="padding: 20px;">
    <div style="text-align:center; margin-bottom: 20px;">
        <a href="<?=PHP_SELF?>?year=<?=$year?>&month=<?=$month-1?>">◀ 이전달</a>
        <span style="font-size: 24px; font-weight: bold; margin: 0 30px;"><?=$year?>년 <?=$month?>월</span>
        <a href="<?=PHP_SELF?>?year=<?=$year?>&month=<?=$month+1?>">다음달 ▶</a>
    </div>

    <table class="calendar-table">
        <thead>
            <tr bgcolor="#f4f4f4">
                <th class="sun">일</th><th>월</th><th>화</th><th>수</th><th>목</th><th>금</th><th class="sat">토</th>
            </tr>
        </thead>
        <tbody>
            <tr>
            <?php
            $first_day_info = mktime(0, 0, 0, $month, 1, $year);
            $last_day = date('t', $first_day_info);
            $start_weekday = date('w', $first_day_info);

            // 1. 시작 공백
            for($i=0; $i<$start_weekday; $i++) echo "<td></td>";

            // 2. 날짜 루프
            for($date=1; $date<=$last_day; $date++) {
                $curr_weekday = ($start_weekday + $date - 1) % 7;
                $class = ($curr_weekday == 0) ? "sun" : (($curr_weekday == 6) ? "sat" : "");
                $pad_date = sprintf("%04d-%02d-%02d", $year, $month, $date);
                $mm_dd = sprintf("%02d-%02d", $month, $date);

                echo "<td class='cal_cell' id='cell_$date'>";
                echo "<span class='day-num $class'>$date</span>";

                if($cal_admin == "Y") {
                    echo "<span class='add-btn' onclick='addEvent(\"$pad_date\")'>[+]</span>";
                }

                // 일정 출력 (PHP 8.3 호환 루프)
                foreach((array)$schedule as $sch) {
                    if($sch[0] == $mm_dd) {
                        $title = htmlspecialchars($sch[1]);
                        $content = htmlspecialchars($sch[2]);
                        echo "<div class='event-item' onclick='viewEvent(\"$title\", \"$content\")'>• $title</div>";
                    }
                }

                echo "</td>";

                if($curr_weekday == 6 && $date != $last_day) echo "</tr><tr>";
            }

            // 3. 종료 공백
            if($curr_weekday < 6) {
                for($i=$curr_weekday; $i<6; $i++) echo "<td></td>";
            }
            ?>
            </tr>
        </tbody>
    </table>
</div>

<script>
function addEvent(date) {
    Swal.fire({
        title: date + ' 일정 추가',
        html: `<input id="swal-title" class="swal2-input" placeholder="제목">
               <textarea id="swal-content" class="swal2-textarea" placeholder="내용"></textarea>`,
        confirmButtonText: '저장',
        showCancelButton: true,
        preConfirm: () => {
            const title = document.getElementById('swal-title').value;
            if (!title) { Swal.showValidationMessage('제목을 입력하세요'); }
            return { title: title, content: document.getElementById('swal-content').value }
        }
    }).then((result) => {
        if (result.isConfirmed) {
            $.post('add-event.php', {
                date: date,
                title: result.value.title,
                content: result.value.content,
                writer: '<?=$user_name?>'
            }, function() { location.reload(); });
        }
    });
}

function viewEvent(title, content) {
    Swal.fire({ title: title, html: content.replace(/\n/g, '<br>'), icon: 'info' });
}
</script>
</body>
</html>