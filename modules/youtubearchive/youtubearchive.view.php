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
        $oController = getController('youtubearchive');

        $config = $oModel->getConfig();

        $debug_messages = array();
        $should_refresh = $oModel->shouldRefresh($config);

        if ($this->isDebugEnabled()) {
            $this->ytaLog('dispYoutubearchiveIndex start');
        }

        if ($should_refresh) {
            $output = $oController->refreshVideos();

            if (method_exists($oController, 'getDebugMessages')) {
                $debug_messages = $oController->getDebugMessages();
            }

            if (!$output || !$output->toBool()) {
                $debug_messages[] = '[VIEW] refreshVideos() returned error';
                if ($output && method_exists($output, 'getMessage')) {
                    $debug_messages[] = '[VIEW] message=' . $output->getMessage();
                }
            } else {
                $debug_messages[] = '[VIEW] refreshVideos() success';
            }
        } else {
            $debug_messages[] = '[VIEW] shouldRefresh() = false';
            $debug_messages[] = '[VIEW] refresh skipped';
            $debug_messages[] = '[VIEW] current time=' . date('Y-m-d H:i:s');
            $debug_messages[] = '[VIEW] refresh_start=' . $config->refresh_start;
            $debug_messages[] = '[VIEW] refresh_end=' . $config->refresh_end;
            $debug_messages[] = '[VIEW] weekday_only=' . $config->weekday_only;
        }

        $page = (int)Context::get('page');
        if ($page < 1) {
            $page = 1;
        }

        $video_title_like = trim((string)Context::get('VideoTitleLike'));

        $data = $oModel->getItems($page, $video_title_like);

        $debug_messages[] = '[VIEW] VideoTitleLike=' . $video_title_like;
        $debug_messages[] = '[VIEW] total_count=' . $data['total_count'];
        $debug_messages[] = '[VIEW] page=' . $data['page'];
        $debug_messages[] = '[VIEW] total_page=' . $data['total_page'];
        $debug_messages[] = '[VIEW] item_count_on_page=' . count($data['items']);

		$is_admin = false;
		$logged_info = Context::get('logged_info');
		if ($logged_info && isset($logged_info->is_admin) && $logged_info->is_admin === 'Y') {
		    $is_admin = true;
		}
		
        Context::set('yt_items', $data['items']);
        Context::set('page', $data['page']);
        Context::set('total_page', $data['total_page']);
        Context::set('total_count', $data['total_count']);
        Context::set('channel_url', $config->channel_url);
        Context::set('VideoTitleLike', $video_title_like);
        Context::set('youtubearchive_debug_messages', $debug_messages);
		Context::set('is_admin', $is_admin);		

        $this->printDebugToConsole($debug_messages);

        $this->setTemplateFile('list');
    }
}