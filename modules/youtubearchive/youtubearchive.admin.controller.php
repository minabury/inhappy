<?php
#D:\htdocs\modules\youtubearchive\youtubearchive.admin.controller.php

class youtubearchiveAdminController extends youtubearchive
{
    public function procYoutubearchiveAdminInsertConfig()
    {
        $config = new stdClass();

        $config->api_key = trim((string)Context::get('api_key'));
        $config->target_keyword = trim((string)Context::get('target_keyword'));
        $config->channel_url = trim((string)Context::get('channel_url'));

        $config->max_results = (int)Context::get('max_results');
        $config->items_per_page = (int)Context::get('items_per_page');

        $config->refresh_start = trim((string)Context::get('refresh_start'));
        $config->refresh_end = trim((string)Context::get('refresh_end'));
        $config->weekday_only = Context::get('weekday_only') === 'Y' ? 'Y' : 'N';

        $config->title_filter_1 = trim((string)Context::get('title_filter_1'));
        $config->title_filter_2 = trim((string)Context::get('title_filter_2'));
        $config->title_filter_3 = trim((string)Context::get('title_filter_3'));
        $config->include_live_keyword = trim((string)Context::get('include_live_keyword'));

        $config->min_match_score = (int)Context::get('min_match_score');
        $config->allowed_channel_ids = trim((string)Context::get('allowed_channel_ids'));
        $config->days_limit = (int)Context::get('days_limit');
        $config->exclude_shorts = Context::get('exclude_shorts') === 'Y' ? 'Y' : 'N';
        $config->content_mode = trim((string)Context::get('content_mode'));
        $config->debug_mode = Context::get('debug_mode') === 'N' ? 'N' : 'Y';

        if ($config->max_results < 1) $config->max_results = 30;
        if ($config->items_per_page < 1) $config->items_per_page = 12;
        if ($config->refresh_start === '') $config->refresh_start = '05:00';
        if ($config->refresh_end === '') $config->refresh_end = '11:00';
        if ($config->min_match_score < 1) $config->min_match_score = 1;
        if ($config->min_match_score > 3) $config->min_match_score = 3;
        if ($config->days_limit < 0) $config->days_limit = 0;

        if (!in_array($config->content_mode, array('all', 'live_only', 'vod_only'))) {
            $config->content_mode = 'all';
        }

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
	    if (Context::get('after_save_refresh') === 'Y') {
	        $oController = getController('youtubearchive');
	        $oController->refreshVideos(true);
	    }

        $this->setMessage('success_updated');
        $this->setRedirectUrl(getNotEncodedUrl('', 'module', 'admin', 'act', 'dispYoutubearchiveAdminConfig'));
    }

    public function procYoutubearchiveAdminRefreshVideos()
    {
        $oController = getController('youtubearchive');
        $output = $oController->refreshVideos(true);

        if (!$output->toBool()) {
            return $output;
        }

        $this->setMessage('success_updated');
        $this->setRedirectUrl(getNotEncodedUrl('', 'module', 'admin', 'act', 'dispYoutubearchiveAdminConfig'));
    }
}