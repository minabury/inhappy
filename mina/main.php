<?php
#/mina/main.php
include_once("./conf/global.php");
?>
<!doctype html>
<html lang="ko">
<head>
<meta charset="utf-8" />
<meta http-equiv="X-UA-Compatible" content="IE=edge" />
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover" />
<title>방송관리(SMS)</title>
<link rel="shortcut icon" type="image/x-icon" href="/images/favicon.ico">

<style>
:root{
  --topbar-h: 96px;   /* JS가 실제 헤더 높이로 갱신 */
  --main-vpad: 24px;  /* JS가 .main 상하 패딩 합을 반영 */
  --topbar-bg:#eeeeee;
  --shadow:0 2px 8px rgba(0,0,0,.06);
  --logo-h:42px;
}
/* Reset 최소화 */
*{ box-sizing:border-box }
body{
  margin:0;
  font-family:system-ui, -apple-system, Segoe UI, Roboto, "Apple SD Gothic Neo", Arial, sans-serif;
  color:#111; background:#fff;
  -webkit-font-smoothing:antialiased; text-rendering:optimizeLegibility;
}
.topbar{
  position:fixed; top:45px; left: 0; right:0;
  background:var(--topbar-bg);
  z-index:1000;
  box-shadow:var(--shadow);
  padding: max(env(safe-area-inset-top), 6px) 1px 5px;
}
.topbar-inner{ display:flex; align-items:center; gap:12px; }
.logo-link{ position:fixed; top:5px; left:5px; display:block }
#tp_logo{ height:42px; width:150px }
.msgcenter-link{
  position:fixed; top:10px; left:175px; height:42px;
  font-size:22px; font-weight:900; text-decoration:none; color:inherit;
}

/* =========================================================
   버튼 네비게이션 영역
   - 그룹 2줄(윗줄/아랫줄) 구조 유지
   - nav-menu-wrap: 자식(.nav-menu-scroll)  2줄(세로)로 쌓기
   - nav-menu-scroll: 가로스크롤 제거 + wrap(안전장치)
   ========================================================= */
.nav-menu-wrap{
  flex: 1 1 auto;
  display:flex;
  flex-direction:column;     /* 핵심: 2줄(세로)로 쌓기 */
  align-items:stretch;       /* center -> stretch */
  gap:4px;
  min-width:0;
  background: rgba(10,105,195,0.40);
/*  background: rgba(0,0,5,0.50);*/
  padding: 2px 0;
}

.nav-menu-label{
  font-weight:700;
  font-size:clamp(13px, 2.2vw, 15px);
  white-space:nowrap;
}

.nav-menu-scroll{
  display:flex;
  align-items:center;
  gap:5px;
  overflow-x:hidden;         /* 핵심: auto -> hidden (가로 스크롤 제거) */
  flex-wrap:wrap;            /* 안전장치: 줄바꿈 허용 */
  padding:4px 10px;
  scrollbar-width:thin;
}

/* 크롬 스크롤바(혹시 상황 대비) */
.nav-menu-scroll::-webkit-scrollbar{ height:6px; }
.nav-menu-scroll::-webkit-scrollbar-thumb{
  border-radius:4px;
  background:rgba(0,0,0,0.18);
}
.nav-menu-scroll::-webkit-scrollbar-track{ background:transparent; }

.nav-btn{
  flex:0 0 auto;
  padding:8px 8px;
  background:#ffffee;
  border-radius:3px;
  border:1px solid #eee;
  font-weight:400;
  font-size:clamp(16px, 1.2vw, 17px);
  line-height:1.0;
  cursor:pointer;
  white-space:nowrap;
  transition: background 0.2s ease, color 0.2s ease,
              border-color 0.2s ease, box-shadow 0.2s ease;
}
.nav-btn:hover{
  background:#fffbe0;
  border-color:#ddd;
  box-shadow:0 1px 3px rgba(0,0,0,.12);
}
.nav-btn:focus-visible{
  outline:2px solid #2684ff;
  outline-offset:2px;
}
.nav-btn.is-active{
  background:#2684ff;
  color:#fff;
  border-color:#2684ff;
  box-shadow:0 2px 6px rgba(0,0,0,.18);
}

/* 좁은 화면에서 라벨 숨기고 버튼 컴팩트 */
@media (max-width:1600px){
  .nav-menu-label{ display:none; }
  .nav-btn{
    padding:4px 4px;
    font-size:16px;
    font-weight:900;
  }
}

.main{
  padding-top: calc(var(--topbar-h) + 52px);
  padding-left:max(env(safe-area-inset-left), 8px);
  padding-right:max(env(safe-area-inset-right), 8px);
  padding-bottom:max(env(safe-area-inset-bottom), 12px);
}
.viewer{
  display:block; 
  width:100%;
  border:1px solid #e5e5e5;
  border-radius:12px;
  top: 5px;
  box-shadow:0 2px 8px rgba(0,0,0,.06);
  height: calc(110dvh - var(--topbar-h) - var(--main-vpad));
  min-height:300px;
}
@supports not (height: 100dvh){
  .viewer{ height: calc(100vh - var(--topbar-h) - var(--main-vpad)); }
}

/* 그레이 오버레이 + 스피너 + 시계 */
#loading-overlay{
  position:fixed; inset:0;
  background:rgba(0,0,0,.45);
  z-index:9999;
  display:none;
  align-items:center;
  justify-content:center;
  pointer-events:all;
  color:#fff;
  flex-direction:column;
}
.spinner{
  width:60px; height:60px;
  border:8px solid rgba(255,255,255,.3);
  border-top:8px solid #ffffff;
  border-radius:50%;
  animation:spin 1s linear infinite;
  margin-bottom:10px;
}
#loading-text{
  margin-top:4px;
  font-size:16px;
  font-weight:600;
}
#loading-timer{
  margin-top:2px;
  font-size:14px;
}
@keyframes spin{ to{ transform:rotate(360deg) } }

@media (min-width:600px){
  .topbar-inner{ gap:10px }
  .nav-btn{
    padding:4px 4px;
    font-size:22px;
    font-weight:600;
  }
}
@media print{
  .topbar{ position:static; box-shadow:none }
  .main{ padding:0 }
  .viewer{ height:80vh }
}
</style>
</head>

<body>
<header class="topbar" id="topbar">
  <div class="topbar-inner">
<?php
  $m = 'MINA';
  include_once "../conf/main-header.php";
?>
    <!-- 버튼 메뉴 (그룹 2줄: 윗줄/아랫줄) -->
    <div class="nav-menu-wrap" aria-label="방송작업 작업 선택">      <!-- 윗줄 -->
      <div class="nav-menu-scroll">
        <button type="button" class="nav-btn is-active" data-route="main"        title="youtube-main.php">대시보드</button>

        <!-- 방송영상: 라이브 자동 판별 embed -->
        <button type="button" class="nav-btn" data-route="youtube-live"
          title="/mina/youtube-live-embed.php&#10;(토큰처리 완료)&#10;★<?=$CHANNEL_ID_DESC?>">방송보기</button>

        <!-- start-youtube-obs.py.php 호출 -->
        <!--button type="button" class="nav-btn" data-route="start-obs"
          title="start-youtube-obs.py.php &#10;OBS+YouTube 통합 시작&#10;(토큰처리 대상 start-youtube-obs.py)">방송시작</button//-->

        <!-- start-youtube-obs.py.php 호출 -->
        <button type="button" class="nav-btn" data-route="start-kids"
          title="start-youtube-obs.py-kids.php &#10;OBS+YouTube 통합 시작&#10;(토큰처리 대상 start-youtube-obs-kids.py)">방송시작</button>


        <button type="button" class="nav-btn" data-route="cancel"     title="youtube-cancel.php &#10;stop-youtube-obs.py">방송종료</button>
		
        <button type="button" class="nav-btn"           data-route="morn-qry"    title="<?=$serviceName?>/youtube-qry.php">새벽예배</button>		
        <button type="button" class="nav-btn" data-route="token-log"   title="token-log.php&#10;(토큰처리 불요)">로그조회</button>
        <button type="button" class="nav-btn" data-route="token-check"  title="token-check-view.php &#10;token_check.php &#10;token_check.py&#10;(토큰인증필요/토큰유효 체크용)">토큰체크</button>
        <button type="button" class="nav-btn" data-route="obs-check"    title="youtube-obs-view.php &#10;obs_precheck.py &#10;(websocket port 접속테스트)&#10;(토큰처리 불요)">송출체크</button>

        <button type="button" class="nav-btn" data-route="title-gen"    title="youtube-title.php&#10;(토큰처리 완료)">제목세팅</button>
		
        <!--button type="button" class="nav-btn" data-route="live-create"
          title="youtube-create.php &#10;(유튜브측 방송생성 처리(시험용)&#10;(토큰처리 완료)">예정생성</button//-->

        <button type="button" class="nav-btn" data-route="delete-upcoming"
          title="delete-upcoming.php &#10;(예정상태인 영상 삭제(시험용)&#10;(토큰처리 완료)">예정삭제</button>

        <button type="button" class="nav-btn" data-route="delete-short-vods"
          title="delete-short-live-vods.php &#10; 공개 라이브  영상 중 길이 <?=$MAX_DURATION_MIN?>분 이내 일괄삭제&#10;(토큰처리 완료)">짧영삭제</button>
        <button type="button" class="nav-btn" data-route="token-reauth" title="token-reauth.php(토큰 재인증 생성용)">토큰생성</button>
      </div>
    </div>
  </div>
</header>
<main class="main">
  <iframe id="token" name="token" class="viewer"
    src="./youtube-main.php"
    title="방송 작업 Body "
    allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; fullscreen">
  </iframe>
</main>

<div id="loading-overlay" role="status" aria-live="polite" aria-label="처리 중">
  <div class="spinner" aria-hidden="true"></div>
  <div id="loading-text">작업을 처리하는 중입니다...</div>
  <div id="loading-timer">경과 00:00</div>
</div>

<script>
/* 로딩 오버레이 + 시계 */
let loadingInterval = null;
let loadingSeconds  = 0;

function showLoading(){
  const overlay = document.getElementById('loading-overlay');
  if (!overlay) return;

  overlay.style.display = 'flex';
  loadingSeconds = 0;

  const timerEl = document.getElementById('loading-timer');
  if (timerEl) timerEl.textContent = '경과 00:00';

  if (loadingInterval) {
    clearInterval(loadingInterval);
    loadingInterval = null;
  }

  loadingInterval = setInterval(() => {
    loadingSeconds++;
    const m = String(Math.floor(loadingSeconds / 60)).padStart(2, '0');
    const s = String(loadingSeconds % 60).padStart(2, '0');
    if (timerEl) timerEl.textContent = `경과 ${m}:${s}`;
  }, 1000);
}

function hideLoading(){
  const overlay = document.getElementById('loading-overlay');
  if (overlay) overlay.style.display = 'none';
  if (loadingInterval) {
    clearInterval(loadingInterval);
    loadingInterval = null;
  }
}

/* 헤더 높이 → CSS 변수 반영 (NULL 안전처리) */
(function(){
  function updateVars(){
    const topbar = document.getElementById('topbar');
    if (!topbar) return;

    const h = Math.ceil(topbar.getBoundingClientRect().height);
    document.documentElement.style.setProperty('--topbar-h', h + 'px');

    const main = document.querySelector('.main');
    if (!main) return;

    const cs   = getComputedStyle(main);
    const vpad = (parseFloat(cs.paddingTop)||0) + (parseFloat(cs.paddingBottom)||0) + 12;
    document.documentElement.style.setProperty('--main-vpad', vpad + 'px');
  }

  window.addEventListener('DOMContentLoaded', updateVars, {once:true});
  window.addEventListener('load', updateVars, {once:true});
  window.addEventListener('resize', updateVars);
  window.addEventListener('orientationchange', updateVars);

  if (window.visualViewport) {
    window.visualViewport.addEventListener('resize', updateVars);
    window.visualViewport.addEventListener('scroll', updateVars);
  }
})();

/* 버튼 네비게이션 */
(function(){
  const viewer  = document.getElementById('token');
  const buttons = Array.from(document.querySelectorAll('.nav-btn'));
  if (!viewer || !buttons.length) return;

  const routes = {
    'main'             : 'youtube-main.php',
    'morn-qry'         : 'youtube-qry.php',
    'token-log'        : 'token-log.php',
    'title-gen'        : 'youtube-title.php',
    'token-check'      : 'token-check-view.php',
    'token-reauth'     : 'token-reauth.php',
    'youtube-live'     : 'youtube-live-embed.php',

    /* 방송영상: embed live_stream */
    'ch1-live'         : 'https://www.youtube.com/embed/live_stream?channel=UC-uZtMPSZYAIoXEJMDv6KjA&autoplay=1',

    'start'            : 'youtube-start.php',
    'cancel'           : 'youtube-cancel.php',
    'obs-check'        : 'youtube-obs-view.php',
    'live-create'      : 'youtube-create.php',
    'delete-upcoming'  : 'delete-upcoming.php',
    'delete-short-vods': 'delete-short-live-vods.php',
    'start-obs'        : 'start-youtube-obs.py.php',
    'start-kids'        : 'start-youtube-obs-kids.py.php'
  };

  const confirmMessages = {
    start              : '[방송시작]을 실행할까요?\nOBS와 YouTube 상태를 먼저 확인해 주세요.\n\n[방송시작] 실행 후 실행결과 메시지가 보일 때까지 1~2분정도 기다려주세요.',
    cancel             : '[방송중단]을 실행할까요?\n진행 중인 방송이 종료될 수 있습니다.\n\n방송중단 완료 후 이어서 짧은영상삭제가 자동 실행됩니다.',
    'title-gen'        : '제목을 생성하여 다시 적용할까요?',
    'token-reauth'     : '토큰을 재인증할까요?',
    'live-create'      : '유튜브측 예정방송 생성할까요?\n\n이 메뉴는 유튜브 라이브생성 테스트용으로만 사용합니다.',
    'delete-upcoming'  : '유튜브측 예정방송을 삭제할까요?\n\n이 메뉴는 유튜브 예정방송삭제 테스트용으로만 사용합니다.',
    'delete-short-vods': '[짧은영상삭제]를 실행할까요?\n라이브 종료된 짧은 영상을 모두 삭제합니다.\n삭제 후에는 복구할 수 없습니다.',
    'start-obs'        : '방송[일반용 모드]을 실행할까요?\nstart-youtube-obs.py 를 통해\nOBS + YouTube 통합 시작 작업을 수행합니다.\n작업이 끝날 때 방송영상 화면으로 자동 이동합니다.',
    'start-kids'        : '방송[아동용 모드]을 실행할까요?\nstart-youtube-obs.py 를 통해\nOBS + YouTube(아동용) 통합 시작 작업을 수행합니다.\n작업이 끝날 때 방송영상 화면으로 자동 이동합니다.'
  };

  function needsConfirm(key){
    return key === 'start'
        || key === 'cancel'
        || key === 'token-reauth'
        || key === 'live-create'
        || key === 'delete-upcoming'
        || key === 'delete-short-vods'
        || key === 'start-kids'
        || key === 'start-obs';
  }

  let busy         = false;
  let hideTimer    = null;
  let currentRoute = 'main';
  let pendingAuto  = null;   // 방송시작/중단 후 자동으로 갈 다음 페이지

  function setActive(key){
    currentRoute = key;
    buttons.forEach(btn => {
      btn.classList.toggle('is-active', btn.dataset.route === key);
    });
  }

  function go(key){
    if (!key || busy) return false;

    if (needsConfirm(key)) {
      const msg = confirmMessages[key] || '진행할까요?';
      if (!window.confirm(msg)) return false;
    }

    // 자동 후속 작업 설정
    if (key === 'start' || key === 'start-obs'  || key === 'start-kids') {
      pendingAuto = 'youtube-live';          // 방송시작 후 라이브영상으로 이동
//	  pendingAuto = null;
    } else if (key === 'cancel') {
      pendingAuto = 'delete-short-vods';     // 방송중단 후 단시간 VOD 삭제
    } else {
      pendingAuto = null;                    // 나머지는 자동 이동 없음
    }

    const url = routes[key] || key;

    showLoading();
    try {
      busy = true;
      viewer.src = url;
      setActive(key);
    } catch (e) {
      console.error(e);
      busy = false;
      hideLoading();
      return false;
    }

    clearTimeout(hideTimer);

    // obs-check 는 최대 8초 후 자동 해제,
    // start / start-obs / cancel 은 자동 후속 작업이 있으므로 여기서 타이머 안 건다.
    // 나머지는 8초 후 자동 해제(안전장치)
    if (key === 'obs-check') {
      hideTimer = setTimeout(hideLoading, 3000);
    } else if (!pendingAuto) {
      hideTimer = setTimeout(hideLoading, 10000);
    }
    return true;
  }

  // 버튼 클릭 이벤트
  buttons.forEach(btn => {
    btn.addEventListener('click', () => {
      const key = btn.dataset.route;
      go(key);
    });
  });

  // 초기 활성 버튼 상태
  setActive('main');

  // iFrame 로드 완료 시 오버레이 해제 및 자동 후속 작업
  viewer.addEventListener('load', () => {
    clearTimeout(hideTimer);

    // 방송시작/통합시작/방송중단 후 자동 이동 처리
    if (pendingAuto) {
      const target = pendingAuto;
      pendingAuto  = null;

      // delete-short-vods 는 유튜브 VOD 정리 시간 확보를 위해 지연
      const delayMs = (target === 'delete-short-vods') ? 60000 : 0; // 60초 대기

      const url = routes[target] || target;
      try {
        setTimeout(() => {
          showLoading();           // 혹시 사라져 있으면 다시 표시
          viewer.src = url;
          setActive(target);
          // 후속 페이지는 일반 페이지이므로 8초 안전 타이머
          hideTimer = setTimeout(hideLoading, 10000);
        }, delayMs);
        return;
      } catch (e) {
        console.error(e);
      }
    }

    // 일반적인 경우: 현재 로드된 페이지에서 로딩 해제
    hideLoading();
    busy = false;
  });
})();
</script>
</body>
</html>
