# -*- coding: utf-8 -*-
"""
start-youtube.py
- YouTube 방송 생성/바인딩 + OBS 자동 송출 시작/종료
- Python 3.10+ / Windows
- obsws_python (OBS WebSocket 5.x) 사용
"""

import os
import sys
import signal
import socket
import time
import pickle
from dataclasses import dataclass
from typing import Optional
from datetime import datetime, timedelta, timezone

from googleapiclient.discovery import build
from google.auth.transport.requests import Request
from google_auth_oauthlib.flow import InstalledAppFlow

from obsws_python import ReqClient, error as obs_error

# =========================
# 환경설정
# =========================
SCOPES = ['https://www.googleapis.com/auth/youtube.force-ssl']
CLIENT_SECRET_FILE = 'client_secret.json'   # 동일 폴더에 두세요
TOKEN_FILE = 'token.pickle'

# 방송/스트림 메타
BCAST_TITLE = "Auto Live Stream Test"      # 방송 제목
STREAM_TITLE = "Auto Stream"               # 재사용할 스트림 제목
PRIVACY = "unlisted"                       # "public" | "unlisted" | "private"
LATENCY = "low"                            # "normal" | "low" | "ultraLow"
AUTO_START = True
AUTO_STOP = True
START_IN_MINUTES = 1                       # 지금으로부터 N분 뒤 시작 예약

# OBS WebSocket
OBS_URL = "ws://192.168.11.3:4455"            # ws(4455) / wss(4456)
OBS_PASSWORD = "Inhappy0691"                    # OBS > 도구 > WebSocket 서버 설정
OBS_SCENE_ON_START = "예배실황"             # 시작 시 전환할 장면명

# RTMPS 강제 사용 시 값을 넣으세요(없으면 None)
# 예: RTMPS_SERVER = "rtmps://a.rtmps.youtube.com/live2"
RTMPS_SERVER = None

RUN_DURATION_SEC = 5   # 0이면 기존처럼 무한대기. >0이면 해당 초만큼만 방송 후 자동 종료
AUTO_EXIT_OBS = True   # 방송 종료 시 OBS도 같이 종료(이미 쓰셨다면 유지)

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
    """로컬 OAuth 콜백 포트 확보"""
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
    """
    제목이 STREAM_TITLE인 기존 liveStream을 찾고, 없으면 새로 만든다.
    반환: StreamInfo(id, ingestion_address, stream_key)
    """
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
        "cdn": {
            "frameRate": "30fps",
            "resolution": "720p",
            "ingestionType": "rtmp"
        }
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
        "snippet": {
            "title": BCAST_TITLE,
            "scheduledStartTime": start_time_iso
        },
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
    youtube.liveBroadcasts().bind(
        part="id,contentDetails",
        id=broadcast_id,
        streamId=stream_id
    ).execute()


def transition_broadcast(youtube, broadcast_id: str, status: str) -> None:
    """
    status: 'testing' | 'live' | 'complete'
    보통 OBS가 송출을 시작하면 자동으로 'live'가 되므로 종료 시 'complete'만 호출해도 충분.
    """
    youtube.liveBroadcasts().transition(
        part="status",
        id=broadcast_id,
        broadcastStatus=status
    ).execute()


# =========================
# OBS 제어
# =========================
def obs_connect(max_retry: int = 3, delay_sec: float = 1.5) -> ReqClient:
    last_err = None
    for i in range(1, max_retry + 1):
        try:
            client = ReqClient(url=OBS_URL, password=OBS_PASSWORD, timeout=8)
            client.get_version()  # 연결 확인
            return client
        except Exception as e:
            last_err = e
            print(f"[OBS] 연결 실패({i}/{max_retry}): {e}")
            time.sleep(delay_sec)
    raise RuntimeError(f"OBS 연결 실패: {last_err}")


def _dataclass_to_dict_maybe(obj):
    """dataclass/객체면 dict로 변환, dict면 그대로 반환"""
    if isinstance(obj, dict):
        return obj
    if hasattr(obj, "__dict__"):
        return dict(obj.__dict__)
    # obsws_python 일부 타입은 .__iter__ 제공 가능성도 있으나 보수적으로 처리
    return {"value": obj}


def obs_configure_rtmp(client: ReqClient, server: str, key: str, server_override: Optional[str] = None) -> None:
    """
    rtmp 커스텀 서비스 설정 적용
    - set_stream_service_settings: 버전차이 회피 위해 "위치 인자" 사용
    - get_stream_service_settings: dataclass 반환 → 속성 접근 후 dict 보정
    """
    target_server = server_override or server

    # ✅ 위치 인자 호출 (버전별 키워드 인자 차이 회피)
    client.set_stream_service_settings(
        "rtmp_custom",
        {
            "server": target_server,  # 예: rtmp://a.rtmp.youtube.com/live2
            "key": key,
            "use_auth": False
        }
    )

    # ✅ 반환값은 dataclass/객체: 속성 접근
    cur = client.get_stream_service_settings()
    sst = getattr(cur, "stream_service_type", None)
    ssett = getattr(cur, "stream_service_settings", {}) or {}
    ssett = _dataclass_to_dict_maybe(ssett)

    srv = ssett.get("server")
    key_masked = (ssett.get("key") or "")
    if key_masked:
        key_masked = key_masked[:6] + "********"
    else:
        key_masked = "N/A"

    print(f"[OBS] StreamServiceType={sst} | server={srv} | key={key_masked}")


def obs_start_stream(client: ReqClient, scene: Optional[str] = None) -> None:
    if scene:
        client.set_current_program_scene(scene)
    client.start_stream()


def obs_stop_stream(client: ReqClient) -> None:
    client.stop_stream()


# =========================
# 메인
# =========================
def main():
    # 1) YouTube 서비스
    yt = youtube_service()

    # 2) 스트림(키) 재사용 또는 생성
    sinfo = find_or_create_stream(yt)

    # 3) 방송 생성 & 바인딩
    bcast_id = create_broadcast(yt, start_in_minutes=START_IN_MINUTES)
    bind_broadcast(yt, bcast_id, sinfo.id)
    print(f"[YouTube] 방송 생성 및 바인딩 완료: broadcast_id={bcast_id}, stream_id={sinfo.id}")
    print(f"[YouTube] RTMP: {sinfo.ingestion_address}  |  Stream Key: {sinfo.stream_key}")

    # 4) OBS 연결
    client = obs_connect()

    # 5) OBS RTMP 설정 주입(필요 시 RTMPS로 강제 가능)
    obs_configure_rtmp(
        client,
        server=sinfo.ingestion_address,
        key=sinfo.stream_key,
        server_override=RTMPS_SERVER
    )

    # 6) 장면 전환 + 송출 시작
    obs_start_stream(client, scene=OBS_SCENE_ON_START)
    print("[OBS] 스트리밍 시작")

    # 7) 종료 시그널 처리(Ctrl+C)
    interrupted = False

    def handle_sigint(signum, frame):
        nonlocal interrupted
        interrupted = True
        print("\n[SYS] 종료 요청 수신(Ctrl+C). 정리 중...")

    signal.signal(signal.SIGINT, handle_sigint)

    try:
        while not interrupted:
            time.sleep(1.5)
    finally:
        # 8) 안전 종료: OBS 정지 → YouTube complete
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
    except KeyboardInterrupt:
        print("\n[SYS] 강제 종료 감지. 종료 처리 시도 없이 프로그램 종료.")
        sys.exit(1)
    except Exception as e:
        print(f"[FATAL] 예기치 못한 오류: {e}")
        sys.exit(2)
