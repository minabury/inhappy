<?php
define('__XE__', true);
require_once __DIR__ . '/../../config/config.inc.php';

$oContext = Context::getInstance();
$oContext->init();

header('Content-Type: application/json; charset=UTF-8');

$logged_info = Context::get('logged_info');
$member_srl = (int)($logged_info->member_srl ?? 0);
$is_admin = (($logged_info->is_admin ?? 'N') === 'Y');

if ($member_srl <= 0) {
    http_response_code(403);
    echo json_encode(['ok'=>false,'msg'=>'로그인이 필요합니다.'], JSON_UNESCAPED_UNICODE);
    exit;
}

include_once __DIR__ . '/dbconnect.php';
if (!isset($dbconn) || !($dbconn instanceof mysqli)) {
    http_response_code(500);
    echo json_encode(['ok'=>false,'msg'=>'DB 연결 실패'], JSON_UNESCAPED_UNICODE);
    exit;
}

function out($ok, $msg='') {
    echo json_encode(['ok'=>$ok, 'msg'=>$msg], JSON_UNESCAPED_UNICODE);
    exit;
}

$mode = $_POST['mode'] ?? '';

if ($mode === 'add') {
    $date = (string)($_POST['date'] ?? '');
    $title = trim((string)($_POST['title'] ?? ''));
    $content = (string)($_POST['content'] ?? '');
    $writer = (string)($logged_info->user_name ?? '');

    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) out(false, '날짜 형식 오류');
    if ($title === '') out(false, '제목을 입력하세요');

    $stmt = mysqli_prepare($dbconn,
        "INSERT INTO tbl_events (title, content, start, writer, writer_member_srl)
         VALUES (?, ?, ?, ?, ?)"
    );
    if (!$stmt) out(false, 'DB prepare 실패');

    mysqli_stmt_bind_param($stmt, "ssssi", $title, $content, $date, $writer, $member_srl);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) out(false, '저장 실패');
    out(true, '');
}

if ($mode === 'update' || $mode === 'delete') {
    $id = (int)($_POST['id'] ?? 0);
    if ($id <= 0) out(false, 'ID 오류');

    // 작성자 확인
    $stmt = mysqli_prepare($dbconn, "SELECT writer_member_srl FROM tbl_events WHERE id=?");
    if (!$stmt) out(false, 'DB prepare 실패');
    mysqli_stmt_bind_param($stmt, "i", $id);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    $row = $res ? mysqli_fetch_assoc($res) : null;
    mysqli_stmt_close($stmt);

    if (!$row) out(false, '데이터 없음');

    $writer_member_srl = (int)($row['writer_member_srl'] ?? 0);

    // ✅ 관리자 OR 작성자만
    if (!$is_admin && ($writer_member_srl <= 0 || $writer_member_srl !== $member_srl)) {
        http_response_code(403);
        out(false, '권한 없음');
    }

    if ($mode === 'update') {
        $title = trim((string)($_POST['title'] ?? ''));
        $content = (string)($_POST['content'] ?? '');
        if ($title === '') out(false, '제목을 입력하세요');

        $stmt = mysqli_prepare($dbconn, "UPDATE tbl_events SET title=?, content=? WHERE id=?");
        if (!$stmt) out(false, 'DB prepare 실패');
        mysqli_stmt_bind_param($stmt, "ssi", $title, $content, $id);
        $ok = mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        if (!$ok) out(false, '수정 실패');
        out(true, '');
    }

    if ($mode === 'delete') {
        $stmt = mysqli_prepare($dbconn, "DELETE FROM tbl_events WHERE id=?");
        if (!$stmt) out(false, 'DB prepare 실패');
        mysqli_stmt_bind_param($stmt, "i", $id);
        $ok = mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        if (!$ok) out(false, '삭제 실패');
        out(true, '');
    }
}

out(false, '잘못된 요청');