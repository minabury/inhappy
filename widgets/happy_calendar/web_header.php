{@ 
    $user_names = $logged_info->nick_name ?? ''; 
    $is_logged = $logged_info->member_srl ?? 0;
}

<div id="wrap">
    <div id="header" style="background:#FFF; border-radius:0.01em; border:0.2em solid #eee;">
        <div class="menu" style="border-radius:0.01em; border:0.1em solid #ddd; background:#444; padding-right:30px;">
            <ul>
                <li><a href="{getUrl('')}">HOME</a></li>
                <li><a href="{getUrl('act', 'dispMemberLogout')}">로그아웃</a></li>
                <li><a href="{getUrl('act', 'dispMemberLoginForm')}">로그인</a></li>
                <li><a href="/myapp/cal/calendar.php">교회일정</a></li>
                <li><a href="/myapp/worship_review.php">새벽기도회</a></li>	
                <li><a href="/live" target="_blank">예배중계</a></li>
                <li><a href="/articles_church">교회정관</a></li>
                <li><a href="/gapck_law">총회헌법</a></li>
                <li cond="$user_names"><span style="color:#FFF">{$user_names}님 환영합니다</span></li>
            </ul>
        </div>

        <div class="nav" style="background:#FFF; border:0.001px solid #999; height:auto;">
            <h1 class="logo">
                <a href="{getUrl('')}"><img src="/images/logo6.png" alt="행복한교회 로고" style="border-radius:0.01em;"></a>
            </h1>

            <ul class="main_menu">
                <li>
                    <a href="/intro" class="main">교회안내</a>
                    <ul class="sub_nav">
                        <li><a href="/intro">담임목사</a></li>
                        <li><a href="/church_intro">교회소개</a></li>
                        <li><a href="/serve">섬기는 분들</a></li>
                        <li><a href="/today">교회연혁</a></li>
                        <li><a href="/vision">교회비전</a></li>
                        <li><a href="/sermon">예배안내</a></li>
                        <li><a href="/location">찾아오시는 길</a></li>
                    </ul>
                </li>
                <li class="active">
                    <a href="/column2" class="main">연합목장</a>
                    <ul class="sub_nav">
                        <li><a href="/column2">목회자칼럼</a></li>
                        <li><a href="/myapp/cal/calendar.php">교회일정</a></li>
                        <li><a href="/news">교회소식</a></li>
                        <li><a href="/sermonvod">예배영상</a></li>
                        <li><a href="/live">예배중계</a></li>
                    </ul>
                </li>
                </ul>
        </div>
    </div>

    <div class="mb_nav_view">
        <div class="menu-bt-wrapper">
            <div class="menu-bt">
                <span class="menu-bt-line menu-bt-line1"></span>
                <span class="menu-bt-line menu-bt-line2"></span>
                <span class="menu-bt-line menu-bt-line3"></span>
            </div>
        </div>
        <div class="top">
            <ul>
                <li><a href="/">HOME</a></li>
                <li><a href="{getUrl('act', 'dispMemberLogout')}">로그아웃</a></li>
                <li><a href="{getUrl('act', 'dispMemberLoginForm')}">로그인</a></li>
                <li><a href="/myapp/cal/calendar.php">교회일정</a></li>
            </ul>
        </div>
        </div>
</div>

<div class="sub_menu" cond="$mid == 'news' || $mid == 'column2' || $_SERVER['PHP_SELF'] == '/myapp/cal/calendar.php'">
    <div class="inner">
        <ul>
            <li class="active"|cond="$mid=='news'"><a href="/news">교회소식</a></li>
            <li><a href="/myapp/cal/calendar.php">교회일정</a></li>
            <li><a href="/sermonvod">예배영상</a></li>
            <li><a href="/live">예배중계</a></li>
            <li><a href="/myapp/worship_review.php">새벽기도회</a></li>
        </ul>
    </div>
</div>