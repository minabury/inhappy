<?php
# https://www.inhappy.org/mina/youtube-live-qry.php
include_once("./conf/global.php");
?>
<style>
@CHARSET "UTF-8";
<link rel="stylesheet" href="fonts.googleapis.com/earlyaccess/nanumgothic.css">
<link rel="stylesheet" href="https://fonts.googleapis.com/earlyaccess/hanna.css">
.hanna { font-family: 'hanna'; }
.nanum { font-family: 'Nanum Barun Gothic'; }

body {
    font-family: 'Nanum Barun Gothic';
    margin: 10 10 10 10;
    max-width: 800px;
    min-width: 100px;
    box-sizing: border-box;
    margin: -1px auto;
}
header {
    background-image: url("/images/sky.gif");
    background-repeat: repeat-x;
    color: navy;
    text-align: left;
    font-family:'hanna';
    margin-left:2px;
    margin-top:2px;
    margin-right:5px;
    margin-bottom:5px;
    border: 0px dotted #f00
}
nav {
    display: flex;
    justify-content: center;
    flex-wrap: wrap;
}
nav a {
    color: navy;
    padding: 2px 5px;
    text-decoration: none;
    text-align: center;
    font-weight:900;
    color: #000;
}
nav a:hover {
    background-color: #dff;
    color: black;
}
.container {
    display: flex;
    flex-wrap: wrap;
    padding: 5px;
    max-width: 900px;
    margin: 0 auto;
    justify-content: center;
}
.box {
    flex: 1 1 180px;
    display:table;
    margin: 17px;
    padding: 0px;
    background-color: #459;
    text-align: center;
    vertical-align: top;
    min-height: 145px;
    min-width: 195px;
    max-width: 250px;
    border-radius: 12px;
    box-shadow: 5px 5px 5px #bbb;
}
.box-table{
    padding: 6px;
    display:table-cell;
    text-align: center;
    vertical-align: middle;
    border:2px solid #cecece;
    width:300px;
    height:150px;
    min-height: 300px;
    min-width: 170px;
    max-width: 250px;
    border-radius: 10px;
    background-position : center top ;
    background-size: 125%;
    background-repeat: no-repeat;
}
.thumbnail {
    padding: 5px;
    text-align: center;
    vertical-align: top;
    border-radius: 15px 15px 15px 15px;
    border: 0px dotted #f00
    width:300px;
    height:170px;
    min-height: 300px;
    min-width: 170px;
}
footer {
    background-color: #ddd;
    color: #444;
    text-align: center;
    padding: 10px;
    line-height:15px;
    border: 0px dotted #f00
    min-height: 220px;
}

@media (max-width: 600px) {
    header { font-size: 16px; }
    .content { font-size: 16px; }
    .box { font-size:16px; }
    footer { font-size: 12px; }
    nav { background-color: #fff; font-size: 13px; }
}

@media (min-width: 601px) {
    header { font-size: 16px; }
    .content { font-size: 16px; }
    .box { font-size: 13px; }
    footer { font-size: 15px; }
    nav { background-color: #fff; font-size: 16px; }
}
</STYLE>

<?php
/////////////////////////////////////////////////////
// 실행 시  외부망 전용으로 할 것
// http://localhost/youtube-qry.php?m=qry
/////////////////////////////////////////////////////
require_once __DIR__ . '/vendor/autoload.php';
require $_SERVER['DOCUMENT_ROOT'].'/conf/dbconfig.php';

$mode = $_GET["m"];

$tstamp = strtotime("0 days");
$open_yoil = date("w", $tstamp);
$sysHourMinuite = date("H:i", time());
$sysMMDD = date("n월 j일", time());
$maxResults = 30;

//월요일부터 금요일까지만 업데이트
if($sysHourMinuite > "05:00" and $sysHourMinuite < "20:00"  and $open_yoil >= 1 and  $open_yoil <= 5 ){
    $mode = "qry";
} else {
    $mode = "";
}

//////////////////////////////////////
// 유튜브 영상가져오기 (시작)
//  - 기존 search(apiKey) 호출 부분을
//    OAuth + uploads playlist 조회로 교체
/////////////////////////////////////
if (isset($mode) and strlen($mode) > 0) {

    create_ytable();

    /* =========================================================
       ★ OAuth 설정 단계 이전: d:/work/mina/token_restore.py 호출
       - token.json / token.pickle / access_token.json 무결성 복원
    ========================================================= */
    try {
        // log_msg 가 conf/global.php 에 있다고 가정
        // 1순위: MINA_PYTHON 환경변수(원하면 사용)
        // $pythonExe = getenv('MINA_PYTHON');

        // 1순위(사용자 요청): $PYTHON_BIN
        $pythonExe = isset($PYTHON_BIN) ? $PYTHON_BIN : null;

        // 2순위: python.exe 절대경로 후보들(필요 시 추가)
        if (!$pythonExe) {
            $candidates = [
                'C:\\Python313\\python.exe',
                'c:\\Users\\Administrator\\AppData\\Local\\Programs\\Python\\Python313\\python.exe',
            ];
            foreach ($candidates as $c) {
                if (file_exists($c)) { $pythonExe = $c; break; }
            }
        }

        // 3순위: 그냥 python
        $pythonExe = $pythonExe ?: 'python';

        // token_restore.py 위치 (요청 경로 고정)
        $restoreScript = 'd:/work/mina/token_restore.py';

        if (file_exists($restoreScript)) {

            $cmd = escapeshellcmd($pythonExe) . ' ' . escapeshellarg($restoreScript);
            if (function_exists('log_msg')) log_msg("INFO", "token_restore.py 실행: $cmd");

            $out = [];
            $ret = 0;
            @exec($cmd . " > NUL 2>&1", $out, $ret);

            $outStr = implode("\n", $out);

            // 1차가 "파이썬 명령 자체를 못 찾은 경우"에만 재시도
            $pythonNotFound =
                ($ret === 9009 || $ret === 127) ||
                stripos($outStr, "not recognized as an internal or external command") !== false ||
                stripos($outStr, "not recognized") !== false;

            if ($pythonNotFound) {
                $cmd2 = 'py -3 ' . escapeshellarg($restoreScript);
                if (function_exists('log_msg')) log_msg("INFO", "python 미인식 → 재시도: $cmd2");

                $out2 = [];
                $ret2 = 0;
                @exec($cmd2 . " 2>&1", $out2, $ret2);

                $outStr2 = implode("\n", $out2);
                if (function_exists('log_msg')) log_msg("INFO", "재시도 결과 ret=$ret2");
                if ($outStr2 !== '' && function_exists('log_msg')) log_msg("INFO", "재시도 출력:\n$outStr2");
            }

            if ($ret === 0) {
                if (function_exists('log_msg')) log_msg("INFO", "token_restore.py 완료(OK)");
            } else {
                if (function_exists('log_msg')) log_msg("ERROR", "token_restore.py 실패(ret=$ret) / " . implode(" | ", $out));
            }

        } else {
            if (function_exists('log_msg')) log_msg("ERROR", "token_restore.py 파일 없음: $restoreScript");
        }

    } catch (Exception $e) {
        if (function_exists('log_msg')) log_msg("ERROR", "token_restore.py 실행 중 예외: " . $e->getMessage());
    }

    // ====== (A) 필터/키워드 (기존 로직 유지) ======
    $title_keyword_or_live = "실시간"; // OR 조건 (기존 $is_4)

    // 가져올 privacy 범위: public + unlisted
    $allow_privacy = array(
        "public" => true,
        "unlisted" => true
    );

    // ====== (B) OAuth 설정 ======
    $CLIENT_SECRET = $WORK_DIR . "/client_secret.json";
    $TOKEN_JSON    = $WORK_DIR . "/token.json";

    try {
        $client = new Google_Client();
        $client->setApplicationName("MINA YouTube QRY");
        $client->setScopes(array(Google_Service_YouTube::YOUTUBE_READONLY));
        $client->setAuthConfig($CLIENT_SECRET);
        $client->setAccessType("offline");

        if (!file_exists($TOKEN_JSON)) {
            throw new Exception("token.json 없음 (OAuth 승인/발급 필요): ".$TOKEN_JSON);
        }
        $accessToken = json_decode(file_get_contents($TOKEN_JSON), true);
        $client->setAccessToken($accessToken);

        // 만료시 refresh
        if ($client->isAccessTokenExpired()) {
            $refreshToken = $client->getRefreshToken();
            if (!$refreshToken && isset($accessToken["refresh_token"])) {
                $refreshToken = $accessToken["refresh_token"];
            }
            if ($refreshToken) {
                $client->fetchAccessTokenWithRefreshToken($refreshToken);
                $newToken = $client->getAccessToken();

                // refresh_token이 새 토큰에 없을 수 있으니 보존
                if (!isset($newToken["refresh_token"]) && isset($accessToken["refresh_token"])) {
                    $newToken["refresh_token"] = $accessToken["refresh_token"];
                }

                file_put_contents($TOKEN_JSON, json_encode($newToken, JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT));
            } else {
                throw new Exception("refresh_token 없음. token.json 재발급 필요");
            }
        }

        $youtube = new Google_Service_YouTube($client);

        // ====== (C) 내 채널 uploads playlist ID ======
        $ch = $youtube->channels->listChannels("contentDetails", array(
            "mine" => true,
            "maxResults" => 1
        ));
        $items = $ch->getItems();
        if (!$items || count($items) < 1) {
            throw new Exception("채널 정보 조회 실패(mine=true)");
        }
        $uploadsPlaylistId = $items[0]->getContentDetails()->getRelatedPlaylists()->getUploads();
        if (!$uploadsPlaylistId) {
            throw new Exception("uploads playlist ID 조회 실패");
        }

        // ====== (D) 업로드 목록에서 최근 N개 가져오기 ======
        $pl = $youtube->playlistItems->listPlaylistItems("snippet,contentDetails", array(
            "playlistId" => $uploadsPlaylistId,
            "maxResults" => $maxResults
        ));

        $plItems = $pl->getItems();
        if (!$plItems || count($plItems) < 1) {
            echo "<div style='width:100%; text-align:center; color:#459; font-size:11px; font-weight:900;' ><br>업로드 목록 조회 결과가 없습니다.</div>";
        } else {

            // videoId 목록 수집
            $videoIds = array();
            foreach ($plItems as $it) {
                $vid = $it->getContentDetails()->getVideoId();
                if ($vid) $videoIds[] = $vid;
            }

            // videos.list는 한 번에 최대 50개
            $videoIdCsv = implode(",", $videoIds);

            $vlist = $youtube->videos->listVideos("snippet,status,liveStreamingDetails", array(
                "id" => $videoIdCsv,
                "maxResults" => $maxResults
            ));

            $vItems = $vlist->getItems();
            $ycnt = 0;

            foreach ($vItems as $v) {
                $videoid = $v->getId();
                if (!$videoid) continue;

                $privacy = $v->getStatus()->getPrivacyStatus(); // public/unlisted/private
                if (!isset($allow_privacy[$privacy])) continue;

                $snippet = $v->getSnippet();
                if (!$snippet) continue;

                $videoTitle = $snippet->getTitle();
                $videodate  = $snippet->getPublishedAt(); // RFC3339
                if (!$videodate) $videodate = "";

                // 기존 포맷: "YYYY-MM-DD HH:MM:SS"
                $videodatetime = "";
                if (strlen($videodate) >= 19) {
                    $videodatetime = substr($videodate, 0, 10) . " " . substr($videodate, 11, 8);
                } else {
                    $videodatetime = date("Y-m-d H:i:s");
                }

                $thumbnail = "https://i.ytimg.com/vi/".$videoid."/mqdefault.jpg";

                // ====== (E) 기존 중복 체크/제목 필터 로직 연결 ======
                $is_yt = check_youtube($videoid);
                if ($is_yt >= 1) continue;

                // 기존: 2025- 포함이면 continue (변수명은 is_2024였지만 실제는 2025-)
                $is_2025 = strpos($videoTitle, "2025-");
                if ($is_2025 !== false && $is_2025 > 0) continue;

                $is_1 = strpos($videoTitle, "새벽기도회");
                $is_2 = strpos($videoTitle, "행복한교회");
                $is_3 = strpos($videoTitle, "대전유성");
                $is_4 = strpos($videoTitle, $title_keyword_or_live);

                $videoTitle = str_replace(".", "-", $videoTitle);

                if (($is_1*$is_2*$is_3 > 0) || ($is_4 > 0)) {

                    $sql = "INSERT INTO `youtube_info` (`videoid`, `videotitle`, `thumbnail`, `videodate`, `up_date`)
                            VALUES ('".$videoid."', '".mysqli_real_escape_string($db_conn,$videoTitle)."', '".$thumbnail."', '".$videodatetime."', now())";
                    mysqli_query($db_conn, $sql);
                    mysqli_query($db_conn, "commit;");

                    $ycnt++;
                }
            }

            if ($ycnt > 0) {
                echo "<div style='width:100%; text-align:center; color:#459; font-size:10px; ' ><br>".$ycnt."개의  최근 예배영상을 받았습니다.</div>";
            } else {
                echo "<div style='width:100%; text-align:center; color:#459; font-size:10px; ' ><br>추가로 저장된 영상이 없습니다.</div>";
            }
        }

    } catch (Exception $e) {
        echo "<div style='width:100%; text-align:center; color:#c00; font-size:11px; font-weight:900;' >
                <br>유튜브 OAuth 조회 오류<br>".htmlspecialchars($e->getMessage(), ENT_QUOTES|ENT_SUBSTITUTE, 'UTF-8')."
              </div>";
    }
}
//////////////////////////////////////
// 유튜브 영상가져오기 (끝)
/////////////////////////////////////

////////////////////////////////////////
// 가져온 영상  보여주기 (시작)
///////////////////////////////////////
$qry = "select  videoid, videotitle, thumbnail,
        STR_TO_DATE(concat(SUBSTR(videodate,1, 10), ' ', SUBSTR(videodate,12, 8)), '%Y-%m-%d')  as videodate,
        up_date
        from youtube_info
        where videotitle like '%새벽%' or videotitle like '%실시간방송%'
        order by videotitle DESC, videodate DESC, up_date DESC";
$res = mysqli_query($db_conn,$qry);

echo "<div class=\"container\">";

if($sysHourMinuite >= "05:25" and $sysHourMinuite <= "06:00"   and $open_yoil >= 1 and  $open_yoil <= 5){
    echo "<div class=\"box\" >";
    echo "<a href='https://www.youtube.com/inhappy91/live' target='_blank' style='text-decoration: none; color:#005;'>";
    echo "<div class=\"box-table\" style=\"background-image: url('/images/dron_shot2.png');\">";
    echo "</br></br></br></br><img src='/images/youtube-icon.png' width=25>";
    echo "</br></br><div style='width:100%;  border-radius: 3px; vertical-align: bottom; background-color : rgb(225,235,245); opacity : 0.98;color:blue; '><strong>실시간방송(오늘 새벽기도회)</strong></div>";
    echo "</div>";
    echo "</a>";
    echo "</div>";
}

if ($res && $res->num_rows > 0 ) {
    while($obj = $res->fetch_object()){
        $videotitles = explode(",", $obj->videotitle);
        $videotitlesp = explode("|", $obj->videotitle);
        $obj->videotitle = str_replace("행복한교회", "", $obj->videotitle);
        $obj->videotitle = str_replace("대전유성", "", $obj->videotitle);
        $obj->videotitle = str_replace("▣", "", $obj->videotitle);
        $obj->videotitle = str_replace(",", " ", $obj->videotitle);

        $videotitledate = substr($obj->videotitle, 0, 10);
        if( !preg_match("/^([0-9]{4})-([0-9]{2})-([0-9]{2}) ([0-9]{2})\:([0-9]{2})\:([0-9]{2})$/", $videotitledate." 00:00:00") ){
            $videotitledate = $obj->videodate;
            $videotitle = $obj->videotitle;
        } else {
            $pos= strpos($obj->videotitle, "|");
            if(isset($pos) and  $pos > 0) {
                $videotitle = $videotitlesp[1];
            } else{
                $videotitle = $videotitles[1];
            }
        }
        $is_dash = strpos( $videotitledate,".");
        if($is_dash > 0 ) {
            $videotdate = str_replace(".", "-",$videotitledate);
            $timestamp = date($videotdate);
        } else {
            $timestamp = date($videotitledate);
        }
        $ww = get_yoil($timestamp);
        $videotitledate = str_replace("-", ".",$videotitledate);

        echo "<div class=\"box\">";
        echo "<a href='https://www.youtube.com/watch?v=".$obj->videoid."' target='_blank' style='text-decoration: none; color:#005;'>";
        echo "<div class=\"box-table\" style=\"background-image: url('".$obj->thumbnail."');vertical-align: bottom;\" >";
        echo "<img src='/images/youtube-icon.png' width=25></br></br>";
        echo "<div style='line-height:19px;width:100%;  border-radius: 3px;  background-color : rgb(245,235,235); opacity : 0.8; '><strong>".$videotitle." ".substr($videotitledate,5,8)."(".$ww.")</strong></div>";
        echo "</div>";
        echo "</a>";
        echo "</div>";
    }
}
echo "</div>";

echo "<div style='width:100%; text-align:center; font-size:12px;' >
      다른 영상을 더 보시려면<br><a href='https://www.youtube.com/inhappy91/live' target='_blank'>행복한교회 유튜브 채널</a>로 이동하세요.&nbsp;&nbsp;
      </div >";

function get_yoil($date){
    $arr = array("일", "월", "화", "수", "목", "금", "토");
    return $arr[date("w", strtotime($date))];
}

function create_ytable ()  {
    global $db_conn;
    $table_nm = "youtube_info";
    $sql = "SHOW TABLES LIKE '".$table_nm."'";
    $result = mysqli_query($db_conn, $sql);
    if ($result->num_rows < 1) {
        $make_table= "CREATE TABLE `xmcs`.`".$table_nm."` (
            `videoid` VARCHAR(30) NOT NULL COMMENT '비디오ID' ,
            `videotitle` VARCHAR(200) NULL COMMENT '제목' ,
            `thumbnail` VARCHAR(200) NULL COMMENT '썸네일주소' ,
            `videodate` datetime NULL COMMENT '업로드일자' ,
            `up_date` TIMESTAMP(6) NULL COMMENT '업데이트 일자' ,
            PRIMARY KEY (`videoid`)
        ) ENGINE = InnoDB CHARSET=utf8 COLLATE utf8_general_ci COMMENT = '유튜브영상 정보';";
        mysqli_query($db_conn, $make_table);
        echo "테이블 '$table_nm'을 생성했습니다.";
    }
}

function check_youtube ($videoid)  {
    global $db_conn;
    $qry_check= "SELECT COUNT(videoid) cnt FROM youtube_info WHERE videoid =  '".$videoid."'";
    $res =  mysqli_query($db_conn, $qry_check);
    $obj = $res->fetch_object();
    return $obj->cnt;
}
?>
