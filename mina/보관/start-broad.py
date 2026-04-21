from googleapiclient.discovery import build
from google_auth_oauthlib.flow import InstalledAppFlow
import pickle
from datetime import datetime, timedelta
from google.auth.transport.requests import Request
import os
import asyncio
import websockets
import json


SCOPES = ['https://www.googleapis.com/auth/youtube.force-ssl']

def authenticate():
    creds = None
    if os.path.exists('token.pickle'):
        with open('token.pickle', 'rb') as token:
            creds = pickle.load(token)
    if not creds or not creds.valid:
        if creds and creds.expired and creds.refresh_token:
            creds.refresh(Request())
        else:
            flow = InstalledAppFlow.from_client_secrets_file('client_secret.json', SCOPES)
            creds = flow.run_local_server(port=8080)
        with open('token.pickle', 'wb') as token:
            pickle.dump(creds, token)
    return creds

def get_youtube_service():
    credentials = authenticate()
    return build('youtube', 'v3', credentials=credentials)

def create_youtube_broadcast(youtube):
    request = youtube.liveBroadcasts().insert(
        part="snippet,contentDetails,status",
        body={
            "snippet": {
                "title": "Auto Live Stream Test",
                "scheduledStartTime": (datetime.utcnow() + timedelta(minutes=1)).isoformat("T") + "Z"
            },
            "status": {"privacyStatus": "private"},
            "contentDetails": {"enableAutoStart": True, "enableAutoStop": True, "enableLiveChat": False}
        }
    )
    response = request.execute()
    return response["id"]

def create_youtube_stream(youtube):
    request = youtube.liveStreams().insert(
        part="snippet,cdn,contentDetails",
        body={
            "snippet": {"title": "Auto Stream"},
            "cdn": {
                "frameRate": "30fps",
                "resolution": "720p",
                "ingestionType": "rtmp"
            }
        }
    )
    response = request.execute()
    return response["id"], response["cdn"]["ingestionInfo"]

def bind_stream_and_broadcast(youtube, broadcast_id, stream_id):
    youtube.liveBroadcasts().bind(
        part="id,contentDetails",
        id=broadcast_id,
        streamId=stream_id
    ).execute()

def get_latest_stream_info(youtube):
    response = youtube.liveStreams().list(
        part="cdn,snippet",
        mine=True,
        maxResults=1
    ).execute()

    if not response["items"]:
        raise Exception("스트림이 존재하지 않습니다.")

    stream = response["items"][0]
    ingestion_info = stream["cdn"]["ingestionInfo"]

    return {
        "streamId": stream["id"],
        "title": stream["snippet"]["title"],
        "rtmp_url": ingestion_info["ingestionAddress"],
        "stream_key": ingestion_info["streamName"]
    }

def run_obs_stream_start(rtmp_url, stream_key):
    asyncio.run(set_stream_settings_and_start_stream(rtmp_url, stream_key))

async def set_obs_stream_settings(rtmp_url, stream_key):
    async with websockets.connect("ws://localhost:4455") as ws:
        # 1️⃣ Identify 메시지 전송
        await ws.send(json.dumps({
            "op": 1,
            "d": {
                "rpcVersion": 1
            }
        }))
        
        # 2️⃣ Identify 응답 대기 (정상 응답: {"op":2, ...})
        while True:
            message = await ws.recv()
            response = json.loads(message)
            if response.get("op") == 2:  # Identified
                print("✅ OBS WebSocket 인증 성공")
                break

        # 3️⃣ 스트림 설정 요청 전송
        await ws.send(json.dumps({
            "op": 6,
            "d": {
                "requestType": "SetStreamSettings",
                "requestId": "set_stream_settings",
                "requestData": {
                    "streamServiceType": "rtmp_custom",
                    "streamServiceSettings": {
                        "server": rtmp_url,
                        "key": stream_key,
                        "useAuthentication": False
                    }
                }
            }
        }))
    # Get current stream settings
        await ws.send(json.dumps({
                "op": 6,
                "d": {
                    "requestType": "GetStreamSettings",
                    "requestId": "get_stream_settings"
                }
              }))
        resp = await ws.recv()
        print("🛠 현재 OBS 스트림 설정:", resp)
        # 4️⃣ 응답 출력
        response = await ws.recv()
        print("🎯 OBS 스트림 설정 응답:", response)


import asyncio
import json
import websockets

OBS_WS_URI = "ws://localhost:4455"

async def set_stream_settings_and_start_stream(rtmp_url, stream_key):
    async with websockets.connect(OBS_WS_URI) as ws:
        # 1️⃣ Identify 요청
        await ws.send(json.dumps({
            "op": 1,
            "d": {
                "rpcVersion": 1
            }
        }))

        # 2️⃣ Identify 응답 대기
        while True:
            message = await ws.recv()
            response = json.loads(message)
            if response.get("op") == 2:  # Successfully identified
                print("✅ OBS WebSocket 인증 성공")
                break

        # 3️⃣ SetStreamSettings 요청
        await ws.send(json.dumps({
            "op": 6,
            "d": {
                "requestType": "SetStreamSettings",
                "requestId": "set_stream_settings",
                "requestData": {
                    "streamServiceType": "rtmp_custom",
                    "streamServiceSettings": {
                        "server": rtmp_url,
                        "key": stream_key,
                        "useAuthentication": False
                    }
                }
            }
        }))
        result = await ws.recv()
        print("🔧 OBS 스트림 설정 완료:", result)

        # 4️⃣ 방송 시작 요청 (StartStream)
        await ws.send(json.dumps({
            "op": 6,
            "d": {
                "requestType": "StartStream",
                "requestId": "start_stream"
            }
        }))
        start_result = await ws.recv()
        print("📡 방송 시작 명령 전송 완료:", start_result)



# 실행 예시
youtube = get_youtube_service()
broadcast_id = create_youtube_broadcast(youtube)
stream_id, ingestion_info = create_youtube_stream(youtube)
bind_stream_and_broadcast(youtube, broadcast_id, stream_id)
print('방송과 RTMP 정보가 성공적으로 생성되었습니다.')
print("방송 URL: https://www.youtube.com/watch?v=" + broadcast_id)
print("스트림 서버 URL: " + ingestion_info["ingestionAddress"])
print("스트림 키: " + ingestion_info["streamName"])
#print(ingestion_info)

# 실행
stream_info = get_latest_stream_info(youtube)
# 출력
print("✅ 가져온 RTMP 정보:")
print("  URL :", stream_info["rtmp_url"])
print("  KEY :", stream_info["stream_key"])
# OBS 설정 + 방송 시작
run_obs_stream_start(stream_info["rtmp_url"], stream_info["stream_key"])

