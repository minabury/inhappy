<?php
# D:\htdocs\modules\youtubearchive\youtubearchive.view.php

class youtubearchiveView extends youtubearchive
{
    protected function ytaLog($msg)
    {
        $log_file = './files/cache/youtubearchive.log';

        if (is_array($msg) || is_object($msg)) {
            $msg = print_r($msg, true);
        }

        $line = '[' . date('Y-m-d H:i:s') . '] [VIEW] ' . $msg . PHP_EOL;
        @file_put_contents($log_file, $line, FILE_APPEND);
    }

    public function init()
    {
        $skin = 'default';

        if (!empty($this->module_info->skin)) {
            $skin = $this->module_info->skin;
        }

        $template_path = sprintf('%sskins/%s/', $this->module_path, $skin);
        $this->setTemplatePath($template_path);
    }

    protected function isDebugEnabled()
    {
        $oModel = getModel('youtubearchive');
        $config = $oModel->getConfig();
        return (isset($config->debug_mode) && $config->debug_mode === 'Y');
    }

    protected function printDebugToConsole($messages)
    {
        if (!$this->isDebugEnabled()) {
            return;
        }

        if (!is_array($messages) || !count($messages)) {
            return;
        }

        $safe_json = json_encode(array_values($messages));
        $script = '<script>
            try {
                console.group("youtubearchive debug");
                var logs = ' . $safe_json . ';
                for (var i = 0; i < logs.length; i++) {
                    console.log(logs[i]);
                }
                console.groupEnd();
            } catch (e) {}
        </script>';

        Context::addHtmlFooter($script);
    }

    public function dispYoutubearchiveIndex()
    {
        $oModel = getModel('youtubearchive');

        $config = $oModel->getConfig();

        $debug_messages = array();

        if ($this->isDebugEnabled()) {
            $this->ytaLog('dispYoutubearchiveIndex start');
        }

        $debug_messages[] = '[VIEW] DB-only mode: refreshVideos() skipped';
        $debug_messages[] = '[VIEW] current time=' . date('Y-m-d H:i:s');

        $page = (int)Context::get('page');
        if ($page < 1) {
            $page = 1;
        }

        $video_title_like = trim((string)Context::get('VideoTitleLike'));
        $default_videogroup = $this->getDefaultVideoGroupByMid((string)Context::get('mid'));
        $has_saved_videogroup = isset($_SESSION['youtubearchive_videogroup']);
        $videogroup = trim((string)Context::get('VideoGroup'));
        if ($videogroup === '') {
            $videogroup = trim((string)Context::get('TitlePrefix'));
        }
        if ($videogroup === '' && $default_videogroup !== '') {
            $videogroup = $default_videogroup;
        }
        if ($videogroup === '' && $has_saved_videogroup) {
            $videogroup = trim((string)$_SESSION['youtubearchive_videogroup']);
        }
        if ($videogroup === '' && !$has_saved_videogroup) {
            $videogroup = '주일설교';
        }
        if ($videogroup !== '') {
            $_SESSION['youtubearchive_videogroup'] = $videogroup;
        }

        $page_title = ($videogroup !== '') ? $videogroup : $this->module_info->browser_title;
        if ($page_title !== '') {
	        if ($page_title == '기타') {
	            $page_title = '특별예배';
			}
            $this->module_info->browser_title = $page_title;
            Context::set('module_info', $this->module_info);
            Context::setBrowserTitle($page_title);
        }

		$is_admin = false;
		$logged_info = Context::get('logged_info');
		if ($logged_info && isset($logged_info->is_admin) && $logged_info->is_admin === 'Y') {
		    $is_admin = true;
		}

        $data = $oModel->getItems($page, $video_title_like, $videogroup, $is_admin);
        foreach ($data['items'] as $item) {
            $item->videotitle_display = $this->normalizeVideoTitleForDisplay($item->videotitle);
        }

        $debug_messages[] = '[VIEW] VideoTitleLike=' . $video_title_like;
        $debug_messages[] = '[VIEW] VideoGroup=' . $videogroup;
        $debug_messages[] = '[VIEW] total_count=' . $data['total_count'];
        $debug_messages[] = '[VIEW] page=' . $data['page'];
        $debug_messages[] = '[VIEW] total_page=' . $data['total_page'];
        $debug_messages[] = '[VIEW] item_count_on_page=' . count($data['items']);
		
        Context::set('yt_items', $data['items']);
        Context::set('page', $data['page']);
        Context::set('total_page', $data['total_page']);
        $page_block_size = 10;
        $page_block_start = ((int)(($data['page'] - 1) / $page_block_size) * $page_block_size) + 1;
        $page_block_end = min($data['total_page'], $page_block_start + $page_block_size - 1);
        Context::set('page_block_start', $page_block_start);
        Context::set('page_block_end', $page_block_end);
        Context::set('total_count', $data['total_count']);
        Context::set('channel_url', $config->channel_url);
        Context::set('VideoTitleLike', $video_title_like);
        Context::set('VideoGroup', $videogroup);
        Context::set('title_prefix_keywords', preg_split('/\s*,\s*|\r\n|\r|\n/u', trim((string)$config->title_prefix_keywords), -1, PREG_SPLIT_NO_EMPTY));
        Context::set('youtubearchive_debug_messages', $debug_messages);
		Context::set('is_admin', $is_admin);		

        $this->printDebugToConsole($debug_messages);

        $this->setTemplateFile('list');
    }

    protected function getDefaultVideoGroupByMid($mid)
    {
        $map = array(
            'youtubearchive1' => '주일설교',			
            'youtubearchive_sermon' => '주일설교',			
            'youtubearchive_sunday1' => '주일1부예배',
            'youtubearchive_sunday2' => '주일2부예배',
            'youtubearchive_wednesday' => '수요기도회',
            'youtubearchive_dawn' => '새벽기도회',
            'youtubearchive_hosanna' => '호산나찬양대',
            'youtubearchive_hallelujah' => '할렐루야찬양대',
            'youtubearchive_etc' => '기타',
        );

        return isset($map[$mid]) ? $map[$mid] : '';
    }

    protected function normalizeVideoTitleForDisplay($title)
    {
        $title = (string)$title;
        $title = str_replace('▣', '', $title);
        $title = str_replace(' | 대전유성', '', $title);
        $title = str_replace(', 대전유성', '', $title);
        $title = str_replace('대전유성', '', $title);
        $title = str_replace('행복한교회', '', $title);
        $title = str_replace(' | ', ', ', $title);
        $title = str_replace('주일1부예배', '주일연합목장예배(1부)', $title);
        $title = str_replace('주일2부예배', '주일연합목장예배(2부)', $title);
        $title = preg_replace('/,\s*$/u', '', $title);
        $title = $this->reorderChoirTitleForDisplay($title);

        return trim($title);
    }

    protected function reorderChoirTitleForDisplay($title)
    {
        $pattern = '/^(.+?),\s*(호산나찬양대|할렐루야찬양대),\s*(.+)$/u';
        if (preg_match($pattern, $title, $matches)) {
            return trim($matches[1]) . ', ' . trim($matches[3]) . ', ' . trim($matches[2]);
        }

        return $title;
    }
}
