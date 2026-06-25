<?php
# D:\htdocs\modules\youtubearchive\youtubearchive.class.php

class youtubearchive extends ModuleObject
{
    public function moduleInstall()
    {
        $this->createTables();
        return $this->createDefaultInstance();
    }

    public function checkUpdate()
    {
        $oDB = DB::getInstance();
        $prefix = Context::getDBInfo()->prefix;
        $table = $prefix . 'youtubearchive_items';

        // 테이블이 없으면 업데이트 필요
        if (!$oDB->isTableExists($table)) {
            return true;
        }

        // 기본 모듈 인스턴스가 없으면 업데이트 필요
        $oModuleModel = getModel('module');
        $module_info = $oModuleModel->getModuleInfoByMid('youtubearchive');

        if (!$module_info || empty($module_info->module_srl)) {
            return true;
        }

        return false;
    }

    public function moduleUpdate()
    {
        $this->createTables();
        return $this->createDefaultInstance();
    }

    public function recompileCache()
    {
    }

    protected function createDefaultInstance()
    {
        $oModuleController = getController('module');
        $oModuleModel = getModel('module');
        $module_info = $oModuleModel->getModuleInfoByMid('youtubearchive');

        if (!$module_info || empty($module_info->module_srl)) {
            $args = new stdClass();
            $args->module = 'youtubearchive';
            $args->mid = 'youtubearchive';
            $args->browser_title = '유튜브 아카이브';
            $oModuleController->insertModule($args);
        }

        return new BaseObject();
    }

    protected function createTables()
    {
        $oDB = DB::getInstance();
        $prefix = Context::getDBInfo()->prefix;
        $table = $prefix . 'youtubearchive_items';

        // 확인용 로그
        error_log('[youtubearchive] createTables start: ' . $table);

        if ($oDB->isTableExists($table)) {
            error_log('[youtubearchive] table already exists');
            return;
        }

        error_log('[youtubearchive] table not exists, creating...');

        $query = "
            CREATE TABLE `{$table}` (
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

        $output = $oDB->query($query);

        error_log('[youtubearchive] create result: ' . print_r($output, true));
    }
}
