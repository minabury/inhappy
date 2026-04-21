<?php
/////////////////////////////////////////////////////
// 실행 시  외부망 전용으로 할 것
// http://localhost/mina/youtube-page.php?m=qry
/////////////////////////////////////////////////////
?>

@CHARSET "UTF-8"; 
<link rel="stylesheet" href="fonts.googleapis.com/earlyaccess/nanumgothic.css">
<link rel="stylesheet" href="https://fonts.googleapis.com/earlyaccess/hanna.css">

<style>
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
            flex: 1 1 180px; /* 최소 너비 200px */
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
		
  /* 모바일 화면에서 글꼴 크기 조정 */
        @media (max-width: 600px) {
            header {
                font-size: 16px;
            }
            .content {
                font-size: 16px;
            }
            .box {
                font-size:16px;
            }
            footer {
                font-size: 12px;
            }
			nav {
	            background-color: #fff;
                font-size: 13px;				
	        }			
        }

        /* PC 화면에서 글꼴 크기 조정 */
        @media (min-width: 601px) {
            header {
                font-size: 16px;
            }

            .content {
                font-size: 16px;
            }
			
            .box {
                font-size: 13px;
            }

            footer {
                font-size: 15px;
            }
			nav {
	            background-color: #fff;
                font-size: 16px;
	        }			
					
			
        }		
		
	nav a {
	    padding: 5px 8px;
	    margin: 0 2px;
	    border-radius: 6px;
	    background-color: #f5f5f5;
	    border: 1px solid #ccc;
	    text-decoration: none;
	    color: #000;
	    font-weight: bold;
	}
	nav a:hover {
	    background-color: #ddeeff;
	    color: #005;
	}
</STYLE>

<?php
/////////////////////////////////////////////////////
// 실행 시  외부망 전용으로 할 것
// http://localhost/mina/youtube-page.php?m=qry
/////////////////////////////////////////////////////
require $_SERVER['DOCUMENT_ROOT'].'/mina/vendor/autoload.php'; 
require $_SERVER['DOCUMENT_ROOT'].'/conf/dbconfig.php'; 

$mode = $_GET["m"];

$tstamp = strtotime("0 days");
$open_yoil = date("w", $tstamp);
$sysHourMinuite = date("H:i", time());
$sysMMDD = date("n월 j일", time());
$maxResults = 30;

//월요일부터 금요일까지만 업데이트
if($sysHourMinuite > "05:00" and $sysHourMinuite < "11:00"  and $open_yoil >= 1 and  $open_yoil <= 5 ){			
	$mode = "qry";
} else {
	$mode = "";
}

//////////////////////////////////////
// 유튜브 영상가져오기 (시작)
/////////////////////////////////////
if (isset($mode) and strlen($mode) > 0) {

	create_ytable();

	// API 키를 설정합니다
	//$apiKey = 'AIzaSyAvWlMAjgtSH_F6bL1gt1YwJt_bBGFjShY';  // minabury@gmail.com (3/31)
	$apiKey = 'AIzaSyCufKMJQ-ND2aaWB5Q0rs4Ay6AxEg7EU84';  // minabury@gmail.com (4/1)
//$apiKey = 'AIzaSyDwk11t7VCkHs1EVb9rXjIUq9-ggDmjM08';  // minahngee@gmail.com (4/1)
	
	// 검색할 키워드 (예: "PHP tutorials" 또는 ""로 모든 동영상 검색 가능)
	$query = '주일2부예배 새벽기도회 대전유성 행복한교회'; // 검색할 키워드

	// YouTube API URL
	$apiUrl = 'https://www.googleapis.com/youtube/v3/search';

	// API 파라미터 설정
	$params = [
	    'key' => $apiKey,
	    'part' => 'snippet',
	    'q' => $query, // 검색어
	    'order' => 'date', // 최근 업로드된 동영상을 우선으로 정렬
	    'maxResults' => $maxResults, // 최대 검색 결과 개수 (최대 50)
	];

	// URL 인코딩된 파라미터 문자열 생성
	$apiUrl .= '?' . http_build_query($params);
	//echo $apiUrl;

	// API 호출
	$response = file_get_contents($apiUrl);

	// JSON 응답을 배열로 변환
	$data = json_decode($response, true);
	
	/*
	   $videoid = $item['id']['videoid']; // 동영상 ID
	   $videoid = "dCVKJAZDFSBV";
	   $videoTitle = "동영상 제목";
	   $thumbnail = "동영상 썸네일";
	   $videodate = "2025-04-01";
	*/   
		 
	// 유튜브 영상 조회 결과 DB 저장
	if (isset($data['items'])) {
		//검색된 영상이 있으면... 정보 초기화
		// mysqli_query($db_conn, "truncate table youtube_info;");
		// mysqli_query($db_conn, "commit;"); 
		
		//오늘 날짜의 데이터만 업데이트
		 mysqli_query($db_conn, "DELETE FROM youtube_info WHERE DATE(up_date) = CURDATE();");
		 mysqli_query($db_conn, "commit;"); 
		
		$ycnt = 1;
	    foreach ($data['items'] as $item) {
	        $videoid = $item['id']['videoId']; // 동영상 ID
	        $videoTitle = $item['snippet']['title']; // 동영상 제목
	        $thumbnail = $item['snippet']['thumbnails']['default']['url'];		
	        $videodate = $item['snippet']['publishTime'];				
			$videodatetime = substr($videodate, 0,10) . " " .substr($videodate, 11,8);
		
		$thumbnail = "https://i.ytimg.com/vi/".$videoid."/mqdefault.jpg";
		//echo $thumbnail;
	
			 $is_yt = check_youtube ($videoid);
			 
			 if($is_yt < 1) {
				 
	  				$is_2024 = strpos( $videoTitle,"2024-");				
	  				$is_2025 = strpos( $videoTitle,"2025-");									
					if($is_2024 > 0 ) { continue; }
					if($is_2025 > 0 ) { continue; }					
					
	  				$is_1 = strpos( $videoTitle,"새벽기도회");				
	 				$is_2 = strpos( $videoTitle,"행복한교회");				
	 				$is_3 = strpos( $videoTitle,"대전유성");		
	 				$is_4 = strpos( $videoTitle,"실시간");							
	 				$is_4 = strpos( $videoTitle,"LIVE");												
					$videoTitle = str_replace(".", "-",$videoTitle);																

					//위 3가지 모두 포함 시 DB 추가
					if($is_1*$is_2*$is_3 > 0 or $is_4 > 0)  {
						     mysqli_query($db_conn,"INSERT INTO `youtube_info` (`videoid`, `videotitle`, `thumbnail`, `videodate`, `up_date`) VALUES ('".$videoid."', '".$videoTitle."',	'".$thumbnail."', '".$videodatetime."', now());");
						     mysqli_query($db_conn, "commit;");
							//  $videoUrl = 'https://www.youtube.com/watch?v=' . $videoid; // 동영상 URL							 
							//  echo "제목: $videoTitle\n<br>";
							//  echo "URL: $videoUrl\n\n<br>";
							//   echo "<p><a href='https://www.youtube.com/watch?v=$videoid' target='_blank'><img src='$thumbnail' alt='$title'></a> $title $videodatetime </p>";		
							$ycnt ++;
					} // if($is_1*$is_2*$is_3 > 0 or $is_4 > 0)
			 }	//  if($is_yt < 1)			
		} // foreach ($data['items'] as $item
		if($ycnt > 0 ) {
//		   echo "<div style='width:100%; text-align:center; color:#459; font-size:10px; ' ><br>".$ycnt."개의  최근 예배영상을 받았습니다.</div>";
}

	} else {
//		echo "<div style='width:100%; text-align:center; color:#459; font-size:11px; font-weight:900;' ><br>다른 예배영상을 보시려면<br> <a href='https://www.youtube.com/inhappy91/live' target='_blank'>유튜브채널로 바로 이동</a>하세요. </div>";		
	}
}
//////////////////////////////////////
// 유튜브 영상가져오기 (끝)
/////////////////////////////////////

////////////////////////////////////////
// 가져온 영상  보여주기 (시작)
///////////////////////////////////////
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$perPage = 12;
$offset = ($page - 1) * $perPage;

// 총 게시물 수 가져오기
$qryTotal = "SELECT COUNT(*) as total FROM youtube_info WHERE videotitle LIKE '%새벽%' OR videotitle LIKE '%실시간방송%'";
$resTotal = mysqli_query($db_conn, $qryTotal);
$totalRow = mysqli_fetch_assoc($resTotal);
$totalCount = $totalRow['total'];
$totalPages = ceil($totalCount / $perPage);

// 영상 목록 가져오기
$qry = "SELECT videoid, videotitle, thumbnail, STR_TO_DATE(concat(SUBSTR(videodate,1, 10), ' ', SUBSTR(videodate,12, 8)), '%Y-%m-%d')  as videodate 
        FROM youtube_info 
        WHERE videotitle LIKE '%새벽%' OR videotitle LIKE '%실시간방송%' 
        ORDER BY videotitle DESC, videodate DESC, up_date DESC 
        LIMIT $offset, $perPage";
$res = mysqli_query($db_conn, $qry);

// 영상 출력
echo "<div class=\"container\">";
while ($obj = $res->fetch_object()) {
    $videotitles = explode(",", $obj->videotitle);				
    $videotitlesp = explode("|", $obj->videotitle);									
    $obj->videotitle = str_replace(["행복한교회", "대전유성", "▣", ","], "", $obj->videotitle);
    $videotitledate = substr($obj->videotitle, 0, 10);
    if (!preg_match("/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/", $videotitledate)) {
        $videotitledate = $obj->videodate;
        $videotitle = $obj->videotitle;
    } else {
        $pos = strpos($obj->videotitle, "|");
        $videotitle = ($pos > 0) ? $videotitlesp[1] : $videotitles[1];
    }

    $timestamp = (strpos($videotitledate, ".") > 0) 
        ? str_replace(".", "-", $videotitledate)
        : $videotitledate;

    $ww = get_yoil($timestamp);
    $videotitledate = str_replace("-", ".", $videotitledate);

    echo "<div class=\"box\">";
    echo "<a href='https://www.youtube.com/watch?v=".$obj->videoid."' target='_blank' style='text-decoration: none; color:#005;'>";			
    echo "<div class=\"box-table\" style=\"background-image: url('".$obj->thumbnail."'); vertical-align: bottom;\">";
    echo "<img src='/images/youtube-icon.png' width=25></br></br>";						  					
    echo "<div style='line-height:19px;width:100%; border-radius: 3px; background-color : rgb(245,235,235); opacity : 0.8; '><strong>".$videotitle." ".substr($videotitledate,5,8)."(".$ww.")</strong></div>";					
    echo "</div></a></div>";
}
echo "</div>";

// 페이지네이션 UI
echo "<nav style='margin: 10px auto; text-align: center;'>";

$firstPage = 1;
$lastPage = $totalPages;
$prevPage = ($page > 1) ? $page - 1 : 1;
$nextPage = ($page < $totalPages) ? $page + 1 : $totalPages;

// 처음으로
if($page > 1 ) {
echo "<a href='?page=1'>&laquo; 처음</a> ";
}

// 이전
if($prevPage > 1 ) {
	echo "<a href='?page=$prevPage'>&lsaquo; 이전</a> ";
}

// 현재 페이지 중심으로 ±2개만 출력
$start = max(1, $page - 2);
$end = min($totalPages, $page + 2);
for ($i = $start; $i <= $end; $i++) {
    $active = ($i == $page) ? "style='font-weight:bold; text-decoration:underline;'" : "";
    echo "<a href='?page=$i' $active>$i</a> ";
}

// 다음
if($page < $nextPage ) {
	echo "<a href='?page=$nextPage'>다음 &rsaquo;</a> ";
}

// 끝으로
if($page < $lastPage ) {
	echo "<a href='?page=$lastPage'>끝 &raquo;</a>";
}
echo "</nav>";

 if ($rowCount < $perPage) {
		echo "<div style='width:100%; text-align:center; color:#459; font-size:11px; font-weight:900;' ><br>다른 예배영상을 보시려면<br> <a href='https://www.youtube.com/inhappy91/live' target='_blank'>행복한교회 유튜브채널로 바로 이동</a>하세요. </div>";			 
 }


function get_yoil($date){
    $arr = array("일", "월", "화", "수", "목", "금", "토");
    return $arr[date("w", strtotime($date))];
}

////////////////////////////////////////
// 가져온 영상  보여주기오기 (끝)
///////////////////////////////////////


function create_ytable ()  {
	global $db_conn;
	$table_nm = "youtube_info";
	$sql = "SHOW TABLES LIKE '".$table_nm."'";
	$result = mysqli_query($db_conn, $sql);
	if ($result->num_rows < 1) {
		$make_table= "CREATE TABLE `xmcs`.`".$table_nm."` ( `videoid` VARCHAR(30) NOT NULL COMMENT '비디오ID' , `videotitle` VARCHAR(200) NULL COMMENT '	제목' , `thumbnail` VARCHAR(200) NULL COMMENT '썸네일주소' , `videodate` datetime NULL COMMENT '업로드일자' , `up_date` TIMESTAMP(6) NULL COMMENT '업데이트 일자' , PRIMARY KEY (`videoid`)) ENGINE = InnoDB CHARSET=utf8 COLLATE utf8_general_ci COMMENT = '유튜브영상 정보';	";
	     mysqli_query($db_conn, $make_table);
	    echo "테이블 '$table_nm'을 생성했습니다.";
	}
}

function check_youtube ($videoid)  {
	global $db_conn;
	$qry_check= "SELECT COUNT(videoid) cnt FROM youtube_info WHERE videoid =  '".$videoid."'";
    $res =  mysqli_query($db_conn, $qry_check);
	$obj = $res->fetch_object();
	RETURN $obj->cnt;
}


?>


