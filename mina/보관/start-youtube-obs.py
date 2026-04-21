# -*- coding: utf-8 -*-
"""
start-youtube-obs.py
- OBS 상태 선확인: 이미 방송 중이면 오류 출력 후 즉시 종료
- YouTube 방송 생성/바인딩 + OBS 자동 송출 시작
- ▶ 방송 시작 성공 시:
    (1) 현재 KST 시각 기준 규칙에 따라 제목 자동 생성
    (2) YouTube 제목/설명 업데이트
    (3) OBS '[녹화시작]' 자동 실행
- ▶ 루프 종료 정책:
    - Ctrl+C: 스크립트만 종료(방송 계속)
    - 방송 시작 후 3분(기본) 경과: 스크립트만 종료(방송 계속)
- 라이브 URL/임베드/스튜디오/채팅 URL 출력 및 JSON 저장 포함
- RTMP 설정: 방송 중 변경 불가 대응(설정 동일 시 생략)
- Python 3.10+ / Windows
- obsws_python (OBS WebSocket 5.x) 사용
"""

import os
import sys
import signal
import socket
import time
import pickle
import json
from dataclasses import dataclass
from typing import Optional
from datetime import datetime, timedelta, timezone
from datetime import time as dtime

from googleapiclient.discovery import build
from google.auth.transport.requests import Request
from google_auth_oauthlib.flow import InstalledAppFlow

from obsws_python import ReqClient, error as obs_error

# =========================
# KST 타임존
# =========================
try:
    from zoneinfo import ZoneInfo
    KST = ZoneInfo("Asia/Seoul")
except Exception:
    # tzdata 미설치 환경 대비(한국 DST 없음)
    KST = timezone(timedelta(hours=9), name="KST")

KOREAN_DOW = ["월", "화", "수", "목", "금", "토", "일"]  # Monday=0

# =========================
# 환경설정
# =========================
SCOPES = ['https://www.googleapis.com/auth/youtube.force-ssl']
CLIENT_SECRET_FILE = 'client_secret.json'
TOKEN_FILE = 'token.pickle'

# 방송/스트림 메타
BCAST_TITLE = "Auto Live Stream Test"
STREAM_TITLE = "Auto Stream"
PRIVACY = "unlisted"                 # "public" | "unlisted" | "private"
LATENCY = "low"                      # "normal" | "low" | "ultraLow"
AUTO_START = True
AUTO_STOP = True
START_IN_MINUTES = 1                 # 지금으로부터 N분 뒤 시작 예약

# ▶ 유튜브 설명(세부내용) 고정
YOUTUBE_DESC_ON_LIVE = """◎ 대전유성 행복한교회
  · 대전광역시 유성구 반석로 11번길 90-23
  · 대한예수교장로회(합동) 행복한교회
  · 담임목사 :  손근석
  · 대표전화 : 042)826-9191"""

# OBS WebSocket
OBS_URL = "ws://127.0.0.1:4455"            # ws(4455) / wss(4456)
OBS_PASSWORD = "Inhappy0691"            # OBS > 도구 > WebSocket 서버 설정OBS_SCENE_ON_START = "예배실황"
OBS_SCENE_ON_START = "예배실황"

# 시작 시 전환할 장면명 (환경변수로도 오버라이드 가능)
#OBS_SCENE_ON_START = os.getenv("OBS_SCENE_ON_START", "예배실황").strip() or None

# RTMPS 강제 사용 시 값 지정(없으면 None)
# RTMPS_SERVER = "rtmps://a.rtmps.youtube.com/live2"
RTMPS_SERVER = None

# 라이브 정보 저장
SAVE_INFO_JSON = True
LIVE_INFO_FILE = "live_info.json"

# 방송 중일 때 정책
ABORT_IF_OBS_ACTIVE = True           # 이미 방송 중이면 즉시 종료
SKIP_RECONFIG_IF_MATCH = True        # RTMP 설정이 동일하면 재설정 생략

# ▶ 방송 시작 후 자동 녹화 옵션
AUTO_START_RECORDING = True          # 방송 시작이 확인되면 녹화 시작
STREAM_ACTIVE_WAIT_TIMEOUT = 8.0     # 스트림 활성 확인 타임아웃(초)
STREAM_ACTIVE_POLL_INTERVAL = 0.5    # 폴링 주기(초)

# ▶ 자동 분리(autodetach) 타이머: 방송 시작 후 N초 뒤 루프 종료 (방송은 유지)
RUN_TIME_LIMIT_SEC = 60             # 0이면 비활성화 (기본: 180초 = 3분)
DETACH_ON_TIMEOUT = True             # True면 타임아웃 시 방송 유지하고 스크립트만 종료

# ▶ Ctrl+C 동작 정책
DETACH_ON_CTRL_C = True              # True면 Ctrl+C 시 스크립트만 종료(OBS/YouTube 유지)

# =========================
# 데이터 구조
# =========================
@dataclass
class StreamInfo:
    id: str
    ingestion_address: str
    stream_key: str

# =========================
# 유틸/인증
# =========================
def available_port(preferred: int = 8080) -> int:
    s = socket.socket(socket.AF_INET, socket.SOCK_STREAM)
    try:
        s.bind(("127.0.0.1", preferred))
        s.close()
        return preferred
    except OSError:
        s.close()
    s = socket.socket()
    s.bind(("127.0.0.1", 0))
    port = s.getsockname()[1]
    s.close()
    return port

def get_credentials():
    creds = None
    if os.path.exists(TOKEN_FILE):
        with open(TOKEN_FILE, 'rb') as f:
            creds = pickle.load(f)

    if creds and creds.valid:
        return creds

    if creds and creds.expired and creds.refresh_token:
        creds.refresh(Request())
    else:
        port = available_port(8080)
        flow = InstalledAppFlow.from_client_secrets_file(CLIENT_SECRET_FILE, SCOPES)
        creds = flow.run_local_server(port=port, prompt='consent', authorization_prompt_message='')
    with open(TOKEN_FILE, 'wb') as f:
        pickle.dump(creds, f)
    return creds

def youtube_service():
    return build('youtube', 'v3', credentials=get_credentials())

# =========================
# YouTube API
# =========================
def find_or_create_stream(youtube) -> StreamInfo:
    req = youtube.liveStreams().list(part="id,snippet,cdn", mine=True, maxResults=50)
    while req is not None:
        res = req.execute()
        for item in res.get("items", []):
            if item["snippet"]["title"] == STREAM_TITLE:
                info = item["cdn"]["ingestionInfo"]
                return StreamInfo(
                    id=item["id"],
                    ingestion_address=info["ingestionAddress"],
                    stream_key=info["streamName"]
                )
        req = youtube.liveStreams().list_next(req, res)

    body = {
        "snippet": {"title": STREAM_TITLE},
        "cdn": {"frameRate": "30fps", "resolution": "720p", "ingestionType": "rtmp"}
    }
    created = youtube.liveStreams().insert(part="snippet,cdn,contentDetails", body=body).execute()
    info = created["cdn"]["ingestionInfo"]
    return StreamInfo(
        id=created["id"],
        ingestion_address=info["ingestionAddress"],
        stream_key=info["streamName"]
    )

def create_broadcast(youtube, start_in_minutes: int = START_IN_MINUTES) -> str:
    start_time_iso = (datetime.now(timezone.utc) + timedelta(minutes=start_in_minutes)) \
        .replace(microsecond=0).isoformat().replace("+00:00", "Z")
    body = {
        "snippet": {"title": BCAST_TITLE, "scheduledStartTime": start_time_iso},
        "status": {"privacyStatus": PRIVACY},
        "contentDetails": {
            "enableAutoStart": AUTO_START,
            "enableAutoStop": AUTO_STOP,
            "monitorStream": {"enableMonitorStream": False},
            "latencyPreference": LATENCY
        }
    }
    res = youtube.liveBroadcasts().insert(part="snippet,contentDetails,status", body=body).execute()
    return res["id"]

def bind_broadcast(youtube, broadcast_id: str, stream_id: str) -> None:
    youtube.liveBroadcasts().bind(part="id,contentDetails", id=broadcast_id, streamId=stream_id).execute()

def transition_broadcast(youtube, broadcast_id: str, status: str) -> None:
    youtube.liveBroadcasts().transition(part="status", id=broadcast_id, broadcastStatus=status).execute()

def fetch_broadcast_snippet(youtube, broadcast_id: str) -> dict | None:
    res = youtube.liveBroadcasts().list(part="id,snippet,contentDetails,status", id=broadcast_id).execute()
    items = res.get("items", [])
    return items[0] if items else None

def update_broadcast_title_and_desc(youtube, broadcast_id: str, new_title: str, new_desc: str) -> None:
    """
    liveBroadcasts.update(part='snippet') 로 안전 업데이트.
    기존 scheduledStartTime 등 필드는 유지.
    """
    current = fetch_broadcast_snippet(youtube, broadcast_id)
    if not current:
        print("[YouTube] 방송 정보를 찾지 못해 제목/설명 업데이트를 건너뜁니다.")
        return
    snippet = current.get("snippet", {}) or {}
    body_snippet = {
        "title": new_title,
        "description": new_desc
    }
    if "scheduledStartTime" in snippet:
        body_snippet["scheduledStartTime"] = snippet["scheduledStartTime"]

    body = {"id": broadcast_id, "snippet": body_snippet}
    youtube.liveBroadcasts().update(part="snippet", body=body).execute()
    print(f"[YouTube] 제목/설명 업데이트 완료: {new_title}")

# ===== URL/메타 유틸 =====
def build_youtube_urls(video_id: str) -> dict:
    return {
        "watch_url": f"https://www.youtube.com/watch?v={video_id}",
        "short_url": f"https://youtu.be/{video_id}",
        "embed_url": f"https://www.youtube.com/embed/{video_id}",
        "studio_url": f"https://studio.youtube.com/video/{video_id}/livestreaming",
        "chat_popout_url": f"https://www.youtube.com/live_chat?v={video_id}&is_popout=1",
        "thumbnail_url": f"https://i.ytimg.com/vi/{video_id}/hqdefault.jpg",
    }

def fetch_my_channel_id(youtube) -> str | None:
    res = youtube.channels().list(part="id", mine=True).execute()
    items = res.get("items", [])
    return items[0]["id"] if items else None

# =========================
# 제목 생성 로직 (KST 기준)
# =========================
def compute_youtube_title_kst(now_kst: datetime) -> str:
    """
    규칙:
      - 월~금 05:00~06:00  → '▣YYYY-MM-DD(요일) | 새벽기도회 | ...'
      - 수 19:00~20:00     → '▣YYYY-MM-DD | 수요기도회 | ...'
      - 일 08:30~09:30     → '▣YYYY-MM-DD | 주일1부예배 LIVE | ...'
      - 일 10:30~11:30     → '▣YYYY-MM-DD | 주일2부예배 LIVE | ...'
      - 그 외               → '▣YYYY-MM-DD(요일) | 예배 LIVE | ...'
    """
    wd = now_kst.weekday()  # Mon=0..Sun=6
    date_str = now_kst.strftime("%Y-%m-%d")
    dow_kr = KOREAN_DOW[wd]
    t = now_kst.time()

    if wd <= 4 and dtime(5, 0) <= t < dtime(6, 0):
        return f"▣{date_str}({dow_kr}) | 새벽기도회 | 대전유성 행복한교회"
    if wd == 2 and dtime(19, 0) <= t < dtime(20, 0):
        return f"▣{date_str} | 수요기도회 | 대전유성 행복한교회"
    if wd == 6 and dtime(8, 30) <= t < dtime(9, 30):
        return f"▣{date_str} | 주일1부예배 LIVE | 대전유성 행복한교회"
    if wd == 6 and dtime(10, 30) <= t < dtime(11, 30):
        return f"▣{date_str} | 주일2부예배 LIVE | 대전유성 행복한교회"

    # 기본값
    return f"▣{date_str}({dow_kr}) | 예배 LIVE | 대전유성 행복한교회"

# =========================
# OBS 제어
# =========================
def obs_connect(max_retry: int = 3, delay_sec: float = 1.5) -> ReqClient:
    last_err = None
    for i in range(1, max_retry + 1):
        try:
            client = ReqClient(url=OBS_URL, password=OBS_PASSWORD, timeout=8)
            client.get_version()
            return client
        except Exception as e:
            last_err = e
            print(f"[OBS] 연결 실패({i}/{max_retry}): {e}")
            time.sleep(delay_sec)
    raise RuntimeError(f"OBS 연결 실패: {last_err}")

def _dataclass_to_dict_maybe(obj):
    if isinstance(obj, dict):
        return obj
    if hasattr(obj, "__dict__"):
        return dict(obj.__dict__)
    return {"value": obj}

def obs_configure_rtmp(client: ReqClient, server: str, key: str, server_override: Optional[str] = None) -> None:
    """RTMP 커스텀 서비스 설정. 설정이 동일하면 재설정 생략."""
    def _norm(s: Optional[str]) -> str:
        return (s or "").rstrip("/").strip()

    target_server = server_override or server

    # 현재 서비스 설정 확인
    cur = client.get_stream_service_settings()
    ssett = _dataclass_to_dict_maybe(getattr(cur, "stream_service_settings", {}) or {})
    cur_server = _norm(ssett.get("server"))
    cur_key    = ssett.get("key")

    need_change = (_norm(target_server) != cur_server) or (key != cur_key)

    if not need_change:
        if SKIP_RECONFIG_IF_MATCH:
            print("[OBS] RTMP 설정이 이미 동일 → 재설정 생략")
            return

    # 위치 인자 호출(버전 차이 회피)
    client.set_stream_service_settings(
        "rtmp_custom",
        {"server": target_server, "key": key, "use_auth": False}
    )
    print(f"[OBS] RTMP 설정 적용: server={target_server} | key={key[:6]}********")

def obs_start_stream(client: ReqClient, scene: Optional[str] = None) -> None:
    if scene:
        print(f"[OBS] 장면 전환 → '{scene}' 후 스트리밍 시작")
        client.set_current_program_scene(scene)
    else:
        print("[OBS] 장면 전환 없이 스트리밍 시작")
    client.start_stream()

def obs_stop_stream(client: ReqClient) -> None:
    client.stop_stream()

def wait_stream_active(client: ReqClient, timeout: float, interval: float) -> bool:
    """스트림 활성(output_active=True)까지 대기"""
    t0 = time.time()
    while time.time() - t0 < timeout:
        try:
            st = client.get_stream_status()
            if getattr(st, "output_active", False):
                return True
        except Exception:
            pass
        time.sleep(interval)
    return False

def ensure_recording_started(client: ReqClient) -> None:
    """녹화가 켜져 있지 않으면 StartRecord"""
    try:
        rs = client.get_record_status()
        if getattr(rs, "output_active", False):
            print("[OBS] 이미 녹화 중 → [녹화시작] 생략")
            return
    except Exception as e:
        print(f"[OBS] 녹화 상태 조회 실패(무시): {e}")

    try:
        client.start_record()
        print("[OBS] [녹화시작] 동작 완료 (녹화 시작)")
    except obs_error.OBSSDKRequestError as e:
        print(f"[ERROR] StartRecord 요청 실패: {e}")
    except Exception as e:
        print(f"[ERROR] StartRecord 중 예외: {e}")

# =========================
# 메인
# =========================
def main():
    # 0) OBS 먼저 확인: 이미 방송 중이면 즉시 종료
    client = obs_connect()
    st = client.get_stream_status()
    is_active = getattr(st, "output_active", False)
    if ABORT_IF_OBS_ACTIVE and is_active:
        print("[ERROR] OBS가 이미 방송 중입니다. 스크립트를 종료합니다. (StartStream 수행하지 않음)")
        sys.exit(100)

    # 1) YouTube 서비스
    yt = youtube_service()

    # 2) 스트림(키) 재사용 또는 생성
    sinfo = find_or_create_stream(yt)

    # 3) 방송 생성 & 바인딩
    bcast_id = create_broadcast(yt, start_in_minutes=START_IN_MINUTES)
    bind_broadcast(yt, bcast_id, sinfo.id)
    print(f"[YouTube] 방송 생성 및 바인딩 완료: broadcast_id={bcast_id}, stream_id={sinfo.id}")
    print(f"[YouTube] RTMP: {sinfo.ingestion_address}  |  Stream Key: {sinfo.stream_key}")

    # 3-1) 방송(영상) URL 세트 출력 + 보조 정보
    urls = build_youtube_urls(bcast_id)

    chat_id = None
    try:
        b = fetch_broadcast_snippet(yt, bcast_id)
        if b:
            chat_id = b.get("snippet", {}).get("liveChatId")
    except Exception as e:
        print(f"[YouTube] liveChatId 조회 중 예외(무시): {e}")

    channel_live_url = None
    try:
        ch_id = fetch_my_channel_id(yt)
        if ch_id:
            channel_live_url = f"https://www.youtube.com/channel/{ch_id}/live"
    except Exception as e:
        print(f"[YouTube] 채널 ID 조회 중 예외(무시): {e}")

    print("[YouTube] Watch URL :", urls["watch_url"])
    print("[YouTube] Short URL :", urls["short_url"])
    print("[YouTube] Embed URL :", urls["embed_url"])
    print("[YouTube] Studio URL:", urls["studio_url"])
    print("[YouTube] Chat Popout URL:", urls["chat_popout_url"])
    if channel_live_url:
        print("[YouTube] Channel Live URL:", channel_live_url)
    if chat_id:
        print("[YouTube] liveChatId:", chat_id)

    if SAVE_INFO_JSON:
        payload = {
            "broadcast_id": bcast_id,
            "stream_id": sinfo.id,
            "rtmp": {"server": sinfo.ingestion_address, "stream_key": sinfo.stream_key},
            "urls": urls,
            "liveChatId": chat_id,
            "channel_live_url": channel_live_url,
            "created_at": datetime.now(timezone.utc).isoformat()
        }
        try:
            with open(LIVE_INFO_FILE, "w", encoding="utf-8") as f:
                json.dump(payload, f, ensure_ascii=False, indent=2)
            print(f"[YouTube] 라이브 정보 저장: {LIVE_INFO_FILE}")
        except Exception as e:
            print(f"[YouTube] 라이브 정보 저장 실패: {e}")

    # 4) 시작 직전 상태 재확인
    st2 = client.get_stream_status()
    if getattr(st2, "output_active", False):
        print("[ERROR] OBS 방송이 이미 시작되었습니다. StartStream을 수행하지 않고 종료합니다.")
        sys.exit(101)

    # 5) OBS RTMP 설정
    obs_configure_rtmp(
        client,
        server=sinfo.ingestion_address,
        key=sinfo.stream_key,
        server_override=RTMPS_SERVER
    )

    # 6) 장면 전환 + 송출 시작
    try:
        obs_start_stream(client, scene=OBS_SCENE_ON_START)
        print("[OBS] 스트리밍 시작")
    except obs_error.OBSSDKRequestError as e:
        print(f"[ERROR] StartStream 요청 실패: {e}")
        sys.exit(102)

    # ▶ 타임아웃 기준 시각
    started_at = time.time()

    # 6-1) (선택) 스트림 활성 확인
    active_ok = True
    if STREAM_ACTIVE_WAIT_TIMEOUT > 0:
        active_ok = wait_stream_active(client, STREAM_ACTIVE_WAIT_TIMEOUT, STREAM_ACTIVE_POLL_INTERVAL)
        if not active_ok:
            print("[WARN] 스트림 활성화 확인 타임아웃")

    # 6-2) KST 기준 자동 제목/설명 업데이트
    now_kst = datetime.now(KST)
    auto_title = compute_youtube_title_kst(now_kst)
    try:
        update_broadcast_title_and_desc(yt, bcast_id, auto_title, YOUTUBE_DESC_ON_LIVE)
    except Exception as e:
        print(f"[WARN] 제목/설명 업데이트 실패(무시): {e}")

    # 6-3) 스트림이 활성화되었으면 자동 녹화 시작
    if AUTO_START_RECORDING:
        if active_ok:
            ensure_recording_started(client)
        else:
            print("[WARN] 스트림 활성 미확인 → [녹화시작] 생략")

    # 7) 신호 처리 및 자동 분리 타이머
    interrupted = False
    detach_requested = False
    auto_detach = False  # 타임아웃에 의한 분리 여부

    def handle_sigint(signum, frame):
        nonlocal interrupted, detach_requested
        if DETACH_ON_CTRL_C:
            detach_requested = True
            interrupted = True
            print("\n[SYS] Ctrl+C 감지: 스크립트만 종료합니다. (OBS/YouTube 유지)")
        else:
            interrupted = True
            print("\n[SYS] 종료 요청 수신(Ctrl+C). 정리 중...")

    signal.signal(signal.SIGINT, handle_sigint)

    try:
        while not interrupted:
            time.sleep(1.5)
            if RUN_TIME_LIMIT_SEC and (time.time() - started_at) >= RUN_TIME_LIMIT_SEC:
                print(f"[SYS] 자동 분리 타임아웃 도달({RUN_TIME_LIMIT_SEC}초): 스크립트만 종료, 방송 유지")
                auto_detach = True
                interrupted = True
                break
    finally:
        # Detach 모드면 정리 생략하고 즉시 종료
        if (DETACH_ON_CTRL_C and detach_requested) or (DETACH_ON_TIMEOUT and auto_detach):
            print("[SYS] Detach 모드: 정리 작업 생략. 방송은 계속 진행됩니다.")
            return  # main() 정상 리턴 → __main__에서 exit(0)

        # 기본: 안전 종료(OBS stop → YouTube complete)
        try:
            obs_stop_stream(client)
            print("[OBS] 스트리밍 중지")
        except obs_error.OBSSDKError as e:
            print(f"[OBS] 중지 중 예외(무시 가능): {e}")
        except Exception as e:
            print(f"[OBS] 중지 중 예외(무시 가능): {e}")

        try:
            transition_broadcast(yt, bcast_id, "complete")
            print("[YouTube] 방송 complete 전환")
        except Exception as e:
            print(f"[YouTube] complete 전환 중 예외(무시 가능): {e}")

    print("[SYS] 정상 종료")

if __name__ == "__main__":
    try:
        main()
        # main이 정상 리턴(Detach 포함)하면 0으로 종료
        sys.exit(0)
    except KeyboardInterrupt:
        # 핸들러 밖으로 전파돼도 방송 상태는 건드리지 않음
        print("\n[SYS] Ctrl+C로 종료되었습니다. (방송 상태는 변경하지 않음)")
        sys.exit(0)
    except Exception as e:
        print(f"[FATAL] 예기치 못한 오류: {e}")
        sys.exit(2)
