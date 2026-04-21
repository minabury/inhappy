$oDB = DB::getInstance();

$sql = "

CREATE TABLE IF NOT EXISTS xe_youtubearchive_items (
    videoid varchar(32) NOT NULL,
    videotitle varchar(255) NOT NULL,
    title_prefix varchar(20) DEFAULT NULL,
    thumbnail varchar(255) DEFAULT NULL,
    videodate datetime DEFAULT NULL,
    up_date datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (videoid),
    KEY idx_videodate (videodate),
    KEY idx_up_date (up_date),
    KEY idx_title_prefix_up_date (title_prefix, up_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4

";

$oDB->query($sql);


#TO Be ... #

$sql = "

CREATE TABLE IF NOT EXISTS xe_youtubearchive_items (
    videoid varchar(32) NOT NULL, /* 유튜브 VideoId */
    videotitle varchar(255) NOT NULL, /*유튜브 제목 */ 
    title_prefix varchar(20) DEFAULT NULL, /* 유튜브 제목의 날자 */ 
    thumbnail varchar(255) DEFAULT NULL, /* 유튜브 썸네일 링크 */
    videodate datetime DEFAULT NULL, /* 유튜브등록일 */
	videogroup varchar(155) NOT NULL, /*영상 분류 */	
	videoDESC varchar(500) NOT NULL, /*영상설명 */	
    regdate datetime DEFAULT NULL, /*스트리밍 개시일시 */
    up_date datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (videoid),
    KEY idx_videodate (videodate),
    KEY idx_up_date (up_date),
    KEY idx_title_prefix_up_date (title_prefix, up_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4

";


videoid,    videotitle,    thumbnail,    videodate