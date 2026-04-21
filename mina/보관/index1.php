<?
require $_SERVER['DOCUMENT_ROOT'].'/conf/checklogin.php'; 
?>
<?php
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
  font-family:system-ui, -apple-system, Segoe UI, Roboto, Apple SD Gothic Neo, "Noto Sans KR", Arial, sans-serif;
  color:#111; background:#fff;
  -webkit-font-smoothing:antialiased; text-rendering:optimizeLegibility;
}

/* 상단 고정 영역 (로고 + 드롭다운) */
.topbar{
  position:fixed; top:0; left:0; right:0;
  background:var(--topbar-bg);
  z-index:1000;
  box-shadow:var(--shadow);
  padding: max(env(safe-area-inset-top), 6px) 10px 10px;
}
.topbar-inner{
  display:flex; align-items:center; gap:12px;
}
#tp_logo{
  height:var(--logo-h); width:auto; flex:0 0 auto;
}

/* 드롭다운 */
.nav-select-wrap{
  flex:1 1 auto; display:flex; gap:8px; align-items:center;
}
label.nav-label{
  font-weight:700; font-size:clamp(14px, 2.5vw, 16px);
  white-space:nowrap;
}
select#navSelect{
  width:100%;
  appearance:none; -webkit-appearance:none; -moz-appearance:none;
  background:#fff;
  border:1px solid #e5e5e5; border-radius:10px;
  padding:12px 14px;
  font-weight:700;
  font-size:clamp(14px, 2.6vw, 17px);
  line-height:1.2;
  box-shadow:0 1px 2px rgba(0,0,0,.03) inset;
}
select#navSelect:focus{ outline:2px solid #2684ff; outline-offset:2px }

/* 본문 컨테이너: 헤더 높이만큼 위 여백 확보 */
.main{
  padding-top: calc(var(--topbar-h) + 12px);
  padding-left:max(env(safe-area-inset-left), 8px);
  padding-right:max(env(safe-area-inset-right), 8px);
  padding-bottom:max(env(safe-area-inset-bottom), 12px);
}

/* iFrame: 100dvh 기반 순수 CSS 계산 */
.viewer{
  display:block;
  width:100%;
  border:1px solid #e5e5e5;
  border-radius:12px;
  box-shadow:0 2px 8px rgba(0,0,0,.06);
  height: calc(100dvh - var(--topbar-h) - var(--main-vpad));
  min-height:300px;
}
@supports not (height: 100dvh){
  .viewer{
    height: calc(100vh - var(--topbar-h) - var(--main-vpad));
  }
}

/* 로딩 오버레이 */
#loading-overlay{
  position:fixed; inset:0;
  background:rgba(255,255,255,.6);
  z-index:9999;
  display:none; align-items:center; justify-content:center;
  pointer-events:all;
}
.spinner{
  width:60px; height:60px;
  border:8px solid #ccc; border-top:8px solid #3498db;
  border-radius:50%;
  animation:spin 1s linear infinite;
}
@keyframes spin{ to{ transform:rotate(360deg) } }

/* 데스크톱 */
@media (min-width:1000px){
  select#navSelect{ font-size:17px }
  .topbar-inner{ gap:14px }
}

/* 인쇄 */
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
  <a href="./" >
    <img id="tp_logo" src="/images/inhappy_title_image-blue_bg.png" alt="행복한교회 로고">
	</a>
	<div class="nav-select-wrap">
      <label class="nav-label" for="navSelect"></label>
      <select id="navSelect" aria-label="MINA 작업 선택">
        <option value="main" selected>메인페이지</option>	  
        <option value="token-log" >토큰기록</option>
        <option value="token-check">토큰체크</option>
        <option value="token-reauth">토큰생성</option>				
        <option value="title-gen">제목생성</option>		
        <option value="obs-check">OBS체크</option>
        <option value="start">방송시작</option>
        <option value="cancel">방송중단</option>
        <option value="home">홈페이지 (새 탭)</option>
      </select>
    </div>
  </div>
</header>

<main class="main">
  <iframe
    id="token"
    name="token"
    class="viewer"
    src="./youtube-main.php"
    title="MINA 작업 뷰"
    scrolling="yes"
    allowtransparency="true"
  ></iframe>
</main>

<!-- 로딩 오버레이 -->
<div id="loading-overlay" role="status" aria-live="polite" aria-label="처리 중">
  <div class="spinner" aria-hidden="true"></div>
</div>

<script>
/* ===== 로딩 오버레이 ===== */
function showLoading(){ document.getElementById('loading-overlay').style.display = 'flex'; }
function hideLoading(){ document.getElementById('loading-overlay').style.display = 'none'; }

/* ===== 헤더 높이만 CSS 변수로 반영 (iFrame 높이는 CSS가 계산) ===== */
(function(){
  const topbar = document.getElementById('topbar');

  function updateVars(){
    // 헤더 실제 높이
    const h = Math.ceil(topbar.getBoundingClientRect().height);
    document.documentElement.style.setProperty('--topbar-h', h + 'px');

    // .main의 상하 패딩 합 → --main-vpad
    const main = document.querySelector('.main');
    const cs = getComputedStyle(main);
    const vpad =
      (parseFloat(cs.paddingTop) || 0) +
      (parseFloat(cs.paddingBottom) || 0) + 12; // 약간의 여유
    document.documentElement.style.setProperty('--main-vpad', vpad + 'px');
  }

  window.addEventListener('DOMContentLoaded', updateVars, { once:true });
  window.addEventListener('load', updateVars, { once:true });
  window.addEventListener('resize', updateVars);
  window.addEventListener('orientationchange', updateVars);
  if (window.visualViewport){
    window.visualViewport.addEventListener('resize', updateVars);
    window.visualViewport.addEventListener('scroll', updateVars);
  }
})();

/* ===== 드롭다운 네비게이션 (iframe.src 사용) ===== */
(function(){
  const select = document.getElementById('navSelect');
  const viewer = document.getElementById('token');

  const routes = {
    'main': 'youtube-main.php',	  
    'token-log': 'token-log-view.php',
    'title-gen': 'youtube-title-view.php',
    'token-check': 'youtube-token-view.php',
    'token-gen': 'youtube-reauth-view.php',		
    'start': 'youtube-start-view.php',
    'cancel': 'youtube-cancel-view.php',
    'obs-check': 'youtube-obs-view.php'
  };

  function go(value){
    if(!value) return;
    }

    const url = routes[value] || value;

    // 로딩 오버레이 표시 후 iFrame 전환
    showLoading();
    viewer.src = url;

    // OBS 체크는 대략적 처리시간 반영(필요 없으면 제거 가능)
    if(value === 'obs-check'){
      setTimeout(hideLoading, 3600);
    }
  }

  select.addEventListener('change', function(e){
    go(e.target.value);
  });

  // iFrame 로딩 완료 시 오버레이 해제 + 드롭다운 값 동기화
  viewer.addEventListener('load', function(){
    hideLoading();
    try{
      // viewer.src(요청 URL) 기준으로 동기화
      const cur = viewer.src;
      const match = Object.entries(routes).find(([k,v]) => v === cur && k !== 'home');
      if(match){ select.value = match[0]; }
    }catch(_e){ /* 크로스오리진 접근 불가 시 무시 */ }
  });
})();



</script>
</body>
</html>
