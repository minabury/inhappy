<?php
include_once("./conf/global.php");
?>
<html lang="ko">
<meta charset="euc_kr">
<style>
@CHARSET "UTF-8"; 
<link rel="stylesheet" href="fonts.googleapis.com/earlyaccess/nanumgothic.css">
<link rel="stylesheet" href="https://fonts.googleapis.com/earlyaccess/hanna.css">
.hanna { font-family: 'hanna'; } 
.nanum { font-family: 'Nanum Barun Gothic'; } 

.pre-like {
	font-family: 'Nanum Barun Gothic';
    margin: 10 10 10 10;
	max-width: 1000px;
	min-width: 100px;			
	box-sizing: border-box;
	margin:  auto;
	font-size: 20px;
	font-weight:900;
	color: #005;
     /*pre-wrap : 줄바꿈과 공백 유지 */
	white-space: pre-line;  /* 줄바꿈 유지 + 공백 축소 */
    /*font-family: monospace;  고정폭 폰트 사용 */
}
</style>
<div class="pre-like">
<?php
echo "<font style='font-weight:400;font-size:12px;'>d:/work/mina/obs_precheck.py";
echo "<br>".$PY_DIR;
echo "</font><hr>";

$output = //shell_exec("C:\Users\Administrator\AppData\Local\Programs\Python\Python313\python d:/work/mina/obs_precheck.py  2>&1");
shell_exec($PY_DIR." d:/work/mina/obs_precheck.py  2>&1");
//echo mb_convert_encoding($output, "UTF-8", "CP949");
echo $output;
?>
</div>
<script>
parent.hideLoading();
</script>



