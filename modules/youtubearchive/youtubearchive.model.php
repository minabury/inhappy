<?php
# D:\htdocs\modules\youtubearchive\youtubearchive.model.php

class youtubearchiveModel extends youtubearchive
{
    protected function isDebugEnabled()
    {
        $config = $this->getConfig();
        return (isset($config->debug_mode) && $config->debug_mode === 'Y');
    }

    protected function ytaLog($msg)
    {
        if (!$this->isDebugEnabled()) {
            return;
        }

        $log_file = './files/cache/youtubearchive.log';

        if (is_array($msg) || is_object($msg)) {
            $msg = print_r($msg, true);
        }

        $line = '[' . date('Y-m-d H:i:s') . '] [MODEL] ' . $msg . PHP_EOL;
        @file_put_contents($log_file, $line, FILE_APPEND);
    }

    public function getConfig()
    {
        $oModuleModel = getModel('module');
        $config = $oModuleModel->getModuleConfig('youtubearchive');

        if (!$config) {
            $config = new stdClass();
        }

        if (!isset($config->api_key)) $config->api_key = '';
        if (!isset($config->target_keyword)) $config->target_keyword = '새벽기도회 대전유성 행복한교회';
        if (!isset($config->channel_url)) $config->channel_url = 'https://www.youtube.com/@inhappy91';
        if (!isset($config->max_results)) $config->max_results = 30;
        if (!isset($config->items_per_page)) $config->items_per_page = 12;

        if (!isset($config->refresh_start)) $config->refresh_start = '05:00';
        if (!isset($config->refresh_end)) $config->refresh_end = '11:00';
        if (!isset($config->weekday_only)) $config->weekday_only = 'N';

        if (!isset($config->title_filter_1)) $config->title_filter_1 = '새벽기도회';
        if (!isset($config->title_filter_2)) $config->title_filter_2 = '행복한교회';
        if (!isset($config->title_filter_3)) $config->title_filter_3 = '▣';
        if (!isset($config->include_live_keyword)) $config->include_live_keyword = 'LIVE';

        if (!isset($config->min_match_score)) $config->min_match_score = 1;
        if (!isset($config->allowed_channel_ids)) $config->allowed_channel_ids = '';
        if (!isset($config->days_limit)) $config->days_limit = 0;
        if (!isset($config->exclude_shorts)) $config->exclude_shorts = 'N';
        if (!isset($config->content_mode)) $config->content_mode = 'all';
        if (!isset($config->debug_mode)) $config->debug_mode = 'N';

        return $config;
    }

    public function shouldRefresh($config)
    {
        $now = date('H:i');
        $weekday = date('w');

        $refresh_start = isset($config->refresh_start) ? $config->refresh_start : '05:00';
        $refresh_end = isset($config->refresh_end) ? $config->refresh_end : '11:00';
        $weekday_only = isset($config->weekday_only) ? $config->weekday_only : 'N';

        if ($weekday_only === 'Y' && ($weekday == 0 || $weekday == 6)) {
            return false;
        }

        return ($now >= $refresh_start && $now <= $refresh_end);
    }

    protected function escapeString($str)
    {
        return str_replace(
            array("\\", "\0", "\n", "\r", "'", '"', "\x1a"),
            array("\\\\", "\\0", "\\n", "\\r", "\\'", '\\"', "\\Z"),
            $str
        );
    }

    /**
     * VideoTitleLike 에서 ▣ 제거 후 YYYY-MM-DD 추출
     * 예: ▣2026-03-16(월) | 새벽기도회  -> 2026-03-16
     */
    protected function extractDatePrefix($text)
    {
        $text = trim((string)$text);
        if ($text === '') {
            return '';
        }

        $text = str_replace('▣', '', $text);

        if (preg_match('/\d{4}-\d{2}-\d{2}/', $text, $matches)) {
            return $matches[0];
        }

        return '';
    }

    protected function buildWhereSql($video_title_like = '', $title_prefix = '')
    {
        $conditions = array();

        $video_title_like = trim((string)$video_title_like);
        $title_prefix = trim((string)$title_prefix);

        if ($video_title_like !== '') {
            $escaped_like = $this->escapeString($video_title_like);
            $conditions[] = "videotitle LIKE '%{$escaped_like}%'";
        }

        if ($title_prefix !== '') {
            $escaped_prefix = $this->escapeString($title_prefix);
            $conditions[] = "title_prefix = '{$escaped_prefix}'";
        }

        if (!count($conditions)) {
            return '';
        }

        return ' WHERE ' . implode(' AND ', $conditions) . ' ';
    }

    public function getItems($page = 1, $video_title_like = '')
    {
        $config = $this->getConfig();

        $per_page = (int)$config->items_per_page;
        if ($per_page < 1) {
            $per_page = 12;
        }

        $page = (int)$page;
        if ($page < 1) {
            $page = 1;
        }

        $offset = ($page - 1) * $per_page;

        $oDB = DB::getInstance();
        $table = Context::getDBInfo()->prefix . 'youtubearchive_items';

        $video_title_like = trim((string)$video_title_like);

        // VideoTitleLike 안에서 날짜를 추출해 title_prefix 조건에도 같이 사용
        $title_prefix = $this->extractDatePrefix($video_title_like);

        $where_sql = $this->buildWhereSql($video_title_like, $title_prefix);

        $count_sql = "SELECT COUNT(*) AS cnt FROM `{$table}` {$where_sql}";
        $this->ytaLog('count_sql=' . $count_sql);

        $count_result = $oDB->query($count_sql);

        $total_count = 0;
        if ($count_result) {
            $count_data = $oDB->fetch($count_result);

            if (is_array($count_data) && isset($count_data['cnt'])) {
                $total_count = (int)$count_data['cnt'];
            } elseif (is_object($count_data) && isset($count_data->cnt)) {
                $total_count = (int)$count_data->cnt;
            }
        }

        $sql = sprintf(
            "SELECT videoid, videotitle, title_prefix, thumbnail, videodate, up_date
             FROM `%s`
             %s
             ORDER BY title_prefix DESC, up_date DESC
             LIMIT %d, %d",
            $table,
            $where_sql,
            $offset,
            $per_page
        );

        $this->ytaLog('list_sql=' . $sql);

        $result = $oDB->query($sql);

        $items = array();

        if ($result) {
            $rows = $oDB->fetch($result);

            if (is_array($rows)) {
                foreach ($rows as $row) {
                    if (is_object($row)) {
                        $items[] = $row;
                    } elseif (is_array($row)) {
                        $item = new stdClass();
                        $item->videoid = isset($row['videoid']) ? $row['videoid'] : '';
                        $item->videotitle = isset($row['videotitle']) ? $row['videotitle'] : '';
                        $item->title_prefix = isset($row['title_prefix']) ? $row['title_prefix'] : '';
                        $item->thumbnail = isset($row['thumbnail']) ? $row['thumbnail'] : '';
                        $item->videodate = isset($row['videodate']) ? $row['videodate'] : '';
                        $item->up_date = isset($row['up_date']) ? $row['up_date'] : '';
                        $items[] = $item;
                    }
                }
            } elseif (is_object($rows)) {
                $items[] = $rows;
            }
        }

        $total_page = ($total_count > 0) ? (int)ceil($total_count / $per_page) : 1;

        $this->ytaLog('VideoTitleLike=' . $video_title_like);
        $this->ytaLog('title_prefix_filter=' . $title_prefix);
        $this->ytaLog('total_count=' . $total_count);
        $this->ytaLog('total_page=' . $total_page);
        $this->ytaLog('item_count=' . count($items));

        return array(
            'items' => $items,
            'total_count' => $total_count,
            'total_page' => $total_page,
            'page' => $page,
            'per_page' => $per_page,
        );
    }
}

