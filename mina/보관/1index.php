<?php
#/mina/index.php

include_once("./conf/global.php");
?>
<!doctype html>
<html lang="ko">
<head>
<meta charset="utf-8" />
<meta http-equiv="X-UA-Compatible" content="IE=edge" />
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover" />
<title>MINA 유튜브방송 관리</title>
<link rel="shortcut icon" type="image/x-icon" href="/images/favicon.ico">

<style>
:root{
  --topbar-h: 96px;   /* JS가 실제 헤더 높이로 갱신 */
  --main-vpad: 24px;  /* JS가 .main 상하 패딩 합을 반영 */
  --topbar-bg:#ffffff;
  --shadow:0 2px 8px rgba(0,0,0,.06);
  --logo-h:42px;
}
/* Reset 최소화 */
*{ box-sizing:border-box }
body{
  margin:0;
  font-family:system-ui, -apple-system, Segoe UI, Roboto, "Apple SD Gothic Neo", "Noto Sans KR", Arial, sans-serif;
  color:#111; background:#fff;
  -webkit-font-smoothing:antialiased; text-rendering:optimizeLegibility;
}
.topbar{
  position:fixed; top:60px; left:0; right:0;
  background:var(--topbar-bg);
  z-index:1000;
  box-shadow:var(--shadow);
  padding: max(env(safe-area-inset-top), 6px) 10px 10px;
}
.topbar-inner{ display:flex; align-items:center; gap:12px; }
.logo-link{ position:fixed; top:5px; left:5px; display:block }
#tp_logo{ height:42px; width:150px }
.msgcenter-link{
  position:fixed; top:10px; left:175px; height:42px;
  font-size:22px; font-weight:900; text-decoration:none; color:inherit;
}

.nav-select-wrap{ flex:1 1 auto; display:flex; gap:8px; align-items:center; }
label.nav-label{ font-weight:700; font-size:clamp(14px, 2.5vw, 16px); white-space:nowrap; }
select#navSelect{
  width:100%; appearance:none; -webkit-appearance:none; -moz-appearance:none;
  background:#fff; border:1px solid #e5e5e5; border-radius:10px;
  padding:12px 14px; font-weight:700; font-size:clamp(19px, 2.6vw, 22px); line-height:1.2;
  box-shadow:0 1px 2px rgba(0,0,0,.03) inset;
}
select#navSelect:focus{ outline:2px solid #2684ff; outline-offset:2px }

.main{
  padding-top: calc(var(--topbar-h) + 82px);
  padding-left:max(env(safe-area-inset-left), 8px);
  padding-right:max(env(safe-area-inset-right), 8px);
  padding-bottom:max(env(safe-area-inset-bottom), 12px);
}
.viewer{
  display:block; width:100%; border:1px solid #e5e5e5; border-radius:12px;
  box-shadow:0 2px 8px rgba(0,0,0,.06);
  height: calc(100dvh - var(--topbar-h) - var(--main-vpad));
  min-height:300px;
}
@supports not (height: 100dvh){
  .viewer{ height: calc(100vh - var(--topbar-h) - var(--main-vpad)); }
}

#loading-overlay{
  position:fixed; inset:0; background:rgba(255,255,255,.6);
  z-index:9999; display:none; align-items:center; justify-content:center; pointer-events:all;
}
.spinner{
  width:60px; height:60px; border:8px solid #ccc; border-top:8px solid #3498db;
  border-radius:50%; animation:spin 1s linear infinite;
}
@keyframes spin{ to{ transform:rotate(360deg) } }

@media (min-width:1000px){
  select#navSelect{ font-size:19px } .topbar-inner{ gap:14px }
}
@media print{
  .topbar{ position:static; box-shadow:none } .main{ padding:0 } .viewer{ height:80vh }
}
</style>
</head>

<body>
<header class="topbar" id="topbar">
  <div class="topbar-inner">
    <a href="./" class="logo-link" aria-label="홈">
      <img id="tp_logo" src="/images/inhappy_title_image-blue_bg.png" alt="행복한교회">
    </a>
<a href="/" style="position: Fixed;top: 12px; font-size:22px;left: 175px; height: 42px;font-weight:900; text-decoration: none;">SMS</a>
<a href="/youtube/" style="position: Fixed;top: 12px; font-size:20px;left: 245px; height: 42px;font-weight:700; text-decoration: none;">채널[1]</a>
<a href="/inhappy/" style="position: Fixed;top: 12px; font-size:20px;left: 330px; height: 42px;font-weight:700; text-decoration: none;">채널[2]</a>
<a href="/mina/" style="position: Fixed;top: 12px; font-size:22px;left: 410px; height: 42px;font-weight:900;  color:#F00; text-decoration: none;">개발[M]</a>

    <div class="nav-select-wrap">
      <label class="nav-label" for="navSelect">MINA 작업 선택</label>
      <select id="navSelect" aria-label="MINA 작업 선택">
        <option value="main" selected>메인화면</option>
        <option value="token-log">토큰기록</option>
        <option value="title-gen">제목생성</option>
        <option value="token-check">토큰체크</option>
        <option value="token-reauth">토큰생성</option>
        <option value="obs-check">OBS체크</option>
        <option value="start">방송시작</option>
        <option value="cancel">방송중단</option>
      </select>
    </div>
  </div>
</header>

<main class="main">
  <iframe id="token" name="token" class="viewer"
    src="./youtube-main.php" title="MINA 작업 뷰"></iframe>
</main>

<div style="text-align:center;font-weight:700;margin-top:8px;">
  <a href="/youtube" target="_blank" rel="noopener" style="font-size:1.25rem;text-decoration:none;">유튜브 운영중</a>
</div>

<div id="loading-overlay" role="status" aria-live="polite" aria-label="처리 중">
  <div class="spinner" aria-hidden="true"></div>
</div>

<script>
/* 로딩 오버레이 */
function showLoading(){ document.getElementById('loading-overlay').style.display='flex'; }
function hideLoading(){ document.getElementById('loading-overlay').style.display='none'; }

/* 헤더 높이 → CSS 변수 반영 */
(function(){
  const topbar=document.getElementById('topbar');
  function updateVars(){
    const h=Math.ceil(topbar.getBoundingClientRect().height);
    document.documentElement.style.setProperty('--topbar-h',h+'px');
    const main=document.querySelector('.main');
    const cs=getComputedStyle(main);
    const vpad=(parseFloat(cs.paddingTop)||0)+(parseFloat(cs.paddingBottom)||0)+12;
    document.documentElement.style.setProperty('--main-vpad',vpad+'px');
  }
  window.addEventListener('DOMContentLoaded',updateVars,{once:true});
  window.addEventListener('load',updateVars,{once:true});
  window.addEventListener('resize',updateVars);
  window.addEventListener('orientationchange',updateVars);
  if(window.visualViewport){
    window.visualViewport.addEventListener('resize',updateVars);
    window.visualViewport.addEventListener('scroll',updateVars);
  }
})();

/* 드롭다운 네비게이션: change에서만 실행 */
(function(){
  const select=document.getElementById('navSelect');
  const viewer=document.getElementById('token');
  if(!select || !viewer) return;

  const routes={
    'main':'youtube-main.php',
    'token-log':'token-log-view.php',
    'title-gen':'youtube-title-view.php',
    'token-check':'youtube-token-view.php',
    'token-reauth':'youtube-token-reauth.php',
    'start':'youtube-start-view.php',
    'cancel':'youtube-cancel-view.php',
    'obs-check':'youtube-obs-view.php'
  };

  const confirmMessages={
    start:'정말 [방송시작]을 실행할까요?\nOBS와 YouTube 상태를 먼저 확인해 주세요.',
    cancel:'정말 [방송중단]을 실행할까요?\n진행 중인 방송이 종료될 수 있습니다.',
    'title-gen':'제목을 자동 생성하고 적용할까요?',
    'token-reauth':'토큰을 삭제하고 재생성할까요?'
  };

  function needsConfirm(key){
    return key==='start' || key==='cancel' || key==='token-reauth';
  }

  let busy=false;
  let hideTimer;

  function go(value){
    if(!value || busy) return false;

    if(needsConfirm(value)){
      const msg=confirmMessages[value] || '진행할까요?';
      if(!window.confirm(msg)) return false;
    }

    const url=routes[value] || value;
    showLoading();
    try{
      busy=true;
      viewer.src=url;
    }catch(e){
      console.error(e);
      busy=false;
      hideLoading();
      return false;
    }

    // 안전 타임아웃: 일반 8초 / obs-check 15초
    clearTimeout(hideTimer);
    hideTimer=setTimeout(hideLoading, value==='obs-check' ? 15000 : 8000);
    return true;
  }

  // ✅ 오직 change에서만 실행
  select.addEventListener('change', (e)=>{
    const next = e.target.value;
    go(next);
  });

  // iFrame 로드 완료 시 오버레이 해제
  viewer.addEventListener('load', ()=>{
    clearTimeout(hideTimer);
    hideLoading();
    busy=false;
  });
})();
</script>
</body>
</html>
