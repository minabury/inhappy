<?php
# D:\htdocs\modules\youtubearchive\youtubearchive.controller.php
date_default_timezone_set('Asia/Seoul');

class youtubearchiveController extends youtubearchive
{
    protected $debug_messages = array();

    protected function convertToSeoulTime($publishedAt)
    {
        if (!$publishedAt) {
            return '';
        }

        try {
            $dt = new DateTime($publishedAt, new DateTimeZone('UTC'));
            $dt->setTimezone(new DateTimeZone('Asia/Seoul'));
            return $dt->format('Y-m-d H:i:s');
        } catch (Exception $e) {
            return '';
        }
    }

    protected function makeTitlePrefix($title)
    {
        $title = trim((string)$title);
        if ($title === '') {
            return '';
        }

        $title = str_replace('▣', '', $title);

        if (preg_match('/\d{4}-\d{2}-\d{2}/', $title, $matches)) {
            return $matches[0];
        }

        return '';
    }

    protected function isDebugEnabled()
    {
        $oModel = getModel('youtubearchive');
        $config = $oModel->getConfig();
        return (isset($config->debug_mode) && $config->debug_mode === 'Y');
    }

    protected function isAdmin()
    {
        $logged_info = Context::get('logged_info');
        return ($logged_info && isset($logged_info->is_admin) && $logged_info->is_admin === 'Y');
    }

    protected function logDebug($message)
    {
        if (!$this->isDebugEnabled()) {
            return;
        }

        $line = '[' . date('Y-m-d H:i:s') . '] [YOUTUBEARCHIVE] ' . $message;
        $this->debug_messages[] = $line;

        $log_dir = 'd:/work/mina/log/';
        $log_file = $log_dir . 'youtubearchive.log';

        if (!is_dir($log_dir)) {
            @mkdir($log_dir, 0755, true);
        }

        @file_put_contents($log_file, $line . PHP_EOL, FILE_APPEND);
    }

    public function getDebugMessages()
    {
        return $this->debug_messages;
    }

    protected function parseAllowedChannelIds($raw)
    {
        $raw = str_replace(array("\r\n", "\r"), "\n", (string)$raw);
        $raw = str_replace(',', "\n", $raw);
        $parts = explode("\n", $raw);

        $ids = array();
        foreach ($parts as $part) {
            $part = trim($part);
            if ($part !== '') {
                $ids[] = $part;
            }
        }

        return array_values(array_unique($ids));
    }

    protected function isWithinDaysLimit($published_at, $days_limit)
    {
        $days_limit = (int)$days_limit;
        if ($days_limit <= 0 || empty($published_at)) {
            return true;
        }

        $published_ts = strtotime($published_at);
        if (!$published_ts) {
            return false;
        }

        $diff_seconds = time() - $published_ts;
        return ($diff_seconds <= ($days_limit * 86400));
    }

    protected function isShortsCandidate($title, $description)
    {
        $text = mb_strtolower($title . ' ' . $description, 'UTF-8');
        return (mb_strpos($text, '#shorts') !== false || mb_strpos($text, 'shorts') !== false);
    }

    protected function detectLive($title, $description)
    {
        $text = mb_strtolower($title . ' ' . $description, 'UTF-8');

        if (mb_strpos($text, 'live') !== false) return true;
        if (mb_strpos($text, '실시간') !== false) return true;
        if (mb_strpos($text, '생중계') !== false) return true;

        return false;
    }

    protected function calcMatchScore($title, $description, $config)
    {
        $haystack = $title . "\n" . $description;

        $match1 = ($config->title_filter_1 !== '' && mb_strpos($haystack, $config->title_filter_1) !== false);
        $match2 = ($config->title_filter_2 !== '' && mb_strpos($haystack, $config->title_filter_2) !== false);
        $match3 = ($config->title_filter_3 !== '' && mb_strpos($haystack, $config->title_filter_3) !== false);

        $score = 0;
        if ($match1) $score++;
        if ($match2) $score++;
        if ($match3) $score++;

        return array(
            'score' => $score,
            'match1' => $match1,
            'match2' => $match2,
            'match3' => $match3,
        );
    }

    public function refreshVideos($forced = false)
    {
        if ($this->isDebugEnabled()) {
            $this->debug_messages = array();
        }

        $oModel = getModel('youtubearchive');
        $config = $oModel->getConfig();

        $allowed_channel_ids = $this->parseAllowedChannelIds($config->allowed_channel_ids);
        $min_match_score = (int)$config->min_match_score;
        if ($min_match_score < 1) $min_match_score = 1;
        if ($min_match_score > 3) $min_match_score = 3;

        $this->logDebug('refreshVideos() start');
        $this->logDebug('forced=' . ($forced ? 'Y' : 'N'));
        $this->logDebug('api_key=' . (empty($config->api_key) ? '[EMPTY]' : '[SET]'));
        $this->logDebug('target_keyword=' . $config->target_keyword);
        $this->logDebug('max_results=' . (int)$config->max_results);
        $this->logDebug('title_filter_1=' . $config->title_filter_1);
        $this->logDebug('title_filter_2=' . $config->title_filter_2);
        $this->logDebug('title_filter_3=' . $config->title_filter_3);
        $this->logDebug('include_live_keyword=' . $config->include_live_keyword);
        $this->logDebug('min_match_score=' . $min_match_score);
        $this->logDebug('allowed_channel_ids=' . implode(',', $allowed_channel_ids));
        $this->logDebug('days_limit=' . (int)$config->days_limit);
        $this->logDebug('exclude_shorts=' . $config->exclude_shorts);
        $this->logDebug('content_mode=' . $config->content_mode);

        if (empty($config->api_key)) {
            $this->logDebug('API key is empty');
            return new BaseObject(-1, 'API key is not configured');
        }

        $params = array(
            'key'        => $config->api_key,
            'part'       => 'snippet',
            'q'          => $config->target_keyword,
            'order'      => 'date',
            'maxResults' => (int)$config->max_results,
            'type'       => 'video',
        );

        $url = 'https://www.googleapis.com/youtube/v3/search?' . http_build_query($params);
        $this->logDebug('API URL=' . $url);

        $response = FileHandler::getRemoteResource($url, null, 10, 'GET', 'application/json');

        if (!$response) {
            $this->logDebug('YouTube API request failed: empty response');
            return new BaseObject(-1, 'YouTube API request failed');
        }

        $data = json_decode($response);
        if (!$data) {
            $this->logDebug('json_decode failed');
            return new BaseObject(-1, 'Invalid YouTube API response');
        }

        if (isset($data->error)) {
            $this->logDebug('API error=' . json_encode($data->error));
            return new BaseObject(-1, 'YouTube API error');
        }

        if (!isset($data->items) || !is_array($data->items)) {
            $this->logDebug('API items missing or invalid');
            return new BaseObject(-1, 'Invalid YouTube API response');
        }

        $insert_count = 0;
        $skip_count = 0;

        foreach ($data->items as $idx => $item) {
            if (empty($item->id->videoId)) {
                $skip_count++;
                continue;
            }

            $videoid = trim($item->id->videoId);
            $title = isset($item->snippet->title) ? trim($item->snippet->title) : '';
            $description = isset($item->snippet->description) ? trim($item->snippet->description) : '';
            $channelId = isset($item->snippet->channelId) ? trim($item->snippet->channelId) : '';
            $publishedAt = isset($item->snippet->publishedAt) ? trim($item->snippet->publishedAt) : '';
            $publishTime = $this->convertToSeoulTime($publishedAt);
            $thumbnail = 'https://i.ytimg.com/vi/' . $videoid . '/mqdefault.jpg';

            if ($videoid === '' || $title === '') {
                $skip_count++;
                continue;
            }

            if (!$this->isWithinDaysLimit($publishedAt, $config->days_limit)) {
                $skip_count++;
                continue;
            }

            if (!empty($allowed_channel_ids) && !in_array($channelId, $allowed_channel_ids)) {
                $skip_count++;
                continue;
            }

            $is_shorts = $this->isShortsCandidate($title, $description);
            if ($config->exclude_shorts === 'Y' && $is_shorts) {
                $skip_count++;
                continue;
            }

            $is_live = $this->detectLive($title, $description);
            if ($config->content_mode === 'live_only' && !$is_live) {
                $skip_count++;
                continue;
            }
            if ($config->content_mode === 'vod_only' && $is_live) {
                $skip_count++;
                continue;
            }

            $score_data = $this->calcMatchScore($title, $description, $config);
            $score = $score_data['score'];

            if (!$is_live && $score < $min_match_score) {
                $skip_count++;
                continue;
            }

            if ($this->existsVideo($videoid)) {
                $skip_count++;
                continue;
            }

            $args = new stdClass();
            $args->videoid = $videoid;
            $args->videotitle = str_replace('.', '-', $title);
            $args->title_prefix = $this->makeTitlePrefix($args->videotitle);
            $args->thumbnail = $thumbnail;
            $args->videodate = $publishTime;

            $insert_output = executeQuery('youtubearchive.insertYoutubeArchiveItem', $args);

            if ($insert_output && $insert_output->toBool()) {
                $insert_count++;
            } else {
                $msg = ($insert_output && method_exists($insert_output, 'getMessage')) ? $insert_output->getMessage() : 'unknown';
                $this->logDebug('[' . $idx . '] insert failed: ' . $msg);
            }
        }

        $this->logDebug('refreshVideos() end');
        $this->logDebug('insert_count=' . $insert_count);
        $this->logDebug('skip_count=' . $skip_count);

        Context::set('youtubearchive_debug_messages', $this->debug_messages);

        return new BaseObject();
    }

    public function procYoutubearchiveRefreshFromFront()
    {
        if (!$this->isAdmin()) {
            return new BaseObject(-1, '관리자만 가능합니다.');
        }

        $output = $this->refreshVideos(true);

        if (!$output || !$output->toBool()) {
            return $output ? $output : new BaseObject(-1, '갱신 실패');
        }

        $this->setMessage('success_updated');
        $this->setRedirectUrl(getNotEncodedUrl('', 'mid', Context::get('mid'), 'page', Context::get('page'), 'VideoTitleLike', Context::get('VideoTitleLike')));
    }

    public function procYoutubearchiveInsertItem()
    {
        if (!$this->isAdmin()) {
            return new BaseObject(-1, '관리자만 가능합니다.');
        }

        $args = new stdClass();
        $args->videoid = trim((string)Context::get('videoid'));
        $args->videotitle = trim((string)Context::get('videotitle'));
        $args->title_prefix = $this->makeTitlePrefix($args->videotitle);
        $args->thumbnail = trim((string)Context::get('thumbnail'));
        $args->videodate = trim((string)Context::get('videodate'));

        if ($args->videoid === '' || $args->videotitle === '') {
            return new BaseObject(-1, '필수값이 비었습니다.');
        }

        if ($this->existsVideo($args->videoid)) {
            return new BaseObject(-1, '이미 존재하는 videoid입니다.');
        }

        $output = executeQuery('youtubearchive.insertYoutubeArchiveItem', $args);
        if (!$output || !$output->toBool()) {
            return $output ? $output : new BaseObject(-1, '저장 실패');
        }

        $this->setMessage('success_registed');
        $this->setRedirectUrl(getNotEncodedUrl('', 'mid', Context::get('mid'), 'page', Context::get('page'), 'VideoTitleLike', Context::get('VideoTitleLike')));
    }

    public function procYoutubearchiveUpdateItem()
    {
        if (!$this->isAdmin()) {
            return new BaseObject(-1, '관리자만 가능합니다.');
        }

        $args = new stdClass();
        $args->videoid = trim((string)Context::get('videoid'));
        $args->videotitle = trim((string)Context::get('videotitle'));
        $args->title_prefix = $this->makeTitlePrefix($args->videotitle);
        $args->thumbnail = trim((string)Context::get('thumbnail'));
        $args->videodate = trim((string)Context::get('videodate'));
        $args->up_date = trim((string)Context::get('up_date'));

        if ($args->videoid === '') {
            return new BaseObject(-1, 'videoid가 없습니다.');
        }

        $output = executeQuery('youtubearchive.updateYoutubeArchiveItem', $args);
        if (!$output || !$output->toBool()) {
            return $output ? $output : new BaseObject(-1, '수정 실패');
        }

        $this->setMessage('success_updated');
        $this->setRedirectUrl(getNotEncodedUrl('', 'mid', Context::get('mid'), 'page', Context::get('page'), 'VideoTitleLike', Context::get('VideoTitleLike')));
    }

    public function procYoutubearchiveDeleteItem()
    {
        if (!$this->isAdmin()) {
            return new BaseObject(-1, '관리자만 가능합니다.');
        }

        $args = new stdClass();
        $args->videoid = trim((string)Context::get('videoid'));

        if ($args->videoid === '') {
            return new BaseObject(-1, 'videoid가 없습니다.');
        }

        $output = executeQuery('youtubearchive.deleteYoutubeArchiveItem', $args);
        if (!$output || !$output->toBool()) {
            return $output ? $output : new BaseObject(-1, '삭제 실패');
        }

        $this->setMessage('success_deleted');
        $this->setRedirectUrl(getNotEncodedUrl('', 'mid', Context::get('mid'), 'page', Context::get('page'), 'VideoTitleLike', Context::get('VideoTitleLike')));
    }

    protected function existsVideo($videoid)
    {
        $args = new stdClass();
        $args->videoid = $videoid;

        $output = executeQuery('youtubearchive.getYoutubeArchiveItemByVideoid', $args);

        if (!$output || !$output->toBool()) {
            return false;
        }

        return !empty($output->data);
    }
}