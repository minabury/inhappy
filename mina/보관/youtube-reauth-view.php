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

// 토큰 재성을 위한 토큰삭제 
$output = shell_exec("del D:/work/mina/token.json");

$script = "D:/work/mina/token_check.py";

// 실행
$output = shell_exec("$PY_DIR $script 2>&1");

// 출력 결과 확인
echo $output;
?>
<font style="font-weight:400;font-size:14px;">
"<br>/work/mina/token_check.py</br>
</font>
<?php
require_once("token-check.php");
?><font style="font-weight:400;font-size:14px;">
<br>/htdocs/mina/token-check.php</font>
