<?php
// D:\htdocs\mina\chat_guard_monitor.php
// - 10초마다 d:\work\mina\log\chat_guard_status.json을 읽어 표시
// - http://localhost/mina/chat_guard_monitor.php

declare(strict_types=1);

$statusFile = 'D:/work/mina/log/chat_guard_status.json';

if (isset($_GET['json'])) {
    header('Content-Type: application/json; charset=utf-8');
    if (!file_exists($statusFile)) {
        http_response_code(404);
        echo json_encode(['error' => 'status file not found', 'path' => $statusFile], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        exit;
    }
    $raw = file_get_contents($statusFile);
    if ($raw === false || trim($raw) === '') {
        http_response_code(500);
        echo json_encode(['error' => 'failed to read status file'], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        exit;
    }
    echo $raw;
    exit;
}

?>
<!doctype html>
<html lang="ko">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Chat Guard Monitor</title>
  <style>
    body { font-family: system-ui, -apple-system, Segoe UI, Roboto, sans-serif; margin: 16px; }
    .row { display:flex; gap:12px; flex-wrap:wrap; }
    .card { border: 1px solid #ddd; border-radius: 10px; padding: 12px 14px; min-width: 280px; }
    .k { color:#666; font-size:12px; }
    .v { font-size:14px; margin-top:2px; word-break: break-all; }
    .ok { color: #0a7; font-weight:600; }
    .bad { color: #c33; font-weight:600; }
    pre { background:#f7f7f7; padding: 12px; border-radius: 10px; overflow:auto; }
    .muted { color:#777; }
  </style>
</head>
<body>
  <h2>Chat Guard Monitor</h2>
  <div class="muted">10초마다 자동 갱신</div>
  <div id="err" class="bad" style="margin:10px 0; display:none;"></div>

  <div class="row" style="margin-top:12px;">
    <div class="card">
      <div class="k">상태</div>
      <div class="v" id="connected">-</div>
      <div class="k" style="margin-top:10px;">liveChatId</div>
      <div class="v" id="liveChatId">-</div>
      <div class="k" style="margin-top:10px;">마지막 업데이트</div>
      <div class="v" id="ts">-</div>
    </div>

    <div class="card">
      <div class="k">카운트</div>
      <div class="v" id="counts">-</div>
      <div class="k" style="margin-top:10px;">idle(any msg)</div>
      <div class="v" id="anyAge">-</div>
      <div class="k" style="margin-top:10px;">idle(match)</div>
      <div class="v" id="matchAge">-</div>
    </div>

    <div class="card">
      <div class="k">최근 매칭</div>
      <div class="v" id="lastMatch">-</div>
      <div class="k" style="margin-top:10px;">Signals</div>
      <div class="v" id="signals">-</div>
    </div>

    <div class="card" style="flex:1; min-width: 320px;">
      <div class="k">최근 에러</div>
      <div class="v"><b>gRPC</b>: <span id="grpcErr">-</span></div>
      <div class="v"><b>DELETE</b>: <span id="delErr">-</span></div>
    </div>
  </div>

  <h3 style="margin-top:16px;">Raw JSON</h3>
  <pre id="raw">{}</pre>

<script>
async function refresh() {
  const errBox = document.getElementById('err');
  errBox.style.display = 'none';
  try {
    const res = await fetch('chat_guard_monitor.php?json=1&_=' + Date.now(), { cache: 'no-store' });
    const data = await res.json();

    if (!res.ok) throw new Error(data?.error || ('HTTP ' + res.status));

    const ts = data.ts ? new Date(data.ts * 1000) : null;
    document.getElementById('ts').textContent = ts ? ts.toLocaleString() : '-';

    const connected = data.connected ? 'CONNECTED' : 'DISCONNECTED';
    document.getElementById('connected').textContent = connected;
    document.getElementById('connected').className = 'v ' + (data.connected ? 'ok' : 'bad');

    document.getElementById('liveChatId').textContent = data.liveChatId || '-';

    const c = data.counts || {};
    document.getElementById('counts').textContent =
      `recv=${c.received||0}, match=${c.matched||0}, del_ok=${c.deleted_ok||0}, del_fail=${c.deleted_fail||0}, ` +
      `ver_ok=${c.verified_ok||0}, ver_fail=${c.verified_fail||0}, ver_unknown=${c.verified_unknown||0}, ` +
      `ban_ok=${c.ban_ok||0}, ban_fail=${c.ban_fail||0}`;

    const t = data.timers || {};
    document.getElementById('anyAge').textContent = (t.any_msg_age_sec != null) ? (t.any_msg_age_sec + ' sec') : '-';
    document.getElementById('matchAge').textContent = (t.last_match_age_sec != null) ? (t.last_match_age_sec + ' sec') : 'N/A';

    const lm = data.last_match || {};
    document.getElementById('lastMatch').textContent =
      (lm.msgId ? `[${lm.author||''}] ${lm.preview||''} (msgId=${lm.msgId})` : 'N/A');

    const s = data.signals || {};
    document.getElementById('signals').textContent =
      `obs_streaming=${String(s.obs_streaming)}, youtube_active=${String(s.youtube_active)}`;

    const e = data.errors || {};
    document.getElementById('grpcErr').textContent = (e.grpc && e.grpc.trim()) ? e.grpc : '-';
    document.getElementById('delErr').textContent  = (e.delete && e.delete.trim()) ? e.delete : '-';

    document.getElementById('raw').textContent = JSON.stringify(data, null, 2);
  } catch (e) {
    errBox.textContent = '모니터링 갱신 실패: ' + e.message;
    errBox.style.display = 'block';
  }
}

refresh();
setInterval(refresh, 10000);
</script>
</body>
</html>