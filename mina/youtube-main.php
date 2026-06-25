<font size=6><strong>

<?php
include_once("./conf/global.php");

$dir = dirname(__FILE__);
$ray = explode('\\', $dir);
$idx = count($ray) - 1;
echo strtoupper($ray[$idx]);

?>
</font>
</br></br>
<font size=3>
<hr><a href="https://console.cloud.google.com/apis/api/youtube.googleapis.com/quotas?project=minabury" target="_blank">사용중인 API 및 서비스</a>
<hr><a href="https://console.cloud.google.com/apis/credentials?project=minabury" target="_blank">사용자 인증정보</a>
<hr>
<hr><a href="https://www.youtube.com/inhappy91/live" target="_blank">유튜브 실시간방송 채널[1]</a>
<hr>
<hr><a href="https://www.youtube.com/@inhappy-tv/live" target="_blank">유튜브 실시간방송 채널[2]</a>
<hr>
<hr><a href="./chat_guard_monitor.php">실시간채팅 모니터링</a>
<hr>
<hr><a href="./token-log.php">로그조회</a>
<hr>
<hr><a href="./delete-upcoming.php">예정영상 삭제</a>
<hr>
<hr><a href="./youtube-obs-view.php">OBS작동 체크</a>
<hr>
d:/work/mina 폴더의 파이썬 소스들 토큰인증 쿼터 사용 최소화 처리</br>
</font>