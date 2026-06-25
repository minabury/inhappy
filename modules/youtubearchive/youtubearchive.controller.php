<?php
# D:\htdocs\modules\youtubearchive\youtubearchive.controller.php
date_default_timezone_set('Asia/Seoul');

class youtubearchiveController extends youtubearchive
{
    protected $debug_messages = array();
    protected $last_refresh_result = array();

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

        $oModel = getModel('youtubearchive');
        $config = $oModel->getConfig();
        $keywords = $this->parseList(isset($config->title_prefix_keywords) ? $config->title_prefix_keywords : '');
        if (!$keywords) {
            $keywords = array('간증', '주일설교', '주일1부예배', '주일2부예배', '수요기도회', '새벽기도회', '호산나찬양대', '할렐루야찬양대');
        }

        if (mb_strpos($title, '주일연합목장예배', 0, 'UTF-8') !== false) {
            return '주일1부예배';
        }

        $compact_title = preg_replace('/[\s\[\]\(\)▣|｜ㅣ\/\\\\,ㆍ·.-]+/u', '', $title);
        foreach ($keywords as $keyword) {
            $compact_keyword = preg_replace('/\s+/u', '', $keyword);
            if ($compact_keyword !== '' && mb_strpos($compact_title, $compact_keyword, 0, 'UTF-8') !== false) {
                return $keyword;
            }
        }

        $normalized = str_replace(array('▣', '[', ']', '(', ')'), ' ', $title);
        $segments = preg_split('/\s*(?:\||｜|ㅣ|\/|\\\\|,|ㆍ|·)\s*|\s{2,}/u', $normalized, -1, PREG_SPLIT_NO_EMPTY);
        $candidate = isset($segments[1]) ? trim($segments[1]) : '';

        if ($candidate !== '') {
            foreach ($keywords as $keyword) {
                if (mb_strpos($candidate, $keyword, 0, 'UTF-8') !== false) {
                    return $keyword;
                }
            }
        }

        foreach ($keywords as $keyword) {
            if (mb_strpos($title, $keyword, 0, 'UTF-8') !== false) {
                return $keyword;
            }
        }

        return '';
    }

    protected function parseList($raw)
    {
        $raw = str_replace(array("\r\n", "\r"), "\n", (string)$raw);
        $raw = str_replace(',', "\n", $raw);
        $parts = explode("\n", $raw);

        $items = array();
        foreach ($parts as $part) {
            $part = trim($part);
            if ($part !== '') {
                $items[] = $part;
            }
        }

        return array_values(array_unique($items));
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

        $this->writeLog($message);
    }

    protected function writeLog($message)
    {
        $line = '[' . date('Y-m-d H:i:s') . '] [YOUTUBEARCHIVE] ' . $message;
        $this->debug_messages[] = $line;

        $log_dir = 'd:/work/mina/log/';
        $log_file = $log_dir . 'youtubearchive.log';

        if (!is_dir($log_dir)) {
            @mkdir($log_dir, 0755, true);
        }

        @file_put_contents($log_file, $line . PHP_EOL, FILE_APPEND);

        $cache_log_file = './files/cache/youtubearchive.log';
        @file_put_contents($cache_log_file, $line . PHP_EOL, FILE_APPEND);
    }

    protected function writeProcessLog($message)
    {
        $log_dir = 'D:/work/mina/log/';
        $log_file = $log_dir . 'log.txt';
        $max_size = 1048576;
        $max_files = 5;

        if (!is_dir($log_dir)) {
            @mkdir($log_dir, 0755, true);
        }

        if (file_exists($log_file) && filesize($log_file) >= $max_size) {
            for ($i = $max_files - 1; $i >= 1; $i--) {
                $src = $log_file . '.' . $i;
                $dst = $log_file . '.' . ($i + 1);
                if (file_exists($src)) {
                    if ($i + 1 > $max_files) {
                        @unlink($src);
                    } else {
                        @rename($src, $dst);
                    }
                }
            }
            @rename($log_file, $log_file . '.1');
        }

        $line = '[' . date('Y-m-d H:i:s') . '] [YOUTUBEARCHIVE RUN] ' . $message;
        @file_put_contents($log_file, $line . PHP_EOL, FILE_APPEND);
    }

    public function getDebugMessages()
    {
        return $this->debug_messages;
    }

    protected function parseAllowedChannelIds($raw)
    {
        return $this->parseList($raw);
    }

    protected function fetchYoutubeJson($endpoint, $params)
    {
        $url = 'https://www.googleapis.com/youtube/v3/' . $endpoint . '?' . http_build_query($params);
        $this->logDebug('API URL=' . $url);

        $response = FileHandler::getRemoteResource($url, null, 10, 'GET', 'application/json');
        if (!$response) {
            $this->logDebug('YouTube API request failed: empty response');
            return null;
        }

        $data = json_decode($response);
        if (!$data) {
            $this->logDebug('json_decode failed');
            return null;
        }

        if (isset($data->error)) {
            $this->logDebug('API error=' . json_encode($data->error));
            return null;
        }

        return $data;
    }

    protected function parseChannelSources($raw)
    {
        $sources = $this->parseList($raw);
        $result = array();

        foreach ($sources as $source) {
            $source = trim($source);
            if ($source === '') {
                continue;
            }

            if (preg_match('!youtube\.com/(?:channel/)?(UC[0-9A-Za-z_-]+)!', $source, $matches)) {
                $source = $matches[1];
            } elseif (preg_match('!youtube\.com/@([^/?#]+)!', $source, $matches)) {
                $source = '@' . $matches[1];
            } elseif (preg_match('/^[A-Za-z0-9_-]+$/', $source)) {
                $source = '@' . $source;
            }

            $result[] = $source;
        }

        return array_values(array_unique($result));
    }

    protected function resolveChannelIds($config)
    {
        $sources = $this->parseChannelSources($config->target_keyword . "\n" . $config->channel_url . "\n@inhappy9191\n@inhappy9192\n@inhappy9193\n@대전유성행복한교회");
        $ids = $this->parseAllowedChannelIds($config->allowed_channel_ids);

        foreach ($sources as $source) {
            if (preg_match('/^UC[0-9A-Za-z_-]+$/', $source)) {
                $ids[] = $source;
                continue;
            }

            if (strpos($source, '@') === 0) {
                $data = $this->fetchYoutubeJson('channels', array(
                    'key' => $config->api_key,
                    'part' => 'id',
                    'forHandle' => $source,
                ));

                if ($data && !empty($data->items[0]->id)) {
                    $ids[] = trim($data->items[0]->id);
                    continue;
                }

                $data = $this->fetchYoutubeJson('channels', array(
                    'key' => $config->api_key,
                    'part' => 'id',
                    'forHandle' => ltrim($source, '@'),
                ));

                if ($data && !empty($data->items[0]->id)) {
                    $ids[] = trim($data->items[0]->id);
                    continue;
                }
            }

            $data = $this->fetchYoutubeJson('search', array(
                'key' => $config->api_key,
                'part' => 'snippet',
                'q' => $source,
                'type' => 'channel',
                'maxResults' => 1,
            ));

            if ($data && !empty($data->items[0]->id->channelId)) {
                $ids[] = trim($data->items[0]->id->channelId);
            }
        }

        return array_values(array_unique($ids));
    }

    protected function getUploadsPlaylistId($channel_id, $api_key)
    {
        $data = $this->fetchYoutubeJson('channels', array(
            'key' => $api_key,
            'part' => 'contentDetails',
            'id' => $channel_id,
        ));

        if ($data && !empty($data->items[0]->contentDetails->relatedPlaylists->uploads)) {
            return trim($data->items[0]->contentDetails->relatedPlaylists->uploads);
        }

        return '';
    }

    protected function fetchUploadItems($channel_id, $config, $max_results, $published_after)
    {
        $playlist_id = $this->getUploadsPlaylistId($channel_id, $config->api_key);
        if ($playlist_id === '') {
            $this->logDebug('uploads playlist not found for channelId=' . $channel_id);
            return array();
        }

        $items = array();
        $page_token = '';
        $max_pages = 20;
        $page = 0;

        do {
            $params = array(
                'key' => $config->api_key,
                'part' => 'snippet',
                'playlistId' => $playlist_id,
                'maxResults' => $max_results,
            );
            if ($page_token !== '') {
                $params['pageToken'] = $page_token;
            }

            $data = $this->fetchYoutubeJson('playlistItems', $params);
            if (!$data || !isset($data->items) || !is_array($data->items)) {
                break;
            }

            $stop = false;
            foreach ($data->items as $item) {
                $publishedAt = isset($item->snippet->publishedAt) ? trim($item->snippet->publishedAt) : '';
                if ($published_after !== '' && $publishedAt !== '' && strtotime($publishedAt) < strtotime($published_after)) {
                    $stop = true;
                    break;
                }

                if (empty($item->snippet->resourceId->videoId)) {
                    continue;
                }

                $normalized = new stdClass();
                $normalized->id = new stdClass();
                $normalized->id->videoId = trim($item->snippet->resourceId->videoId);
                $normalized->snippet = $item->snippet;
                $normalized->snippet->channelId = $channel_id;
                $items[] = $normalized;
            }

            if ($stop) {
                break;
            }

            $page_token = isset($data->nextPageToken) ? trim($data->nextPageToken) : '';
            $page++;
        } while ($page_token !== '' && $page < $max_pages);

        return $items;
    }

    protected function ensureInsertableTable()
    {
        $oDB = DB::getInstance();
        $table = Context::getDBInfo()->prefix . 'youtubearchive_items';

        try {
            $result = $oDB->query("SHOW COLUMNS FROM `{$table}`");
            if (!$result) {
                return;
            }

            $rows = $oDB->fetch($result);
            if (!is_array($rows)) {
                $rows = $rows ? array($rows) : array();
            }

            $columns = array();
            foreach ($rows as $row) {
                $field = is_object($row) ? $row->Field : (isset($row['Field']) ? $row['Field'] : '');
                if ($field !== '') {
                    $columns[$field] = $row;
                }
            }

            if (isset($columns['videogroup'])) {
                $oDB->query("ALTER TABLE `{$table}` MODIFY `videogroup` varchar(155) NOT NULL DEFAULT ''");
            } else {
                $oDB->query("ALTER TABLE `{$table}` ADD `videogroup` varchar(155) NOT NULL DEFAULT '' AFTER `videodate`");
            }

            if (isset($columns['title_prefix'])) {
                $oDB->query("UPDATE `{$table}` SET `videogroup` = `title_prefix` WHERE (`videogroup` = '' OR `videogroup` IS NULL) AND `title_prefix` IS NOT NULL AND `title_prefix` <> ''");
            }

            if (isset($columns['videoDESC'])) {
                $oDB->query("ALTER TABLE `{$table}` MODIFY `videoDESC` varchar(500) NOT NULL DEFAULT ''");
            } else {
                $oDB->query("ALTER TABLE `{$table}` ADD `videoDESC` varchar(500) NOT NULL DEFAULT '' AFTER `videogroup`");
            }

            if (!isset($columns['regdate'])) {
                $oDB->query("ALTER TABLE `{$table}` ADD `regdate` datetime DEFAULT NULL AFTER `videoDESC`");
            }

            if (isset($columns['isshow'])) {
                $oDB->query("ALTER TABLE `{$table}` MODIFY `isshow` varchar(1) NOT NULL DEFAULT 'Y'");
            } else {
                $oDB->query("ALTER TABLE `{$table}` ADD `isshow` varchar(1) NOT NULL DEFAULT 'Y' AFTER `videoDESC`");
            }

            $oDB->query("UPDATE `{$table}` SET `isshow` = 'Y' WHERE `isshow` IS NULL OR `isshow` NOT IN ('Y', 'N')");
        } catch (Exception $e) {
            $this->writeLog('table default normalization failed: ' . $e->getMessage());
        }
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
        $config->content_mode = 'all';
        $config->days_limit = 730;

        $channel_ids = array();

        if ($forced) {
            $this->writeLog('manual refreshVideos() start');
        }
        $this->logDebug('refreshVideos() start');
        $this->logDebug('forced=' . ($forced ? 'Y' : 'N'));
        $this->logDebug('api_key=' . (empty($config->api_key) ? '[EMPTY]' : '[SET]'));
        $this->logDebug('target_keyword=' . $config->target_keyword);
        $this->logDebug('max_results=' . (int)$config->max_results);
        $this->logDebug('title_prefix_keywords=' . $config->title_prefix_keywords);
        $this->logDebug('include_live_keyword=' . $config->include_live_keyword);
        $this->logDebug('channel_sources=' . $config->target_keyword);
        $this->logDebug('days_limit=' . (int)$config->days_limit);
        $this->logDebug('exclude_shorts=' . $config->exclude_shorts);
        $this->logDebug('content_mode=' . $config->content_mode);

        if (empty($config->api_key)) {
            $this->logDebug('API key is empty');
            if ($forced) {
                $this->writeLog('manual refresh failed: API key is empty');
            }
            return new BaseObject(-1, 'API key is not configured');
        }

        $this->ensureInsertableTable();

        $max_results = (int)$config->max_results;
        if ($max_results < 1) $max_results = 30;
        if ($max_results > 50) $max_results = 50;

        $published_after = '';
        if ((int)$config->days_limit > 0) {
            $published_after = gmdate('Y-m-d\TH:i:s\Z', time() - ((int)$config->days_limit * 86400));
        }

        $channel_ids = $this->resolveChannelIds($config);
        $this->logDebug('channel_ids=' . implode(',', $channel_ids));

        if (!$channel_ids) {
            $this->logDebug('No channel IDs resolved. Fallback to keyword search.');
        }

        $all_items = array();
        foreach ($channel_ids as $channel_id) {
            $channel_items = $this->fetchUploadItems($channel_id, $config, $max_results, $published_after);
            $this->logDebug('fetched upload items channelId=' . $channel_id . ' count=' . count($channel_items));

            foreach ($channel_items as $item) {
                $all_items[] = $item;
            }
        }

        if (!$all_items && trim((string)$config->target_keyword) !== '') {
            $params = array(
                'key' => $config->api_key,
                'part' => 'snippet',
                'q' => $config->target_keyword,
                'order' => 'date',
                'maxResults' => $max_results,
                'type' => 'video',
            );
            if ($published_after !== '') {
                $params['publishedAfter'] = $published_after;
            }

            $data = $this->fetchYoutubeJson('search', $params);

            if ($data && isset($data->items) && is_array($data->items)) {
                foreach ($data->items as $item) {
                    $all_items[] = $item;
                }
            }
        }

        if ($forced) {
            $this->writeLog('manual refresh fetched item count=' . count($all_items));
        }

        if (!$all_items) {
            if ($forced) {
                $this->writeLog('manual refresh failed: no items from YouTube API');
            }
            return new BaseObject(-1, 'YouTube API에서 가져온 영상이 없습니다.');
        }

        $insert_count = 0;
        $skip_count = 0;
        $update_count = 0;
        $fail_count = 0;

        foreach ($all_items as $idx => $item) {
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

            $args = new stdClass();
            $args->videoid = $videoid;
            $args->videotitle = str_replace('.', '-', $title);
            $args->videogroup = $this->makeTitlePrefix($args->videotitle);
            $args->thumbnail = $thumbnail;
            $args->videodesc = mb_substr($description, 0, 500, 'UTF-8');
            $args->isshow = 'Y';
            $args->videodate = $publishTime;
            $args->regdate = date('Y-m-d H:i:s');

            if ($args->videogroup === '') {
                $args->videogroup = '기타';
            }

            if ($this->existsVideo($videoid)) {
                if ($this->syncExistingVideo($args)) {
                    $update_count++;
                } else {
                    $fail_count++;
                }
                $skip_count++;
                continue;
            }

            $insert_output = executeQuery('youtubearchive.insertYoutubeArchiveItem', $args);

            if ($insert_output && $insert_output->toBool()) {
                $insert_count++;
            } else {
                $fail_count++;
                $msg = ($insert_output && method_exists($insert_output, 'getMessage')) ? $insert_output->getMessage() : 'unknown';
                $this->logDebug('[' . $idx . '] insert failed: ' . $msg);
                if ($forced) {
                    $this->writeLog('insert failed videoid=' . $videoid . ' message=' . $msg);
                }
            }
        }

        $this->logDebug('refreshVideos() end');
        $this->logDebug('insert_count=' . $insert_count);
        $this->logDebug('update_count=' . $update_count);
        $this->logDebug('skip_count=' . $skip_count);
        $this->logDebug('fail_count=' . $fail_count);
        $this->last_refresh_result = array(
            'insert' => $insert_count,
            'update' => $update_count,
            'skip' => $skip_count,
            'fail' => $fail_count,
        );
        if ($forced) {
            $this->writeLog('manual refresh result insert=' . $insert_count . ', update=' . $update_count . ', skip=' . $skip_count . ', fail=' . $fail_count);
        }

        Context::set('youtubearchive_debug_messages', $this->debug_messages);

        if ($insert_count === 0 && $update_count === 0 && $fail_count > 0) {
            return new BaseObject(-1, '영상 저장 중 오류가 발생했습니다. files/cache/youtubearchive.log를 확인하세요.');
        }

        return new BaseObject();
    }

    public function procYoutubearchiveRunRefresh()
    {
        Context::setResponseMethod('JSON');

        if (Context::get('run') !== 'Y') {
            $this->writeProcessLog('blocked: missing run=Y ip=' . (defined('RX_CLIENT_IP') ? RX_CLIENT_IP : ($_SERVER['REMOTE_ADDR'] ?? '')));
            return new BaseObject(-1, 'run=Y 파라미터가 있을 때만 영상 가져오기를 실행합니다.');
        }

        $started_at = microtime(true);
        $this->writeProcessLog('start ip=' . (defined('RX_CLIENT_IP') ? RX_CLIENT_IP : ($_SERVER['REMOTE_ADDR'] ?? '')));
        $output = $this->refreshVideos(true);
        if (!$output || !$output->toBool()) {
            $message = ($output && method_exists($output, 'getMessage')) ? $output->getMessage() : '갱신 실패';
            $elapsed = round(microtime(true) - $started_at, 3);
            $this->writeProcessLog('fail elapsed=' . $elapsed . 's message=' . $message);
            return $output ? $output : new BaseObject(-1, '갱신 실패');
        }

        $elapsed = round(microtime(true) - $started_at, 3);
        $result = $this->last_refresh_result ?: array('insert' => 0, 'update' => 0, 'skip' => 0, 'fail' => 0);
        $this->writeProcessLog('success elapsed=' . $elapsed . 's insert=' . $result['insert'] . ' update=' . $result['update'] . ' skip=' . $result['skip'] . ' fail=' . $result['fail']);

        $this->add('result', 'success');
        $this->add('message', 'success_updated');
        $this->add('insert_count', $result['insert']);
        $this->add('update_count', $result['update']);
        $this->add('skip_count', $result['skip']);
        $this->add('fail_count', $result['fail']);
        $this->add('elapsed_seconds', $elapsed);
        return new BaseObject();
    }

    public function procYoutubearchiveRefreshFromFront()
    {
        $this->setMessage('YouTube API refresh is disabled on front pages. DB-only view is used.');
        $this->setRedirectUrl(getNotEncodedUrl('', 'mid', Context::get('mid'), 'page', Context::get('page'), 'VideoTitleLike', Context::get('VideoTitleLike')));
        return;

        if (!$this->isAdmin()) {
            return new BaseObject(-1, '관리자만 가능합니다.');
        }

        $output = null;

        if (!$output || !$output->toBool()) {
            return $output ? $output : new BaseObject(-1, '갱신 실패');
        }

        $this->setMessage('success_updated');
        $this->setRedirectUrl(getNotEncodedUrl('', 'mid', Context::get('mid'), 'page', Context::get('page'), 'VideoTitleLike', Context::get('VideoTitleLike')));
    }

    public function procYoutubearchiveSetVideoGroup()
    {
        $_SESSION['youtubearchive_videogroup'] = trim((string)Context::get('VideoGroup'));

        $video_title_like = trim((string)Context::get('VideoTitleLike'));
        $redirect_url = getNotEncodedUrl('', 'mid', Context::get('mid'));
        if ($video_title_like !== '') {
            $redirect_url = getNotEncodedUrl('', 'mid', Context::get('mid'), 'VideoTitleLike', $video_title_like);
        }

        $this->setRedirectUrl($redirect_url);
    }

    public function procYoutubearchiveInsertItem()
    {
        if (!$this->isAdmin()) {
            return new BaseObject(-1, '관리자만 가능합니다.');
        }

        $this->ensureInsertableTable();

        $args = new stdClass();
        $args->videoid = trim((string)Context::get('videoid'));
        $args->videotitle = trim((string)Context::get('videotitle'));
        $args->videogroup = $this->makeTitlePrefix($args->videotitle);
        if ($args->videogroup === '') {
            $args->videogroup = '기타';
        }
        $args->thumbnail = trim((string)Context::get('thumbnail'));
        $args->videodesc = mb_substr(trim((string)Context::get('videodesc')), 0, 500, 'UTF-8');
        $args->isshow = Context::get('isshow') === 'N' ? 'N' : 'Y';
        $args->videodate = trim((string)Context::get('videodate'));
        $args->regdate = trim((string)Context::get('regdate'));
        if ($args->regdate === '') {
            $args->regdate = date('Y-m-d H:i:s');
        }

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

        $this->ensureInsertableTable();

        $args = new stdClass();
        $args->videoid = trim((string)Context::get('videoid'));
        $args->videotitle = trim((string)Context::get('videotitle'));
        $args->videogroup = $this->makeTitlePrefix($args->videotitle);
        if ($args->videogroup === '') {
            $args->videogroup = '기타';
        }
        $args->thumbnail = trim((string)Context::get('thumbnail'));
        $args->videodesc = mb_substr(trim((string)Context::get('videodesc')), 0, 500, 'UTF-8');
        $args->isshow = Context::get('isshow') === 'N' ? 'N' : 'Y';
        $args->videodate = trim((string)Context::get('videodate'));
        $args->regdate = trim((string)Context::get('regdate'));
        if ($args->regdate === '') {
            $args->regdate = date('Y-m-d H:i:s');
        }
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

    protected function syncExistingVideo($args)
    {
        $output = executeQuery('youtubearchive.updateYoutubeArchiveItemPrefix', $args);
        if (!$output || !$output->toBool()) {
            $msg = ($output && method_exists($output, 'getMessage')) ? $output->getMessage() : 'unknown';
            $this->logDebug('existing video sync failed: ' . $args->videoid . ' / ' . $msg);
            return false;
        }

        return true;
    }
}
