<?php
# https://www.inhappy.org:9443/mina/token-check-view.php
include_once("./conf/global.php");
?>
<?php
// ② 파이썬 프로세스에 UTF-8 강제
putenv('PYTHONIOENCODING=UTF-8');
putenv('PYTHONUTF8=1');

########################
// PHP 용 토큰 체크
require_once("token-check.php");
########################

########################
// 파이썬용 토큰 체크
$script = "D:/work/mina/token_check.py";
// 실행
$output = shell_exec("$PY_DIR $script 2>&1");

// 출력 결과 확인
echo $output;
########################
?>


