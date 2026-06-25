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

$script = "d:/work/mina/stop-youtube-obs.bat";
// 백그라운드 실행 (윈도우)
//pclose(popen("start /B $PY_DIR $script", "r"));

// 실행
//$output = shell_exec("$PY_DIR $script 2>&1");
$output = shell_exec($script);

// 출력 결과 확인
echo "<pre>$output</pre>";
?>

