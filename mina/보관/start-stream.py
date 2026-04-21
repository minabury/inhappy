
import asyncio
import json
import websockets
from googleapiclient.discovery import build
from google_auth_oauthlib.flow import InstalledAppFlow
from google.auth.transport.requests import Request
from datetime import datetime, timedelta
import pickle
import os

SCOPES = ['https://www.googleapis.com/auth/youtube.force-ssl']
OBS_WS_URI = "ws://localhost:4455"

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
                "title": "기본",
                "scheduledStartTime": (datetime.utcnow() + timedelta(minutes=1)).isoformat("T") + "Z"
            },
            "status": {"privacyStatus": "private"},
            "contentDetails": {"enableAutoStart": True, "enableAutoStop": True, "enableLiveChat": False}
        }
    )
    response = request.execute()
    return response["id"]

def get_persistent_stream(youtube):
    request = youtube.liveStreams().list(
        part="id,snippet,cdn",
        mine=True,
        maxResults=10
    )
    response = request.execute()

    for stream in response.get("items", []):
        title = stream["snippet"]["title"]
        ingestion = stream["cdn"]["ingestionInfo"]
        if "기본" in title or "persistent" in title.lower():
            return {
                "streamId": stream["id"],
                "title": title,
                "rtmp_url": ingestion["ingestionAddress"],
                "stream_key": ingestion["streamName"]
            }

    raise Exception("⚠️ 고정 스트림이 존재하지 않거나 조건에 맞는 스트림을 찾지 못했습니다.")

def bind_stream_and_broadcast(youtube, broadcast_id, stream_id):
    youtube.liveBroadcasts().bind(
        part="id,contentDetails",
        id=broadcast_id,
        streamId=stream_id
    ).execute()

def main():
    youtube = get_youtube_service()
    persistent_stream = get_persistent_stream(youtube)

    broadcast_id = create_youtube_broadcast(youtube)
    bind_stream_and_broadcast(youtube, broadcast_id, persistent_stream['streamId'])

    print("✅ 방송과 고정 스트림 바인딩 완료")
    print("방송 URL: https://www.youtube.com/watch?v=" + broadcast_id)
    print("RTMP 서버:", persistent_stream['rtmp_url'])
    print("스트림 키:", persistent_stream['stream_key'])
    print("✅ OBS는 수동 설정된 스트림키를 그대로 사용하도록 유지됨")

if __name__ == "__main__":
    main()
