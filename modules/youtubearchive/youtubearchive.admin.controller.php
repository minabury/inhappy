<?php
#D:\htdocs\modules\youtubearchive\youtubearchive.admin.controller.php

class youtubearchiveAdminController extends youtubearchive
{
    protected function writeRefreshLog($message)
    {
        $line = '[' . date('Y-m-d H:i:s') . '] [YOUTUBEARCHIVE REFRESH] ' . $message;
        @file_put_contents('./files/cache/youtubearchive.log', $line . PHP_EOL, FILE_APPEND);
    }

    protected function deleteExistingRefreshSchedule()
    {
        try {
            $oDB = \Rhymix\Framework\DB::getInstance();
            $oDB->query(
                'DELETE FROM task_schedule WHERE task_type = ? AND handler = ?',
                array('interval', 'new youtubearchiveController()->runScheduledRefresh')
            );
        } catch (Throwable $e) {
            $this->writeRefreshLog('delete old schedule failed: ' . $e->getMessage());
        }
    }

    public function procYoutubearchiveAdminInsertConfig()
    {
        $config = new stdClass();

        $config->api_key = trim((string)Context::get('api_key'));
        $config->target_keyword = trim((string)Context::get('target_keyword'));
        $config->channel_url = trim((string)Context::get('channel_url'));

        $config->max_results = (int)Context::get('max_results');
        $config->items_per_page = 6;

        $config->refresh_start = trim((string)Context::get('refresh_start'));
        $config->refresh_end = trim((string)Context::get('refresh_end'));
        $config->weekday_only = Context::get('weekday_only') === 'Y' ? 'Y' : 'N';

        $config->title_filter_1 = trim((string)Context::get('title_filter_1'));
        $config->title_filter_2 = trim((string)Context::get('title_filter_2'));
        $config->title_filter_3 = trim((string)Context::get('title_filter_3'));
        $config->title_prefix_keywords = trim((string)Context::get('title_prefix_keywords'));
        $config->include_live_keyword = trim((string)Context::get('include_live_keyword'));

        $config->min_match_score = (int)Context::get('min_match_score');
        $config->allowed_channel_ids = trim((string)Context::get('allowed_channel_ids'));
        $config->days_limit = 730;
        $config->exclude_shorts = Context::get('exclude_shorts') === 'Y' ? 'Y' : 'N';
        $config->content_mode = 'all';
        $config->debug_mode = Context::get('debug_mode') === 'N' ? 'N' : 'Y';

        if ($config->max_results < 1) $config->max_results = 30;
        if ($config->max_results > 50) $config->max_results = 50;
        if ($config->items_per_page < 1) $config->items_per_page = 12;
        if ($config->refresh_start === '') $config->refresh_start = '05:00';
        if ($config->refresh_end === '') $config->refresh_end = '11:00';
        if ($config->min_match_score < 1) $config->min_match_score = 1;
        if ($config->min_match_score > 3) $config->min_match_score = 3;
        if ($config->days_limit < 0) $config->days_limit = 0;

        if (!in_array($config->content_mode, array('all', 'live_only', 'vod_only'))) {
            $config->content_mode = 'all';
        }

        $this->deleteExistingRefreshSchedule();

        $oModuleController = getController('module');
        $oModuleController->insertModuleConfig('youtubearchive', $config);

        // 디버그 로그 사용 안함 저장 시 기존 로그파일 삭제
	    if ($config->debug_mode !== 'Y') {
	        $log_file = 'd:/work/mina/log/youtubearchive.log';
	        if (file_exists($log_file)) {
	            @unlink($log_file);
	        }
	    }

	    // 저장 후 영상 가져오기 실행 여부
	    if (Context::get('after_save_refresh') === 'Y' && Context::get('run') === 'Y') {
	        $oController = getController('youtubearchive');
	        $oController->refreshVideos(true);
	    }

        $this->setMessage('success_updated');
        $this->setRedirectUrl(getNotEncodedUrl('', 'module', 'admin', 'act', 'dispYoutubearchiveAdminConfig'));
    }

    public function procYoutubearchiveAdminRefreshVideos()
    {
        if (Context::get('run') !== 'Y') {
            return new BaseObject(-1, 'run=Y 파라미터가 있을 때만 영상 가져오기를 실행합니다.');
        }

        $this->deleteExistingRefreshSchedule();

        $oController = getController('youtubearchive');
        $output = $oController->refreshVideos(true);

        if (!$output->toBool()) {
            return $output;
        }

        $this->setMessage('success_updated');
        $this->setRedirectUrl(getNotEncodedUrl('', 'module', 'admin', 'act', 'dispYoutubearchiveAdminConfig'));
    }
}
