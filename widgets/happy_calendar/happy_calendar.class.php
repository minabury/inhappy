<?php
/**
 * widgets/happy_calendar/happy_calendar.class.php
 * 최종 통합본
 *
 * 반영 내용
 * 1) memorial_data.title(=subject AS title) -> $ev->type = 'memorial'
 * 2) lunar_data.memo                        -> $ev->type = 'memo'
 * 3) tbl_events.title                       -> $ev->type = 'event'
 *
 * 표시 순서
 * 1순위 memorial
 * 2순위 memo
 * 3순위 event(및 auto)
 *
 * 추가 반영
 * - holiday_rules 테이블 기반 공휴일/대체휴일 계산
 * - lunar_data 에서 설/추석/부처님오신날 실제 양력 날짜 조회
 * - official holiday 는 holiday_rules 기준으로 표시
 * - lunar_data.memo 는 일반 memo 및 보조 데이터로 유지
 * - 동일 날짜의 공식 공휴일과 lunar_data.memo 중복 표시 방지
 */

class happy_calendar extends WidgetHandler
{
    // ===== 유틸 =====

    private function h($s)
    {
        return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
    }

    private function mmdd($ymd)
    {
        return date('m-d', strtotime($ymd));
    }

    private function wday($ymd)
    {
        return (int)date('w', strtotime($ymd)); // 0=일 ... 6=토
    }

    private function isWeekend($ymd)
    {
        $w = $this->wday($ymd);
        return ($w === 0 || $w === 6);
    }

    private function isSunday($ymd)
    {
        return ($this->wday($ymd) === 0);
    }

    private function isSaturday($ymd)
    {
        return ($this->wday($ymd) === 6);
    }

    private function ymdAddDays($ymd, $days)
    {
        return date('Y-m-d', strtotime($ymd . ' ' . (int)$days . ' day'));
    }

    private function normalizeText($s)
    {
        $s = trim((string)$s);
        $s = strip_tags($s);
        $s = str_replace(["\xC2\xA0", '　', ' '], '', $s);
        return $s;
    }

    // memo 문자열 분리: <br>, <br/>, <br />, 개행 혼합 대응
    private function splitMemoParts($memo_raw)
    {
        $s = (string)$memo_raw;
        $s = str_replace(["\r\n", "\r"], "\n", $s);
        $s = preg_replace('/<br\s*\/?>/i', "\n", $s);
        $parts = explode("\n", $s);

        $out = [];
        foreach ($parts as $p) {
            $p = trim($p);
            if ($p === '') continue;
            $out[] = $p;
        }
        return $out;
    }

    // 해당 날짜(mmdd)에 “공휴일/국경일/대체휴일”이 이미 있으면 true
    private function hasHolidayOrSubstitute($events_by_mmdd, $mmdd, $targetHolidayTitles)
    {
        if (!isset($events_by_mmdd[$mmdd]) || !is_array($events_by_mmdd[$mmdd])) return false;

        foreach ($events_by_mmdd[$mmdd] as $e) {
            $t = trim((string)($e->title ?? ''));
            if ($t === '') continue;

            if ($t === '대체휴일' || $t === '대체공휴일') return true;
            if (in_array($t, $targetHolidayTitles, true)) return true;
        }
        return false;
    }

    /**
     * 읽기전용 memo 이벤트 push
     * - type은 반드시 'memo'
     * - css는 'memo'
     */
    private function pushReadOnlyMemoEvent(&$events_by_mmdd, $mmdd, $title, $seq, $type = 'memo', $css = 'memo', $content = '')
    {
        if (!isset($events_by_mmdd[$mmdd])) $events_by_mmdd[$mmdd] = [];

        // 중복 방지(동일 title)
        foreach ($events_by_mmdd[$mmdd] as $e) {
            if ((string)($e->type ?? '') === 'memo' && (string)($e->title ?? '') === (string)$title) return;
        }

        $ev = new stdClass();
        $ev->_seq = (int)$seq;

        $ev->id = 0;
        $ev->type = 'memo';
        $ev->memo = 1;
        $ev->css  = (string)$css;
        $ev->title = (string)$title;
        $ev->content = (string)$content;
        $ev->writer = '';
        $ev->writer_member_srl = 0;
        $ev->can_edit = 0;

        $events_by_mmdd[$mmdd][] = $ev;
    }

    // 셀 표시 순서 강제: memorial -> memo -> event(및 auto)
    private function sortCellEvents(&$events)
    {
        if (!is_array($events) || count($events) <= 1) return;

        $rank = function ($t) {
            $t = (string)$t;
            if ($t === 'memorial') return 2;
            if ($t === 'memo')     return 1;
            return 3; // event, auto 등
        };

        usort($events, function($a, $b) use ($rank) {
            $ra = $rank($a->type ?? '');
            $rb = $rank($b->type ?? '');
            if ($ra !== $rb) return ($ra < $rb) ? -1 : 1;

            $sa = (int)($a->_seq ?? 0);
            $sb = (int)($b->_seq ?? 0);
            if ($sa === $sb) return 0;
            return ($sa < $sb) ? -1 : 1;
        });
    }

    private function pushMonthListItem(&$list, $date, $title, $type, $css, $content, &$seq)
    {
        $title = trim((string)$title);
        if ($title === '') return;

        $seq++;

        $item = array();
        $item['_seq']    = (int)$seq;
        $item['date']    = (string)$date;
        $item['mmdd']    = date('m.d', strtotime($date));
        $item['weekday'] = (int)date('w', strtotime($date));
        $item['title']   = (string)$title;
        $item['type']    = (string)$type;
        $item['css']     = (string)$css;
        $item['content'] = (string)$content;

        $list[] = $item;
    }

    private function sortMonthListItems(&$list)
    {
        if (!is_array($list) || count($list) <= 1) return;

        usort($list, function($a, $b) {
            if ($a['date'] !== $b['date']) {
                return strcmp($a['date'], $b['date']);
            }

            $rankA = 3;
            $rankB = 3;

            if ($a['type'] === 'memorial') $rankA = 1;
            else if ($a['type'] === 'memo') $rankA = 2;

            if ($b['type'] === 'memorial') $rankB = 1;
            else if ($b['type'] === 'memo') $rankB = 2;

            if ($rankA !== $rankB) {
                return ($rankA < $rankB) ? -1 : 1;
            }

            $sa = isset($a['_seq']) ? (int)$a['_seq'] : 0;
            $sb = isset($b['_seq']) ? (int)$b['_seq'] : 0;
            if ($sa === $sb) return 0;
            return ($sa < $sb) ? -1 : 1;
        });
    }

    private function buildMonthEventList($dbconn, $year, $month, $event_table)
    {
        $start_date = date("Y-m-01", mktime(0,0,0,$month,1,$year));
        $end_date   = date("Y-m-t",  mktime(0,0,0,$month,1,$year));

        $holiday_rules = $this->loadHolidayRules($dbconn);
        list($officialHolidayMap, $officialHolidayAliasMap) = $this->buildOfficialHolidayMap($dbconn, $year, $holiday_rules);
        $substituteHolidayMap = $this->buildSubstituteMapFromOfficialHolidays($officialHolidayMap);

        $list = array();
        $seq  = 0;

        $sql = "SELECT id, title, content, start
                FROM {$event_table}
                WHERE start BETWEEN ? AND ?
                ORDER BY start ASC, id ASC";
        $stmt = mysqli_prepare($dbconn, $sql);
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "ss", $start_date, $end_date);
            mysqli_stmt_execute($stmt);
            $res = mysqli_stmt_get_result($stmt);

            while ($row = $res ? mysqli_fetch_assoc($res) : null) {
                if (!$row) break;

                $this->pushMonthListItem(
                    $list,
                    $row['start'],
                    $row['title'],
                    'event',
                    'event',
                    isset($row['content']) ? $row['content'] : '',
                    $seq
                );
            }
            mysqli_stmt_close($stmt);
        }

        $sql = "SELECT solar_date, subject AS title
                FROM memorial_data
                WHERE solar_date BETWEEN ? AND ?
                ORDER BY solar_date ASC, id ASC";
        $stmt = mysqli_prepare($dbconn, $sql);
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "ss", $start_date, $end_date);
            mysqli_stmt_execute($stmt);
            $res = mysqli_stmt_get_result($stmt);

            while ($row = $res ? mysqli_fetch_assoc($res) : null) {
                if (!$row) break;

                $title = trim((string)$row['title']);
                if ($title === '') continue;

                $title = preg_replace('/\(([0-9]{2}\.[0-9]{2})~([0-9]{2}\.[0-9]{2})\)/', '(~$2)', $title);

                $this->pushMonthListItem(
                    $list,
                    $row['solar_date'],
                    $title,
                    'memorial',
                    'memorial',
                    '',
                    $seq
                );
            }
            mysqli_stmt_close($stmt);
        }

        foreach ($officialHolidayMap as $solarDate => $items) {
            if ($solarDate < $start_date || $solarDate > $end_date) continue;

            foreach ($items as $item) {
                $title = trim((string)(isset($item['title']) ? $item['title'] : ''));
                if ($title === '') continue;

                $this->pushMonthListItem(
                    $list,
                    $solarDate,
                    $title,
                    'memo',
                    'memo holiday',
                    '',
                    $seq
                );
            }
        }

        $sql = "
            SELECT solar_date, memo
            FROM lunar_data
            WHERE solar_date BETWEEN ? AND ?
              AND memo IS NOT NULL
              AND TRIM(memo) <> ''
            ORDER BY solar_date ASC
        ";
        $stmt = mysqli_prepare($dbconn, $sql);
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "ss", $start_date, $end_date);
            mysqli_stmt_execute($stmt);
            $res = mysqli_stmt_get_result($stmt);

            while ($row = $res ? mysqli_fetch_assoc($res) : null) {
                if (!$row) break;

                $solar = trim((string)$row['solar_date']);
                $memo_raw = trim((string)$row['memo']);
                if ($solar === '' || $memo_raw === '') continue;

                $parts = $this->splitMemoParts($memo_raw);
                foreach ($parts as $p) {
                    if ($this->isOfficialHolidayMemoForDate($solar, $p, $officialHolidayAliasMap)) {
                        continue;
                    }

                    $this->pushMonthListItem(
                        $list,
                        $solar,
                        $p,
                        'memo',
                        'memo',
                        '',
                        $seq
                    );
                }
            }
            mysqli_stmt_close($stmt);
        }

        foreach ($substituteHolidayMap as $subDate => $items) {
            if ($subDate < $start_date || $subDate > $end_date) continue;

            foreach ($items as $sub) {
                $content = trim((string)(isset($sub['origin_title']) ? $sub['origin_title'] : ''));

                $this->pushMonthListItem(
                    $list,
                    $subDate,
                    '대체휴일',
                    'memo',
                    'memo substitute',
                    $content,
                    $seq
                );
            }
        }

        $last_day = (int)date('t', mktime(0,0,0,$month,1,$year));

        $normalize_hc_title = function ($title) {
            $title = strip_tags((string)$title);
            $title = trim($title);
            $title = preg_replace('/\s+/u', '', $title);
            return $title;
        };

        $manual_total_meeting_exists = false;
        foreach ($list as $it) {
            $title_norm = $normalize_hc_title($it['title']);
            if (mb_strpos($title_norm, '총목자모임') !== false && $it['type'] !== 'auto') {
                $manual_total_meeting_exists = true;
                break;
            }
        }

        if (!$manual_total_meeting_exists) {
            $fourth_sunday_day = 0;
            $sun_count = 0;

            for ($d = 1; $d <= $last_day; $d++) {
                if ((int)date('w', mktime(0, 0, 0, $month, $d, $year)) === 0) {
                    $sun_count++;
                    if ($sun_count === 4) {
                        $fourth_sunday_day = $d;
                        break;
                    }
                }
            }

            if ($fourth_sunday_day > 0) {
                $autoDate = sprintf('%04d-%02d-%02d', $year, $month, $fourth_sunday_day);
                $this->pushMonthListItem(
                    $list,
                    $autoDate,
                    '총목자모임',
                    'auto',
                    'auto',
                    '매월 넷째주 고정',
                    $seq
                );
            }
        }

        $manual_daily_fast_exists = false;
        foreach ($list as $it) {
            $title_norm = $normalize_hc_title($it['title']);
            if (mb_strpos($title_norm, '일일특새및공동체금식') !== false && $it['type'] !== 'auto') {
                $manual_daily_fast_exists = true;
                break;
            }
        }

        if (!$manual_daily_fast_exists) {
            $w1 = (int)date('w', mktime(0,0,0,$month,1,$year));
            $offsetToMon = (1 - $w1 + 7) % 7;
            $first_monday_day = 1 + $offsetToMon;

            if ($first_monday_day >= 1 && $first_monday_day <= 7) {
                $autoDate = sprintf('%04d-%02d-%02d', $year, $month, $first_monday_day);

                $this->pushMonthListItem(
                    $list,
                    $autoDate,
                    '일일특새 및 공동체금식',
                    'auto',
                    'auto',
                    '일일 특별새벽기도회 및 공동체금식(매월 첫째주 월요일)',
                    $seq
                );
            }
        }

        $this->sortMonthListItems($list);
        return $list;
    }

    // =========================================================
    // holiday_rules / lunar_data 기반 공휴일 계산
    // =========================================================

    private function loadHolidayRules($dbconn)
    {
        $rules = [];

        $check = @mysqli_query($dbconn, "SHOW TABLES LIKE 'holiday_rules'");
        if (!$check || mysqli_num_rows($check) < 1) {
            return $rules;
        }

        $sql = "SELECT
                    seq_no,
                    calendar_label,
                    holiday_name,
                    solar_lunar,
                    holiday_mmdd,
                    category,
                    duration_days,
                    substitute1,
                    substitute2,
                    substitute3,
                    date_basis,
                    substitute_condition
                FROM holiday_rules
                ORDER BY seq_no ASC";

        $res = mysqli_query($dbconn, $sql);
        if (!$res) return $rules;

        while ($row = mysqli_fetch_assoc($res)) {
            $rules[] = $row;
        }
        mysqli_free_result($res);

        return $rules;
    }

    private function resolveHolidayKind($holidayName, $calendarLabel, $category, $durationDays)
    {
        $name = $this->normalizeText($holidayName . ' ' . $calendarLabel . ' ' . $category);

        if (mb_strpos($name, '3·1절') !== false || mb_strpos($name, '삼일절') !== false) return 'national';
        if (mb_strpos($name, '광복절') !== false) return 'national';
        if (mb_strpos($name, '개천절') !== false) return 'national';
        if (mb_strpos($name, '한글날') !== false) return 'national';

        if (mb_strpos($name, '어린이날') !== false) return 'children';
        if (mb_strpos($name, '부처님오신날') !== false || mb_strpos($name, '석가탄신일') !== false || mb_strpos($name, '석가탄신') !== false) return 'buddha';
        if (mb_strpos($name, '기독탄신일') !== false || mb_strpos($name, '성탄절') !== false) return 'christmas';

        if (mb_strpos($name, '현충일') !== false) return 'memorial_day';
        if (mb_strpos($name, '신정') !== false) return 'new_year_day';

        if (mb_strpos($name, '설날') !== false && (int)$durationDays >= 3) return 'seollal';
        if (mb_strpos($name, '추석') !== false && (int)$durationDays >= 3) return 'chuseok';

        return 'other';
    }

    private function getRuleDisplayTitle($rule, $fallback = '')
    {
        $calendarLabel = trim((string)($rule['calendar_label'] ?? ''));
        $holidayName   = trim((string)($rule['holiday_name'] ?? ''));

        if ($fallback !== '') return $fallback;
        if ($calendarLabel !== '') return $calendarLabel;
        if ($holidayName !== '') return $holidayName;
        return '';
    }

    private function buildOfficialHolidayMap($dbconn, $year, array $rules)
    {
        $map = [];       // Y-m-d => [ item, item ... ]
        $aliasMap = [];  // Y-m-d => [ normalizedTitle => true ]

        foreach ($rules as $rule) {
            $solarLunar   = trim((string)($rule['solar_lunar'] ?? ''));
            $holidayName  = trim((string)($rule['holiday_name'] ?? ''));
            $calendarLabel = trim((string)($rule['calendar_label'] ?? ''));
            $mmdd         = trim((string)($rule['holiday_mmdd'] ?? ''));
            $durationDays = (int)($rule['duration_days'] ?? 1);
            $category     = trim((string)($rule['category'] ?? ''));

            $kind = $this->resolveHolidayKind($holidayName, $calendarLabel, $category, $durationDays);

            if ($solarLunar === '양') {
                $date = sprintf('%04d-%s', $year, $mmdd);
                $displayTitle = $this->getRuleDisplayTitle($rule);

                $item = [
                    'title' => $displayTitle,
                    'kind'  => $kind,
                    'rule'  => $rule,
                    'is_official' => 1
                ];

                if (!isset($map[$date])) $map[$date] = [];
                $map[$date][] = $item;
                $this->appendHolidayAliases($aliasMap, $date, $rule, $displayTitle);
            } else {
                if ($kind === 'buddha') {
                    $date = $this->findBuddhaDate($dbconn, $year);
                    if ($date) {
                        $displayTitle = $this->getRuleDisplayTitle($rule);
                        $item = [
                            'title' => $displayTitle,
                            'kind'  => $kind,
                            'rule'  => $rule,
                            'is_official' => 1
                        ];
                        if (!isset($map[$date])) $map[$date] = [];
                        $map[$date][] = $item;
                        $this->appendHolidayAliases($aliasMap, $date, $rule, $displayTitle);
                    }
                } elseif ($kind === 'seollal') {
                    $dates = $this->findSeollalDates($dbconn, $year);
                    foreach ($dates as $d => $title) {
                        $item = [
                            'title' => $title,
                            'kind'  => $kind,
                            'rule'  => $rule,
                            'is_official' => 1
                        ];
                        if (!isset($map[$d])) $map[$d] = [];
                        $map[$d][] = $item;
                        $this->appendHolidayAliases($aliasMap, $d, $rule, $title);
                    }
                } elseif ($kind === 'chuseok') {
                    $dates = $this->findChuseokDates($dbconn, $year);
                    foreach ($dates as $d => $title) {
                        $item = [
                            'title' => $title,
                            'kind'  => $kind,
                            'rule'  => $rule,
                            'is_official' => 1
                        ];
                        if (!isset($map[$d])) $map[$d] = [];
                        $map[$d][] = $item;
                        $this->appendHolidayAliases($aliasMap, $d, $rule, $title);
                    }
                }
            }
        }

        ksort($map);

        return [$map, $aliasMap];
    }

    private function appendHolidayAliases(&$aliasMap, $date, $rule, $displayTitle)
    {
        if (!isset($aliasMap[$date])) $aliasMap[$date] = [];

        $candidates = [
            $displayTitle,
            (string)($rule['calendar_label'] ?? ''),
            (string)($rule['holiday_name'] ?? '')
        ];

        foreach ($candidates as $t) {
            $n = $this->normalizeText($t);
            if ($n !== '') {
                $aliasMap[$date][$n] = true;
            }
        }

        // 명절 3일 세트 별칭
        $nd = $this->normalizeText($displayTitle);
        if ($nd === '설날전날' || $nd === '설날' || $nd === '설날다음날') {
            $aliasMap[$date][$this->normalizeText('설날')] = true;
        }
        if ($nd === '추석전날' || $nd === '추석' || $nd === '추석다음날') {
            $aliasMap[$date][$this->normalizeText('추석')] = true;
        }
        if ($nd === $this->normalizeText('부처님오신날')) {
            $aliasMap[$date][$this->normalizeText('석가탄신일')] = true;
            $aliasMap[$date][$this->normalizeText('석가탄신')] = true;
        }
        if ($nd === $this->normalizeText('기독탄신일')) {
            $aliasMap[$date][$this->normalizeText('성탄절')] = true;
        }
    }

    private function isOfficialHolidayMemoForDate($solarDate, $memoPart, $officialAliasMap)
    {
        if (!isset($officialAliasMap[$solarDate])) return false;
        $n = $this->normalizeText($memoPart);
        if ($n === '') return false;
        return isset($officialAliasMap[$solarDate][$n]);
    }

private function findBuddhaDate($dbconn, $year)
{
    $sql = "
        SELECT solar_date
        FROM lunar_data
        WHERE YEAR(solar_date)=?
          AND MONTH(lunar_date)=4
          AND DAY(lunar_date)=8
        ORDER BY solar_date ASC
        LIMIT 1
    ";

    $stmt = mysqli_prepare($dbconn, $sql);
    if (!$stmt) return null;

    mysqli_stmt_bind_param($stmt, "i", $year);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    $row = $res ? mysqli_fetch_assoc($res) : null;
    mysqli_stmt_close($stmt);

    return ($row && !empty($row['solar_date'])) ? $row['solar_date'] : null;
}

private function findSeollalDates($dbconn, $year)
{
    $dates = [];

    // 음력 1월 1일의 양력 날짜 찾기
    $sql = "
        SELECT solar_date
        FROM lunar_data
        WHERE YEAR(solar_date)=?
          AND MONTH(lunar_date)=1
          AND DAY(lunar_date)=1
        ORDER BY solar_date ASC
        LIMIT 1
    ";

    $stmt = mysqli_prepare($dbconn, $sql);
    if (!$stmt) return $dates;

    mysqli_stmt_bind_param($stmt, "i", $year);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    $row = $res ? mysqli_fetch_assoc($res) : null;
    mysqli_stmt_close($stmt);

    if (!$row || empty($row['solar_date'])) {
        return $dates;
    }

    $seollal = $row['solar_date'];
    $prev    = date('Y-m-d', strtotime($seollal . ' -1 day'));
    $next    = date('Y-m-d', strtotime($seollal . ' +1 day'));

    $dates[$prev]    = '설연휴';
    $dates[$seollal] = '설날';
    $dates[$next]    = '설연휴';

    ksort($dates);
    return $dates;
}

private function findChuseokDates($dbconn, $year)
{
    $dates = [];

    // 음력 8월 15일의 양력 날짜 찾기
    $sql = "
        SELECT solar_date
        FROM lunar_data
        WHERE YEAR(solar_date)=?
          AND MONTH(lunar_date)=8
          AND DAY(lunar_date)=15
        ORDER BY solar_date ASC
        LIMIT 1
    ";

    $stmt = mysqli_prepare($dbconn, $sql);
    if (!$stmt) return $dates;

    mysqli_stmt_bind_param($stmt, "i", $year);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    $row = $res ? mysqli_fetch_assoc($res) : null;
    mysqli_stmt_close($stmt);

    if (!$row || empty($row['solar_date'])) {
        return $dates;
    }

    $chuseok = $row['solar_date'];
    $prev    = date('Y-m-d', strtotime($chuseok . ' -1 day'));
    $next    = date('Y-m-d', strtotime($chuseok . ' +1 day'));

    $dates[$prev]    = '추석연휴';
    $dates[$chuseok] = '추석';
    $dates[$next]    = '추석연휴';

    ksort($dates);
    return $dates;
}

    private function collectDatesByKind(array $officialHolidayMap, $kind)
    {
        $out = [];
        foreach ($officialHolidayMap as $date => $items) {
            foreach ($items as $item) {
                if (($item['kind'] ?? '') === $kind) {
                    $out[] = $date;
                    break;
                }
            }
        }
        return $out;
    }

    private function buildHolidaySet(array $officialHolidayMap)
    {
        $set = [];
        foreach ($officialHolidayMap as $date => $items) {
            $set[$date] = true;
        }
        return $set;
    }

	private function findNextNonHolidayDate($startDate, array $holidaySet)
	{
	    $cursor = $startDate;
	
	    while (true) {
	        $cursor = $this->ymdAddDays($cursor, 1);
	
	        // 일요일 + 기존 공휴일 + 이미 잡힌 대체휴일 모두 제외
	        if (!$this->isLegalHolidayDate($cursor, $holidaySet)) {
	            return $cursor;
	        }
	    }
	}


	private function isLegalHolidayDate($ymd, array $holidaySet)
	{
	    // 일요일은 법정 공휴일
	    if ($this->isSunday($ymd)) {
	        return true;
	    }
	
	    // 공식 공휴일 / 대체휴일 세트에 있으면 공휴일
	    if (isset($holidaySet[$ymd])) {
	        return true;
	    }
	
	    return false;
	}


	private function adjustSubstituteDate($candidate, array $holidaySet)
	{
	    while (
	        $this->isLegalHolidayDate($candidate, $holidaySet) ||
	        $this->isSaturday($candidate)
	    ) {
	        $candidate = $this->ymdAddDays($candidate, 1);
	    }
	
	    return $candidate;
	}
	

    private function buildSubstituteMapFromOfficialHolidays(array $officialHolidayMap)
    {
        $subs = []; // Y-m-d => [ ['title'=>'대체휴일', ...], ... ]
        $holidaySet = $this->buildHolidaySet($officialHolidayMap);

        // 1) 국경일/부처님오신날/어린이날/성탄절: 토/일 겹치면 대체
        foreach ($officialHolidayMap as $date => $items) {
            foreach ($items as $item) {
                $kind = (string)($item['kind'] ?? '');
                if (in_array($kind, ['national', 'buddha', 'children', 'christmas'], true)) {
                    if ($this->isSaturday($date) || $this->isSunday($date)) {
                        $subDate = $this->findNextNonHolidayDate($date, $holidaySet);
                        $subDate = $this->adjustSubstituteDate($subDate, $holidaySet);

                        if (!isset($subs[$subDate])) $subs[$subDate] = [];
                        $subs[$subDate][] = [
                            'title' => '대체휴일',
                            'origin_title' => (string)($item['title'] ?? ''),
                            'kind' => 'substitute'
                        ];
                        $holidaySet[$subDate] = true;
                    }
                }
            }
        }

        // 2) 설날 3일: 셋 중 하나라도 일요일이면 대체
        $seollalDates = $this->collectDatesByKind($officialHolidayMap, 'seollal');
        if (!empty($seollalDates)) {
            sort($seollalDates);
            $need = false;
            foreach ($seollalDates as $d) {
                if ($this->isSunday($d)) {
                    $need = true;
                    break;
                }
            }
            if ($need) {
                $last = end($seollalDates);
                $subDate = $this->findNextNonHolidayDate($last, $holidaySet);
                $subDate = $this->adjustSubstituteDate($subDate, $holidaySet);

                if (!isset($subs[$subDate])) $subs[$subDate] = [];
                $subs[$subDate][] = [
                    'title' => '대체휴일',
                    'origin_title' => '설날',
                    'kind' => 'substitute'
                ];
                $holidaySet[$subDate] = true;
            }
        }

        // 3) 추석 3일: 셋 중 하나라도 일요일이면 대체
        $chuseokDates = $this->collectDatesByKind($officialHolidayMap, 'chuseok');
        if (!empty($chuseokDates)) {
            sort($chuseokDates);
            $need = false;
            foreach ($chuseokDates as $d) {
                if ($this->isSunday($d)) {
                    $need = true;
                    break;
                }
            }
            if ($need) {
                $last = end($chuseokDates);
                $subDate = $this->findNextNonHolidayDate($last, $holidaySet);
                $subDate = $this->adjustSubstituteDate($subDate, $holidaySet);

                if (!isset($subs[$subDate])) $subs[$subDate] = [];
                $subs[$subDate][] = [
                    'title' => '대체휴일',
                    'origin_title' => '추석',
                    'kind' => 'substitute'
                ];
                $holidaySet[$subDate] = true;
            }
        }

        // 4) 토/일이 아닌 날 다른 공휴일과 겹치면 대체
        foreach ($officialHolidayMap as $date => $items) {
            if (count($items) < 2) continue;
            if ($this->isWeekend($date)) continue;

            $hasEligible = false;
            foreach ($items as $item) {
                $kind = (string)($item['kind'] ?? '');
                if (in_array($kind, ['national', 'buddha', 'children', 'christmas', 'seollal', 'chuseok'], true)) {
                    $hasEligible = true;
                    break;
                }
            }

            if ($hasEligible) {
                $subDate = $this->findNextNonHolidayDate($date, $holidaySet);
                $subDate = $this->adjustSubstituteDate($subDate, $holidaySet);

                if (!isset($subs[$subDate])) $subs[$subDate] = [];
                $subs[$subDate][] = [
                    'title' => '대체휴일',
                    'origin_title' => '공휴일 중복',
                    'kind' => 'substitute'
                ];
                $holidaySet[$subDate] = true;
            }
        }

        ksort($subs);
        return $subs;
    }

    public function proc($args)
    {
        // -------------------------
        // args
        // -------------------------
        $args->title = isset($args->title) ? $args->title : '';
        $args->skin  = isset($args->skin)  ? $args->skin  : 'default';
        $admin_group_srls = isset($args->admin_group_srls) ? $args->admin_group_srls : '1,12943,12956';
        $event_table = isset($args->event_table) ? $args->event_table : 'tbl_events';
		$widget_mode = isset($args->widget_mode) ? trim((string)$args->widget_mode) : 'basic'; // basic | multi | wall

        // -------------------------
        // login
        // -------------------------
        $logged_info = Context::get('logged_info');
        $user_name   = isset($logged_info->user_name) ? $logged_info->user_name : '손님';
        $member_srl  = (int)(isset($logged_info->member_srl) ? $logged_info->member_srl : 0);
        $is_admin    = ((isset($logged_info->is_admin) ? $logged_info->is_admin : 'N') === 'Y');

        // -------------------------
        // mysqli connect
        // -------------------------
        $widget_path = rtrim($this->widget_path, "/\\") . DIRECTORY_SEPARATOR;
        include_once $widget_path . 'dbconnect.php';

        if (!isset($dbconn) || !($dbconn instanceof mysqli)) {
            if (isset($GLOBALS['db_info']) && is_array($GLOBALS['db_info'])) {
                $di = $GLOBALS['db_info'];

                $host = isset($di['master_db']['db_hostname']) ? $di['master_db']['db_hostname'] : (isset($di['db_hostname']) ? $di['db_hostname'] : '127.0.0.1');
                $user = isset($di['master_db']['db_userid'])   ? $di['master_db']['db_userid']   : (isset($di['db_userid'])   ? $di['db_userid']   : 'root');
                $pass = isset($di['master_db']['db_password']) ? $di['master_db']['db_password'] : (isset($di['db_password']) ? $di['db_password'] : '');
                $name = isset($di['master_db']['db_database']) ? $di['master_db']['db_database'] : (isset($di['db_database']) ? $di['db_database'] : '');
                $port = (int)(isset($di['master_db']['db_port']) ? $di['master_db']['db_port'] : (isset($di['db_port']) ? $di['db_port'] : 3306));

                $dbconn = @new mysqli($host, $user, $pass, $name, $port);
                if ($dbconn instanceof mysqli) {
                    @$dbconn->set_charset('utf8mb4');
                }
            }
        }

        if (!isset($dbconn) || !($dbconn instanceof mysqli)) {
            return '<div>DB 연결 실패(dbconnect.php / db_info)</div>';
        }

        // -------------------------
        // tbl_events.writer_member_srl 자동 생성
        // -------------------------
        $table_name  = $event_table ? $event_table : 'tbl_events';
        $column_name = 'writer_member_srl';

        $check_sql = "
            SELECT COUNT(*) AS cnt
            FROM INFORMATION_SCHEMA.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = ?
              AND COLUMN_NAME = ?
        ";

        $check_stmt = mysqli_prepare($dbconn, $check_sql);
        if ($check_stmt) {
            mysqli_stmt_bind_param($check_stmt, "ss", $table_name, $column_name);
            mysqli_stmt_execute($check_stmt);
            $res = mysqli_stmt_get_result($check_stmt);
            $row = $res ? mysqli_fetch_assoc($res) : null;
            mysqli_stmt_close($check_stmt);

            if ((int)(isset($row['cnt']) ? $row['cnt'] : 0) === 0) {
                $alter_sql = "
                    ALTER TABLE `{$table_name}`
                    ADD COLUMN `writer_member_srl`
                    INT NOT NULL DEFAULT 0
                    AFTER `writer`
                ";
                @mysqli_query($dbconn, $alter_sql);
            }
        }

        // -------------------------
        // 권한: 달력 [+] 표시용 (관리자 or 특정 그룹)
        // -------------------------
        $cal_admin = $is_admin ? 'Y' : 'N';

        if ($cal_admin !== 'Y' && $member_srl > 0) {
            $group_srl_list = array_values(array_filter(array_map('trim', explode(',', (string)$admin_group_srls))));
            $group_srl_list = array_slice($group_srl_list, 0, 50);

            if (count($group_srl_list) > 0) {
                $in_placeholders = implode(',', array_fill(0, count($group_srl_list), '?'));
                $tbl_group_member = 'xe_member_group_member';

                $sql = "SELECT COUNT(group_srl) AS cnt
                        FROM {$tbl_group_member}
                        WHERE member_srl = ?
                          AND group_srl IN ({$in_placeholders})";

                $stmt = mysqli_prepare($dbconn, $sql);
                if ($stmt) {
                    $types  = 'i' . str_repeat('s', count($group_srl_list));
                    $params = array_merge([$member_srl], $group_srl_list);

                    $bind = [];
                    $bind[] = $types;
                    foreach ($params as $k => $v) $bind[] = &$params[$k];
                    call_user_func_array([$stmt, 'bind_param'], $bind);

                    mysqli_stmt_execute($stmt);
                    $res = mysqli_stmt_get_result($stmt);
                    $row = $res ? mysqli_fetch_object($res) : null;
                    if (($row && isset($row->cnt) && (int)$row->cnt > 0)) $cal_admin = 'Y';
                    mysqli_stmt_close($stmt);
                }
            }
        }

        // -------------------------
        // year/month
        // -------------------------
        $thisyear  = (int)date('Y');
        $thismonth = (int)date('n');

        $year  = (isset($_GET['year'])  && is_numeric($_GET['year']))  ? (int)$_GET['year']  : $thisyear;
        $month = (isset($_GET['month']) && is_numeric($_GET['month'])) ? (int)$_GET['month'] : $thismonth;

        if ($month < 1) { $month = 12; $year--; }
        if ($month > 12) { $month = 1; $year++; }
        if ($year < 2000 || $year > 2100) return '<div>날짜 범위가 허용되지 않습니다.</div>';

        $start_date = date("Y-m-01", mktime(0,0,0,$month,1,$year));
        $end_date   = date("Y-m-t",  mktime(0,0,0,$month,1,$year));

        $first_day_info = mktime(0,0,0,$month,1,$year);
        $last_day       = (int)date('t', $first_day_info);
        $start_weekday  = (int)date('w', $first_day_info);

        // -------------------------
        // lunar toggle (default FALSE)
        // -------------------------
        $show_lunar = false;
        if (isset($_GET['lunar']) && $_GET['lunar'] === '1') $show_lunar = true;
        if (!$show_lunar && isset($args->show_lunar) && $args->show_lunar === 'Y') $show_lunar = true;
        Context::set('show_lunar', $show_lunar ? 'Y' : 'N');

        // =========================
        // holiday_rules / official holiday map
        // =========================
        $holiday_rules = $this->loadHolidayRules($dbconn);
        list($officialHolidayMap, $officialHolidayAliasMap) = $this->buildOfficialHolidayMap($dbconn, $year, $holiday_rules);
        $substituteHolidayMap = $this->buildSubstituteMapFromOfficialHolidays($officialHolidayMap);

        // 이번 달 공식 공휴일 title 목록(mm-dd => [titles...])
        $official_titles_by_mmdd = [];
        foreach ($officialHolidayMap as $solarDate => $items) {
            if ($solarDate < $start_date || $solarDate > $end_date) continue;
            $mmdd = $this->mmdd($solarDate);
            if (!isset($official_titles_by_mmdd[$mmdd])) $official_titles_by_mmdd[$mmdd] = [];
            foreach ($items as $it) {
                $t = trim((string)($it['title'] ?? ''));
                if ($t !== '' && !in_array($t, $official_titles_by_mmdd[$mmdd], true)) {
                    $official_titles_by_mmdd[$mmdd][] = $t;
                }
            }
        }

        // =========================
        // 1) tbl_events 로드
        // =========================
        $event_rows = [];
        $sql = "SELECT id, title, content, start, writer, writer_member_srl, write_time
                FROM {$event_table}
                WHERE start BETWEEN ? AND ?
                ORDER BY start ASC, id ASC";
        $stmt = mysqli_prepare($dbconn, $sql);
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "ss", $start_date, $end_date);
            mysqli_stmt_execute($stmt);
            $res = mysqli_stmt_get_result($stmt);
            while ($r = $res ? mysqli_fetch_assoc($res) : null) {
                if (!$r) break;
                $event_rows[] = $r;
            }
            mysqli_stmt_close($stmt);
        }

        // =========================
        // 2) memorial_data 로드
        // =========================
        $memorial_rows = [];
        $sql = "SELECT id, solar_date, subject AS title
                FROM memorial_data
                WHERE solar_date BETWEEN ? AND ?
                ORDER BY solar_date ASC, id ASC";
        $stmt = mysqli_prepare($dbconn, $sql);
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "ss", $start_date, $end_date);
            mysqli_stmt_execute($stmt);
            $res = mysqli_stmt_get_result($stmt);
            while ($r = $res ? mysqli_fetch_assoc($res) : null) {
                if (!$r) break;
                $memorial_rows[] = $r;
            }
            mysqli_stmt_close($stmt);
        }

        // =========================
        // 3) lunar_data
        // =========================
        $buffer_start = date('Y-m-d', strtotime($start_date . ' -10 day'));
        $buffer_end   = date('Y-m-d', strtotime($end_date   . ' +10 day'));

        // (A) memo 데이터 (버퍼)
        $holiday_rows = [];
        $sql = "
            SELECT solar_date, memo
            FROM lunar_data
            WHERE solar_date BETWEEN ? AND ?
              AND memo IS NOT NULL
              AND TRIM(memo) <> ''
        ";
        $stmt = mysqli_prepare($dbconn, $sql);
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "ss", $buffer_start, $buffer_end);
            mysqli_stmt_execute($stmt);
            $res = mysqli_stmt_get_result($stmt);
            while ($r = $res ? mysqli_fetch_assoc($res) : null) {
                if (!$r) break;
                $holiday_rows[] = $r;
            }
            mysqli_stmt_close($stmt);
        }

        // (B) 음력 뱃지(M.D): show_lunar=true일 때만 (당월)
        $lunar_display_days = [1,5,10,15,20,25,30];
        $lunar_map = []; // "MM-DD" => "M.D"
        if ($show_lunar) {
            $sql = "
                SELECT solar_date, MONTH(lunar_date) AS lm, DAY(lunar_date) AS ld
                FROM lunar_data
                WHERE solar_date BETWEEN ? AND ?
            ";
            $stmt = mysqli_prepare($dbconn, $sql);
            if ($stmt) {
                mysqli_stmt_bind_param($stmt, "ss", $start_date, $end_date);
                mysqli_stmt_execute($stmt);
                $res = mysqli_stmt_get_result($stmt);
                while ($r = $res ? mysqli_fetch_assoc($res) : null) {
                    if (!$r) break;
                    $lm = (int)(isset($r['lm']) ? $r['lm'] : 0);
                    $ld = (int)(isset($r['ld']) ? $r['ld'] : 0);

                    if ($lm > 0 && in_array($ld, $lunar_display_days, true)) {
                        $mmdd = $this->mmdd($r['solar_date']);
                        $lunar_map[$mmdd] = $lm . '.' . $ld;
                    }
                }
                mysqli_stmt_close($stmt);
            }
        }

        // =========================
        // events_by_mmdd
        // =========================
        $events_by_mmdd = [];
        $seq = 0;

        // (A) tbl_events -> type='event'
        foreach ($event_rows as $r) {
            $mmdd = $this->mmdd($r['start']);
            if (!isset($events_by_mmdd[$mmdd])) $events_by_mmdd[$mmdd] = [];

            $seq++;

            $ev = new stdClass();
            $ev->_seq = (int)$seq;

            $ev->id = (int)(isset($r['id']) ? $r['id'] : 0);
            $ev->type = 'event';
            $ev->css = 'event';
            $ev->title = $this->h(isset($r['title']) ? $r['title'] : '');
            $ev->content = $this->h(isset($r['content']) ? $r['content'] : '');
            $ev->writer = $this->h(isset($r['writer']) ? $r['writer'] : '');
            $ev->writer_member_srl = (int)(isset($r['writer_member_srl']) ? $r['writer_member_srl'] : 0);
            $ev->write_time = $this->h(isset($r['write_time']) ? $r['write_time'] : '');			
            $ev->memo = 0;

            $ev->can_edit = ($is_admin || ($ev->writer_member_srl > 0 && $ev->writer_member_srl === $member_srl)) ? 1 : 0;

            $events_by_mmdd[$mmdd][] = $ev;
        }

        // (B) memorial_data -> type='memorial'
        foreach ($memorial_rows as $r) {
            $mmdd = $this->mmdd($r['solar_date']);
            if (!isset($events_by_mmdd[$mmdd])) $events_by_mmdd[$mmdd] = [];

            $title = $this->h(isset($r['title']) ? $r['title'] : '');
            if ($title === '') continue;

            $exists = false;
            foreach ($events_by_mmdd[$mmdd] as $e) {
                if ((string)($e->type ?? '') === 'memorial' && (string)($e->title ?? '') === $title) { $exists = true; break; }
            }
            if ($exists) continue;

            $seq++;

            $ev = new stdClass();
            $ev->_seq = (int)$seq;

            $ev->id = 0;
            $ev->type = 'memorial';
            $ev->css = 'memorial';
            $ev->title = $title;
            $ev->title = preg_replace('/\(([0-9]{2}\.[0-9]{2})~([0-9]{2}\.[0-9]{2})\)/', '(~$2)', $ev->title);
            $ev->content = '';
            $ev->writer = '';
            $ev->writer_member_srl = 0;
            $ev->can_edit = 0;
            $ev->memo = 0;

            $events_by_mmdd[$mmdd][] = $ev;
        }

        // (C-0) holiday_rules 기반 공식 공휴일 표시
        foreach ($officialHolidayMap as $solarDate => $items) {
            if ($solarDate < $start_date || $solarDate > $end_date) continue;

            $mmdd = $this->mmdd($solarDate);
            foreach ($items as $item) {
                $title = trim((string)($item['title'] ?? ''));
                if ($title === '') continue;

                $seq++;
                $this->pushReadOnlyMemoEvent($events_by_mmdd, $mmdd, $this->h($title), $seq, 'memo', 'memo holiday');
            }
        }

        // (C-1) lunar_data.memo -> type='memo'
        // 공식 공휴일과 중복되는 memo 는 skip
        foreach ($holiday_rows as $r) {
            $solar = trim((string)(isset($r['solar_date']) ? $r['solar_date'] : ''));
            $memo_raw = trim((string)(isset($r['memo']) ? $r['memo'] : ''));
            if ($solar === '' || $memo_raw === '') continue;

            if ($solar < $start_date || $solar > $end_date) continue;

            $mmdd = $this->mmdd($solar);
            $parts = $this->splitMemoParts($memo_raw);

            foreach ($parts as $p) {
                if ($this->isOfficialHolidayMemoForDate($solar, $p, $officialHolidayAliasMap)) {
                    continue;
                }

                $memo = $this->h($p);
                if ($memo === '') continue;

                $seq++;
                $this->pushReadOnlyMemoEvent($events_by_mmdd, $mmdd, $memo, $seq, 'memo', 'memo');
            }
        }

        // (C-2) holiday_rules 기반 대체휴일 생성
        foreach ($substituteHolidayMap as $subDate => $items) {
            if ($subDate < $start_date || $subDate > $end_date) continue;

            $mmdd = $this->mmdd($subDate);
            foreach ($items as $sub) {
                $seq++;
                $content = trim((string)($sub['origin_title'] ?? ''));
                $this->pushReadOnlyMemoEvent($events_by_mmdd, $mmdd, '대체휴일', $seq, 'memo', 'memo substitute', $content);
            }
        }

       // //(D) 매월 4번째 일요일 "총목자모임" 자동 표시
// 단, 해당 월 어디든 수동/일반 이벤트로 "총목자모임"이 이미 있으면 자동 생성 안 함
// ============================
$fourth_sunday_day = 0;
$sun_count = 0;

for ($d = 1; $d <= $last_day; $d++) {
    if ((int)date('w', mktime(0, 0, 0, $month, $d, $year)) === 0) {
        $sun_count++;
        if ($sun_count === 4) {
            $fourth_sunday_day = $d;
            break;
        }
    }
}

/**
 * 제목 정규화
 * - trim
 * - 태그 제거
 * - 공백 제거
 */
$normalize_hc_title = function ($title) {
    $title = strip_tags((string)$title);
    $title = trim($title);
    $title = preg_replace('/\s+/u', '', $title);
    return $title;
};

$manual_total_meeting_exists = false;

/* 해당 월 전체에서 "총목자모임" 존재 여부 검사 */
foreach ($events_by_mmdd as $date_key => $day_events) {
    if (!is_array($day_events)) continue;

    foreach ($day_events as $e) {
        $title_norm = $normalize_hc_title(isset($e->title) ? $e->title : '');

		if (mb_strpos($title_norm, '총목자모임') !== false) {
            // auto는 제외하고, 실제 입력된 일반 event / 기타 실제 일정이 있으면 auto 생성 금지
            $etype = isset($e->type) ? (string)$e->type : '';
            if ($etype !== 'auto') {
                $manual_total_meeting_exists = true;
                break 2;
            }
        }
    }
}

if ($fourth_sunday_day > 0 && !$manual_total_meeting_exists) {
    $mmdd = sprintf("%02d-%02d", $month, $fourth_sunday_day);

    $exists_same_day = false;
    foreach (($events_by_mmdd[$mmdd] ?? []) as $e) {
        $title_norm = $normalize_hc_title(isset($e->title) ? $e->title : '');
        if (mb_strpos($title_norm, '총목자모임') !== false) {
            $exists_same_day = true;
            break;
        }
    }

    if (!$exists_same_day) {
        if (!isset($events_by_mmdd[$mmdd])) {
            $events_by_mmdd[$mmdd] = [];
        }

        $seq++;

        $ev = new stdClass();
        $ev->_seq = (int)$seq;
        $ev->id = 0;
        $ev->type = 'auto';
        $ev->css = 'auto';
        $ev->title = '총목자모임';
        $ev->content = '매월 넷째주 고정';
        $ev->writer = '';
        $ev->write_time = '';
        $ev->writer_member_srl = 0;
        $ev->can_edit = 0;
        $ev->memo = 0;

        $events_by_mmdd[$mmdd][] = $ev;
    }
}

               // =========================
        // (E) 매월 첫째 주 월요일 "일일특새 및 공동체금식" 자동 표시
        // 단, 해당 월 다른 날짜에라도 같은 일정이 이미 있으면 자동 생성 안 함
        // =========================

        $normalize_hc_title = function ($title) {
            $title = strip_tags((string)$title);
            $title = trim($title);
            $title = preg_replace('/\s+/u', '', $title);
            return $title;
        };

        $manual_daily_fast_exists = false;

        // 해당 월 전체에서 "일일특새 및 공동체금식" 존재 여부 검사
        foreach ($events_by_mmdd as $date_key => $day_events) {
            if (!is_array($day_events)) continue;

            foreach ($day_events as $e) {
                $title_norm = $normalize_hc_title(isset($e->title) ? $e->title : '');

                if (mb_strpos($title_norm, '일일특새및공동체금식') !== false) {
                    // auto 제외, 실제 입력된 일정이 있으면 자동 생성 금지
                    $etype = isset($e->type) ? (string)$e->type : '';
                    if ($etype !== 'auto') {
                        $manual_daily_fast_exists = true;
                        break 2;
                    }
                }
            }
        }

        $w1 = (int)date('w', mktime(0,0,0,$month,1,$year));
        $offsetToMon = (1 - $w1 + 7) % 7;
        $first_monday_day = 1 + $offsetToMon;

        if ($first_monday_day >= 1 && $first_monday_day <= 7 && !$manual_daily_fast_exists) {
            $mmdd = sprintf("%02d-%02d", $month, $first_monday_day);

            $exists_same_day = false;
            foreach (($events_by_mmdd[$mmdd] ?? []) as $e) {
                $title_norm = $normalize_hc_title(isset($e->title) ? $e->title : '');
                if (mb_strpos($title_norm, '일일특새및공동체금식') !== false) {
                    $exists_same_day = true;
                    break;
                }
            }

            if (!$exists_same_day) {
                if (!isset($events_by_mmdd[$mmdd])) {
                    $events_by_mmdd[$mmdd] = [];
                }

                $seq++;

                $ev = new stdClass();
                $ev->_seq = (int)$seq;

                $ev->id = 0;
                $ev->type = 'auto';
                $ev->css = 'auto';
                $ev->title = '일일특새 및 공동체금식';
                $ev->content = '일일 특별새벽기도회 및 공동체금식(매월 첫째주 월요일)';
                $ev->writer = '';
                $ev->writer_member_srl = 0;
                $ev->can_edit = 0;
                $ev->memo = 0;

                $events_by_mmdd[$mmdd][] = $ev;
            }
        }

        // =========================
        // weeks build
        // =========================
        $weeks = [];
        $week = array_fill(0, 7, null);

        $day = 1;
        $w = $start_weekday;

        while ($day <= $last_day) {
            $pad_date = sprintf("%04d-%02d-%02d", $year, $month, $day);
            $mm_dd    = sprintf("%02d-%02d", $month, $day);

            $class = ($w === 0) ? 'sun' : (($w === 6) ? 'sat' : '');

            $cell = new stdClass();
            $cell->day = $day;
            $cell->class = $class;
            $cell->pad_date = $pad_date;

            $cell->events = isset($events_by_mmdd[$mm_dd]) ? $events_by_mmdd[$mm_dd] : [];
$this->sortCellEvents($cell->events);

            foreach ($cell->events as $ev) {
                if (!isset($ev->content)) $ev->content = '';
                if (!isset($ev->writer)) $ev->writer = '';
                if (!isset($ev->write_time)) $ev->write_time = '';
                if (!isset($ev->writer_member_srl)) $ev->writer_member_srl = 0;
                if (!isset($ev->can_edit)) $ev->can_edit = 0;
                if (!isset($ev->memo)) $ev->memo = 0;
                if (!isset($ev->css)) $ev->css = isset($ev->type) ? (string)$ev->type : '';
            }

            $cell->event_count = is_array($cell->events) ? count($cell->events) : 0;
            $cell->display_events = array_slice($cell->events, 0, 5);
            $cell->hidden_events = array_slice($cell->events, 5);
            $cell->hidden_count = count($cell->hidden_events);

// 공휴일(대체휴일 포함) 날짜색 표시용
$cell->is_holiday = false;
if (!empty($cell->events) && is_array($cell->events)) {
    foreach ($cell->events as $ev) {
        $evType  = isset($ev->type) ? (string)$ev->type : '';
        $evTitle = isset($ev->title) ? trim((string)$ev->title) : '';
        $evCss   = isset($ev->css) ? (string)$ev->css : '';

        if (
            $evType === 'memo' &&
            (
                strpos($evCss, 'holiday') !== false ||
                strpos($evCss, 'substitute') !== false ||
                $evTitle === '대체휴일' ||
                $evTitle === '대체공휴일' ||
                in_array($evTitle, array(
                    '삼일절','3·1절','광복절','개천절','한글날',
                    '어린이날','부처님오신날','석가탄신일',
                    '성탄절','기독탄신일',
                    '설날 전날','설날','설날 다음날',
                    '추석 전날','추석','추석 다음날',
                    '신정','현충일'
                ), true)
            )
        ) {
            $cell->is_holiday = true;
            break;
        }
    }
}

$cell->lunar_day = ($show_lunar && isset($lunar_map[$mm_dd])) ? (string)$lunar_map[$mm_dd] : '';

            $week[$w] = $cell;

            $day++;
            $w++;

            if ($w === 7) {
                $weeks[] = $week;
                $week = array_fill(0, 7, null);
                $w = 0;
            }
        }
        if ($w !== 0) $weeks[] = $week;

        // =========================
        // dow_counts
        // =========================
        $dow_counts = array_fill(0, 7, 0);
        foreach ($weeks as $wk) {
            for ($i = 0; $i < 7; $i++) {
                $c = isset($wk[$i]) ? $wk[$i] : null;
                if (!$c) continue;
                $dow_counts[$i] += (!empty($c->events) && is_array($c->events)) ? count($c->events) : 0;
            }
        }
        Context::set('dow_counts', $dow_counts);
		Context::set('dow_counts_json', json_encode($dow_counts));

        // =========================
        // multi mode : 전달 / 다음달 이벤트 목록
        // =========================
        $show_side_lists = ($widget_mode === 'multi');

        $prev_ts = strtotime(sprintf('%04d-%02d-01', $year, $month) . ' -1 month');
        $next_ts = strtotime(sprintf('%04d-%02d-01', $year, $month) . ' +1 month');

        $prev_year  = (int)date('Y', $prev_ts);
        $prev_month = (int)date('n', $prev_ts);
        $next_year  = (int)date('Y', $next_ts);
        $next_month = (int)date('n', $next_ts);

        $prev_event_list = array();
        $next_event_list = array();

        if ($show_side_lists) {
            $prev_event_list = $this->buildMonthEventList($dbconn, $prev_year, $prev_month, $event_table);
            $next_event_list = $this->buildMonthEventList($dbconn, $next_year, $next_month, $event_table);
        }

        // ---- wall mode ----
        $show_wall = ($widget_mode === 'wall');
        $wall_event_list = array();
        $wall_card_list  = array();
        if ($show_wall) {
            $wall_event_list = $this->buildMonthEventList($dbconn, $year, $month, $event_table);
            $weekday_labels = array('주일', '월', '화', '수', '목', '금', '토');
            foreach ($wall_event_list as &$witem) {
                $wtime = strtotime($witem['date']);
                $weekday_index = (int)date('w', $wtime);
                $witem['day_num']    = date('d', $wtime);
                $witem['month_ko']   = date('n', $wtime) . '월';
                $witem['weekday_ko'] = $weekday_labels[$weekday_index];
                $witem['weekday_class'] = ($weekday_index === 0) ? 'sun' : (($weekday_index === 6) ? 'sat' : '');
            }
            unset($witem);

            // 같은 날짜 이벤트를 하나의 카드로 묶기
            $date_index = array();
            foreach ($wall_event_list as $witem) {
                $d = $witem['date'];
                if (!isset($date_index[$d])) {
                    $date_index[$d] = count($wall_card_list);
                    $wall_card_list[] = array(
                        'date'     => $d,
                        'day_num'  => $witem['day_num'],
                        'month_ko' => $witem['month_ko'],
                        'weekday_ko' => $witem['weekday_ko'],
                        'weekday_class' => $witem['weekday_class'],
                        'items'    => array()
                    );
                }
                $wall_card_list[$date_index[$d]]['items'][] = array(
                    'title' => $witem['title'],
                    'type'  => $witem['type'],
                    'css'   => isset($witem['css']) ? $witem['css'] : $witem['type'],
                    'content' => isset($witem['content']) ? $witem['content'] : ''
                );
            }

            foreach ($wall_card_list as &$wcard) {
                $wcard['item_count'] = count($wcard['items']);
                $wcard['display_items'] = array_slice($wcard['items'], 0, 5);
                $wcard['hidden_count'] = max(0, $wcard['item_count'] - 5);
            }
            unset($wcard);
        }
        Context::set('show_wall', $show_wall ? 'Y' : 'N');
        Context::set('wall_event_list', $wall_event_list);
        Context::set('wall_event_count', count($wall_event_list));
        Context::set('wall_card_list',   $wall_card_list);
        Context::set('wall_card_count',  count($wall_card_list));

        Context::set('show_side_lists', $show_side_lists ? 'Y' : 'N');
        Context::set('prev_event_year', $prev_year);
        Context::set('prev_event_month', $prev_month);
        Context::set('next_event_year', $next_year);
        Context::set('next_event_month', $next_month);
        Context::set('prev_event_list', $prev_event_list);
        Context::set('next_event_list', $next_event_list);
        Context::set('prev_event_count', count($prev_event_list));
        Context::set('next_event_count', count($next_event_list));

        // urls
        $prev_url = getUrl('year', $year, 'month', $month - 1);
        $next_url = getUrl('year', $year, 'month', $month + 1);

        // context
        $widget_title = $this->h(isset($args->widget_title) ? $args->widget_title : '');
        Context::set('widget_title', $widget_title);
		
        $widget_mode = $this->h(isset($args->widget_mode) ? $args->widget_mode : 'basic');
        Context::set('widget_mode', $widget_mode);

        Context::set('year', $year);
        Context::set('month', $month);
        Context::set('prev_url', $prev_url);
        Context::set('next_url', $next_url);

        Context::set('cal_admin', $cal_admin);
        Context::set('user_name', $this->h($user_name));
        Context::set('process_url', '/widgets/happy_calendar/event-process.php');

        Context::set('weeks', $weeks);
        Context::set('last_day', $last_day);

        // compile
        $tpl_path = rtrim($this->widget_path, "/\\")
            . DIRECTORY_SEPARATOR . 'skins'
            . DIRECTORY_SEPARATOR . $args->skin;

        $oTemplate = TemplateHandler::getInstance();
        return $oTemplate->compile($tpl_path, 'calendar');
    }
}
