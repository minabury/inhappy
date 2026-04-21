# -*- coding: utf-8 -*-
"""
stop-live-keep-obs.py
- OBS는 종료하지 않음.
- OBS: 방송(스트리밍) 중이면 StopStream → '대기화면' 장면으로 전환 → 녹화 중이면 StopRecord
- YouTube: 같은 스트림(키)을 쓰는 활성/테스트 방송을 찾아 complete 전환
- 종료 코드:
  0   = 정상 처리
  200 = OBS가 이미 스트리밍 비활성이었음(그래도 '대기화면' 전환, 녹화는 별도 코드)
  210 = OBS가 이미 녹화 비활성이었음
  201 = YouTube에서 대상 스트림을 찾지 못함
  202 = 대상 스트림에 바인딩된 active/testing 방송이 없음
  203 = YouTube API 처리 중 오류
  2   = 예기치 못한 오류
"""

import os, sys, time, json, pickle
from typing import List, Optional

from googleapiclient.discovery import build
from google.auth.transport.requests import Request
from google_auth_oauthlib.flow import InstalledAppFlow

from obsws_python import ReqClient, error as obs_error

# ===== 설정 =====
SCOPES = ['https://www.googleapis.com/auth/youtube.force-ssl']
CLIENT_SECRET_FILE = 'client_secret.json'
TOKEN_FILE = 'token.pickle'

OBS_URL = "ws://127.0.0.1:4455"            # ws(4455) / wss(4456)
OBS_PASSWORD = "Inhappy0691"            # OBS > 도구 > WebSocket 서버 설정

# 전환할 대기 화면 장면명
WAITING_SCENE_NAME = "대기화면"

# YouTube에서 재사용하는 스트림(키) 제목
STREAM_TITLE = "Auto Stream"

# 이전 실행 때 저장한 정보 활용
LIVE_INFO_FILE = "live_info.json"
PREFER_LIVE_INFO_STREAM_ID = True  # live_info.json의 stream_id가 있으면 우선 사용

# ===== 공통 유틸 =====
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
        flow = InstalledAppFlow.from_client_secrets_file(CLIENT_SECRET_FILE, SCOPES)
        creds = flow.run_local_server(port=8091, prompt='consent', authorization_prompt_message='')
    with open(TOKEN_FILE, 'wb') as f:
        pickle.dump(creds, f)
    return creds

def youtube_service():
    return build('youtube', 'v3', credentials=get_credentials())

def obs_connect() -> ReqClient:
    client = ReqClient(url=OBS_URL, password=OBS_PASSWORD, timeout=8)
    client.get_version()
    return client

# ===== OBS 처리 =====
def obs_stop_stream_if_active(client: ReqClient) -> int:
    """
    방송(스트리밍) 중이면 중지. 이미 꺼져 있으면 200.
    """
    try:
        st = client.get_stream_status()
        active = getattr(st, "output_active", False)
    except Exception as e:
        print(f"[OBS] 스트림 상태 조회 실패(무시): {e}")
        active = False

    if active:
        try:
            client.stop_stream()
            print("[OBS] 스트리밍 중지 완료")
            time.sleep(1.0)  # 내부 안정화 약간 대기
            return 0
        except obs_error.OBSSDKError as e:
            print(f"[OBS] StopStream 실패(무시 가능): {e}")
            return 0
        except Exception as e:
            print(f"[OBS] StopStream 중 예외(무시 가능): {e}")
            return 0
    else:
        print("[OBS] 현재 스트리밍 중이 아님")
        return 200

def obs_switch_to_waiting_scene(client: ReqClient, waiting_scene: str) -> None:
    """
    '대기화면' 장면으로 전환(실패해도 치명적 아님)
    """
    try:
        if waiting_scene:
            client.set_current_program_scene(waiting_scene)
            print(f"[OBS] 장면 전환 → '{waiting_scene}'")
    except Exception as e:
        print(f"[OBS] 장면 전환 실패(무시): {e}")

def obs_stop_record_if_active(client: ReqClient) -> int:
    """
    녹화 중이면 중지. 이미 꺼져 있으면 210.
    """
    try:
        rs = client.get_record_status()
        rec_active = getattr(rs, "output_active", False)
    except Exception as e:
        print(f"[OBS] 녹화 상태 조회 실패(무시): {e}")
        rec_active = False

    if rec_active:
        try:
            client.stop_record()
            print("[OBS] 녹화 중지 완료")
            time.sleep(0.5)
            return 0
        except obs_error.OBSSDKError as e:
            print(f"[OBS] StopRecord 실패(무시 가능): {e}")
            return 0
        except Exception as e:
            print(f"[OBS] StopRecord 중 예외(무시 가능): {e}")
            return 0
    else:
        print("[OBS] 현재 녹화 중이 아님")
        return 210

# ===== YouTube 처리 =====
def find_stream_id(youtube, prefer_live_info: bool, stream_title: str) -> Optional[str]:
    # 1) live_info.json의 stream_id 우선
    if prefer_live_info and os.path.exists(LIVE_INFO_FILE):
        try:
            with open(LIVE_INFO_FILE, "r", encoding="utf-8") as f:
                data = json.load(f)
            sid = data.get("stream_id")
            if sid:
                print(f"[YouTube] live_info.json의 stream_id 사용: {sid}")
                return sid
        except Exception as e:
            print(f"[YouTube] live_info.json 읽기 실패(무시): {e}")

    # 2) 제목으로 스트림 검색
    req = youtube.liveStreams().list(part="id,snippet", mine=True, maxResults=50)
    while req is not None:
        res = req.execute()
        for item in res.get("items", []):
            if item["snippet"]["title"] == stream_title:
                print(f"[YouTube] 스트림 발견(title='{stream_title}'): id={item['id']}")
                return item["id"]
        req = youtube.liveStreams().list_next(req, res)
    return None

def list_broadcasts_bound_to_stream(youtube, stream_id: str) -> List[str]:
    """
    mine + broadcastStatus 동시 사용 금지 → mine만으로 목록 조회 후 코드에서 필터링
    active/testing 계열(lifeCycleStatus)만 추출
    """
    ids: List[str] = []
    req = youtube.liveBroadcasts().list(
        part="id,contentDetails,status",
        mine=True,
        maxResults=50
    )
    ACTIVE_STATES = {"live", "testing", "liveStarting", "testStarting"}
    while req is not None:
        res = req.execute()
        for item in res.get("items", []):
            bound = item.get("contentDetails", {}).get("boundStreamId")
            if bound != stream_id:
                continue
            lifecycle = item.get("status", {}).get("lifeCycleStatus")
            if lifecycle in ACTIVE_STATES:
                ids.append(item["id"])
        req = youtube.liveBroadcasts().list_next(req, res)
    return ids

def complete_broadcasts(youtube, bcast_ids: List[str]) -> None:
    for bid in bcast_ids:
        youtube.liveBroadcasts().transition(part="status", id=bid, broadcastStatus="complete").execute()
        print(f"[YouTube] 방송 complete 전환: {bid}")

# ===== 메인 =====
def main():
    # 1) OBS 연결
    try:
        client = obs_connect()
    except Exception as e:
        print(f("[FATAL] OBS 연결 실패: {e}"))
        sys.exit(2)

    # 2) 스트리밍 중이면 중지
    rc_stream = obs_stop_stream_if_active(client)

    # 3) '대기화면' 장면 전환
    obs_switch_to_waiting_scene(client, WAITING_SCENE_NAME)

    # 4) 녹화 중이면 중지 (요청하신 '[녹화중단] 버튼' 웹소켓 동작)
    rc_record = obs_stop_record_if_active(client)

    # 5) YouTube: 같은 스트림을 쓰는 active/testing 방송 종료
    yt = youtube_service()

    stream_id = find_stream_id(yt, PREFER_LIVE_INFO_STREAM_ID, STREAM_TITLE)
    if not stream_id:
        print("[ERROR] 종료 대상 스트림을 찾지 못했습니다(STREAM_TITLE 확인). 처리 중단.")
        sys.exit(201)

    targets = list_broadcasts_bound_to_stream(yt, stream_id)
    if not targets:
        print("[WARN] 대상 스트림에 바인딩된 active/testing 방송이 없습니다. "
              "이미 complete 되었거나 아직 예약(ready) 상태일 수 있습니다.")
        sys.exit(202)

    try:
        complete_broadcasts(yt, targets)
    except Exception as e:
        print(f"[ERROR] YouTube complete 처리 중 오류: {e}")
        sys.exit(203)

    # 6) 종료 코드
    if rc_record == 210 and rc_stream == 200:
        # 둘 다 애초에 꺼져 있었던 경우
        sys.exit(200)
    elif rc_record == 210 and rc_stream != 200:
        # 스트림만 꺼져 있었음 → 녹화는 애초에 꺼져 있었음
        sys.exit(210)
    else:
        sys.exit(0)

if __name__ == "__main__":
    try:
        main()
    except KeyboardInterrupt:
        print("\n[SYS] 사용자가 중단했습니다.")
        sys.exit(2)
    except Exception as e:
        print(f"[FATAL] 예기치 못한 오류: {e}")
        sys.exit(2)
