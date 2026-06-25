<?php
##########################
# start-youtube-obs-kids.py.php
##########################

include_once("./conf/global.php");

// 화면 출력 설정
header('Content-Type: text/html; charset=utf-8');
echo "<style>
body{
  font-family:Consolas,monospace;
  font-size:14px;
  background:#111;
  color:#eee;
  margin:8px;
}
</style>\n";
echo "<pre>";

$PYTHON = $PYTHON_BIN;
$SCRIPT = 'd:/work/mina/start-youtube-obs-kids.py';

$cmd = escapeshellcmd($PYTHON) . ' ' . escapeshellarg($SCRIPT);

echo "[INFO] start-youtube-obs-kids.py 실행 시작\n";
echo "[CMD ] {$cmd}\n\n";

$descriptorspec = [
    0 => ['pipe', 'r'], // STDIN
    1 => ['pipe', 'w'], // STDOUT
    2 => ['pipe', 'w'], // STDERR
];

$cwd = dirname($SCRIPT);
$process = @proc_open($cmd, $descriptorspec, $pipes, $cwd, null);

if (!is_resource($process)) {
    echo "[ERROR] 프로세스 실행 실패: {$cmd}\n";
    echo "</pre>";
    exit;
}

fclose($pipes[0]); // STDIN 미사용

stream_set_blocking($pipes[1], false);
stream_set_blocking($pipes[2], false);

while (true) {
    $out = stream_get_contents($pipes[1]);
    $err = stream_get_contents($pipes[2]);

    if ($out !== false && $out !== '') {
        echo htmlspecialchars($out, ENT_QUOTES, 'UTF-8');
    }
    if ($err !== false && $err !== '') {
        echo htmlspecialchars($err, ENT_QUOTES, 'UTF-8');
    }

    @ob_flush();
    @flush();

    $status = proc_get_status($process);
    if (!$status['running']) break;

    usleep(100000); // 0.2초
}

fclose($pipes[1]);
fclose($pipes[2]);
$exitCode = proc_close($process);

echo "\n[INFO] start-youtube-obs-kids.py 종료, 코드={$exitCode}\n";
echo "</pre>";
