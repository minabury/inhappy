<?php
include_once("./conf/global.php");
?>
<style>
 @import url('./css/style.css');
body {
			color:#009;
}
</style>
<?php
// ② 파이썬 프로세스에 UTF-8 강제
putenv('PYTHONIOENCODING=UTF-8');
putenv('PYTHONUTF8=1');

//$file = 'd:\work\mina\token.json';
//if (file_exists($file)) {
//    unlink($file); 
//	$seconds = "5";
//    sleep($seconds)	;
//}
//$script = "D:/work/mina/token_reauth.py";
// 백그라운드 실행 (윈도우)
//pclose(popen("start /B $PY_DIR $script", "r"));

// 실행
//$output = shell_exec("$PY_DIR $script 2>&1");

// 출력 결과 확인
echo $output;
?>
<font style="font-weight:400;font-size:14px;">
"<br>/work/mina/token_check.py</br>
</font>
<?php
require_once("token-check.php");
?>

<font style="font-weight:400;font-size:14px;">
<br>/htdocs/mina/token-reauth.php</font>
