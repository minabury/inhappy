<?php

define("PHP_SELF", $_SERVER['PHP_SELF']);
error_reporting(error_reporting() & ~E_NOTICE);

define('__XE__',   TRUE);
require 'd:/htdocs/config/config.inc.php';
$oContext = Context::getInstance();
$oContext->init();
$logged_info = Context::get('logged_info'); 
$id = $logged_info->user_id;
$is_admin = $logged_info->is_admin;
$user_name = $logged_info->user_name;
$nick_name = $logged_info->nick_name;
$member_srl = $logged_info->member_srl;
$logged_info->group_list;

include_once 'dbconnect.php';
		
if($is_admin == "Y") {
	$cal_admin = "Y";
} else{
	
	//관리그룹(1)/교역자(12943)/방송홍보사역(12956) 	
	$stmt = mysqli_prepare($dbconn, "SELECT COUNT(group_srl) cnt FROM xe_member_group_member WHERE member_srl = ? AND group_srl IN ('1','12943','12956')");
	mysqli_stmt_bind_param($stmt, "i", $member_srl);
	mysqli_stmt_execute($stmt);
	$result = mysqli_stmt_get_result($stmt);
	$Row = mysqli_fetch_object($result);
	$cnt = $Row->cnt;
	if ($cnt > 0) {
	    $cal_admin = "Y";
	}

}

//$cal_admin = "";
/////////////////////////////
// 권한 체크
/////////////////////////////
if(!empty($cal_admin) and $cal_admin == "Y") {

	if (
	    !empty($_POST['title']) &&
	    !empty($_POST['year']) &&
	    !empty($_POST['month']) &&
	    !empty($_POST['day'])
	) {
	    // 필터링 및 유효성 검증
	    $title = trim($_POST['title']);
	    $content = isset($_POST['content']) ? trim($_POST['content']) : '';
	    $writer = isset($_POST['writer']) ? trim($_POST['writer']) : '';
	    $year = (int)$_POST['year'];
	    $month = (int)$_POST['month'];
	    $day = (int)$_POST['day'];

	    if (!checkdate($month, $day, $year)) {
	        echo -2; // 잘못된 날짜
	        exit;
	    }

	    $start = $end = date("Y-m-d", mktime(0, 0, 0, $month, $day, $year));
	
	
	    // prepared statement 사용
	    $stmt = $dbconn->prepare("INSERT INTO tbl_events (title, content, start, end, writer) VALUES (?, ?, ?, ?, ?)");
	    $stmt->bind_param("sssss", $title, $content, $start, $end, $writer);
	
	    if ($stmt->execute()) {
	        echo json_encode(['success' => true]);
	    } else {
	        echo json_encode(['success' => false, 'error' => $stmt->error]);
	    }

	    $stmt->close();
	    $dbconn->close();
	} else {
	    echo -1; // 필수 값 누락
	}
} else{ 
		///////////////////////////// // 권한 체크 끝 /////////////////////////////
      echo json_encode(['success' => false, 'error' => 'Not permition']);
} 

?>

<?php
/*
if(!empty($_POST['title']) && !empty($_POST['year']) && !empty($_POST['month']) && !empty($_POST['day'])){
	extract($_POST);
	$start = date("Y-m-d", mktime(0, 0, 0, $month, $day, $year));
	$end = date("Y-m-d", mktime(0, 0, 0, $month, $day, $year));

	include_once 'dbconnect.php'; // DB 연결
	$sql = "INSERT INTO tbl_events (title,content, start,end, writer) VALUES ('".$title."','".$content."','".$start."','".$end ."','".$writer ."')";
	$result = mysqli_query($dbconn, $sql);
	if($result){
		echo 1;
	} else {
		echo 0;
	}
} else {
	echo -1;
}
*/
?>



