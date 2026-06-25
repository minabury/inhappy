$oDB = DB::getInstance();

$sql = "

CREATE TABLE IF NOT EXISTS xe_youtubearchive_items (
    videoid varchar(32) NOT NULL,
    videotitle varchar(255) NOT NULL,
    title_prefix varchar(20) DEFAULT NULL,
    thumbnail varchar(255) DEFAULT NULL,
    videodate datetime DEFAULT NULL,
    videogroup varchar(155) NOT NULL DEFAULT '',
    videodesc varchar(500) NOT NULL DEFAULT '',
    isshow varchar(1) NOT NULL DEFAULT 'Y',
    regdate datetime DEFAULT NULL,
    up_date datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (videoid),
    KEY idx_isshow (isshow),
    KEY idx_videodate (videodate),
    KEY idx_up_date (up_date),
    KEY idx_videogroup_up_date (videogroup, up_date),
    KEY idx_title_prefix_up_date (title_prefix, up_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4

";

$oDB->query($sql);


#TO Be ... #

$sql = "

CREATE TABLE IF NOT EXISTS xe_youtubearchive_items (
    videoid varchar(32) NOT NULL COMMENT '유튜브 VideoId',
    videotitle varchar(255) NOT NULL COMMENT '유튜브 제목',
    title_prefix varchar(20) DEFAULT NULL COMMENT '유튜브 제목의 날짜',
    thumbnail varchar(255) DEFAULT NULL COMMENT '유튜브 썸네일 링크',
    videodate datetime DEFAULT NULL COMMENT '유튜브 등록일',
    videogroup varchar(155) DEFAULT NULL COMMENT '영상 분류',
    videodesc varchar(500) DEFAULT NULL COMMENT '영상 설명',
    isshow varchar(1) NOT NULL DEFAULT 'Y' COMMENT 'Y:보이기 N:감추기',
    regdate datetime DEFAULT NULL COMMENT '스트리밍 개시일시',
    up_date datetime NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '업데이트 일시',

    PRIMARY KEY (videoid),

    KEY idx_isshow (isshow),
    KEY idx_videogroup (videogroup),
    KEY idx_videodate (videodate),
    KEY idx_up_date (up_date),

    KEY idx_videogroup_up_date (videogroup, up_date),
    KEY idx_title_prefix_up_date (title_prefix, up_date)

) ENGINE=InnoDB
DEFAULT CHARSET=utf8mb4
COMMENT='유튜브 아카이브 영상 목록';

";


Table_Name:
xe_youtubearchive_items 

Columns: 
videoid varchar(32) NOT NULL COMMENT '유튜브 VideoId',
videotitle varchar(255) NOT NULL COMMENT '유튜브 제목',
title_prefix varchar(20) DEFAULT NULL COMMENT '유튜브 제목의 날짜',
thumbnail varchar(255) DEFAULT NULL COMMENT '유튜브 썸네일 링크',
videodate datetime DEFAULT NULL COMMENT '유튜브 등록일',
videogroup varchar(155) DEFAULT NULL COMMENT '영상 분류',
videodesc varchar(500) DEFAULT NULL COMMENT '영상 설명',
isshow varchar(1) NOT NULL DEFAULT 'Y' COMMENT 'Y:보이기 N:감추기',
regdate datetime DEFAULT NULL COMMENT '스트리밍 개시일시',
up_date datetime NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '업데이트 일시',