import asyncio
import json
import os
import uuid

import httpx
from dotenv import load_dotenv
from fastapi import FastAPI, Header, HTTPException
from fastapi.responses import StreamingResponse
from pydantic import BaseModel

load_dotenv()
API_KEY = os.environ.get("LLM_API_KEY", "")
BASE_URL = os.environ.get("LLM_BASE_URL", "https://api.openai.com/v1").rstrip("/")
MODEL = os.environ["LLM_MODEL"]
SECRET = os.environ["AI_INTERNAL_SECRET"]
MAX_TOOL_ROUNDS = 6
MAX_RATE_RETRIES = 3

app = FastAPI()


class ChatRequest(BaseModel):
    session_id: str
    system_message: str
    history: list[dict] = []
    user_text: str
    tools: list[dict] = []
    callback_url: str | None = None
    callback_context: dict = {}


def sse(obj: dict) -> str:
    return f"data: {json.dumps(obj, ensure_ascii=False)}\n\n"


async def run_tool(req: ChatRequest, name: str, args: dict) -> dict:
    async with httpx.AsyncClient(timeout=30) as client:
        r = await client.post(req.callback_url, json={**req.callback_context, "name": name, "arguments": args},
                              headers={"X-AI-Secret": SECRET, "Accept": "application/json"})
    try:
        return r.json()
    except ValueError:
        return {"error": f"tool call failed with HTTP {r.status_code}"}


async def stream_completion(client: httpx.AsyncClient, messages: list[dict], tools: list[dict]):
    for attempt in range(MAX_RATE_RETRIES + 1):
        try:
            async for event in stream_completion_once(client, messages, tools):
                yield event
            return
        except httpx.HTTPStatusError as exc:
            if exc.response.status_code != 429 or attempt >= MAX_RATE_RETRIES:
                raise

            try:
                delay = float(exc.response.headers.get("retry-after", "10"))
            except ValueError:
                delay = 10

            delay = max(2, min(delay + 1, 30))
            print(f"[AI RETRY] Rate limited. Waiting {delay}s.", flush=True)
            await asyncio.sleep(delay)


async def stream_completion_once(client: httpx.AsyncClient, messages: list[dict], tools: list[dict]):
    """Yield ('text', str) / ('tool_start', name) while streaming, then ('done', text, tool_calls)."""
    body = {
        "model": MODEL,
        "messages": messages,
        "stream": True,
        "max_completion_tokens": 1024
    }
    if tools:
        body.update(tools=tools, tool_choice="auto")
    headers = {"Authorization": f"Bearer {API_KEY}", "Content-Type": "application/json"}
    text = ""
    calls: dict[int, dict] = {}
    completed = False
    async with client.stream("POST", f"{BASE_URL}/chat/completions", json=body, headers=headers) as r:
        if r.status_code == 429:
            r.raise_for_status()
        if r.status_code >= 400:
            detail = (await r.aread()).decode("utf-8", "replace")[:300]
            raise RuntimeError(f"model API error {r.status_code}: {detail}")
        async for line in r.aiter_lines():
            if not line.startswith("data:"):
                continue
            data = line[5:].strip()
            if data == "[DONE]":
                completed = True
                break
            try:
                choice = json.loads(data)["choices"][0]
            except (ValueError, KeyError, IndexError):
                continue
            if choice.get("finish_reason") in ("length", "content_filter"):
                raise RuntimeError("Model response incomplete.")

            delta = choice.get("delta") or {}
            if delta.get("content"):
                text += delta["content"]
                yield "text", delta["content"]
            for tc in delta.get("tool_calls") or []:
                i = tc.get("index", len(calls) if tc.get("id") else max(len(calls) - 1, 0))
                call = calls.setdefault(i, {"id": "", "name": "", "arguments": ""})
                call["id"] = tc.get("id") or call["id"]
                fn = tc.get("function") or {}
                if fn.get("name") and not call["name"]:
                    call["name"] = fn["name"]
                    yield "tool_start", call["name"]
                call["arguments"] += fn.get("arguments") or ""
    if not completed:
        raise RuntimeError("Model stream interrupted.")

    yield "done", text, [calls[i] for i in sorted(calls)]

async def stream_chat(req: ChatRequest):
    iterator = stream_chat_impl(req)
    deadline = asyncio.get_running_loop().time() + 150

    try:
        while True:
            remaining = deadline - asyncio.get_running_loop().time()
            if remaining <= 0:
                raise asyncio.TimeoutError()

            try:
                event = await asyncio.wait_for(
                    iterator.__anext__(), timeout=remaining
                )
            except StopAsyncIteration:
                return

            yield event

    except asyncio.TimeoutError:
        print("[AI TIMEOUT] Processing deadline reached.", flush=True)
        yield sse({
            "type": "error",
            "message": "AI processing timed out."
        })
    finally:
        await iterator.aclose()


async def stream_chat_impl(req: ChatRequest):
    messages = [{"role": "system", "content": req.system_message}] + [
        {"role": m["role"], "content": m["content"]}
        for m in req.history
        if m.get("role") in ("user", "assistant")
    ] + [{"role": "user", "content": req.user_text}]

    full_text = ""
    tool_events = []

    try:
        async with httpx.AsyncClient(
            timeout=httpx.Timeout(120, connect=15)
        ) as client:

            for _ in range(MAX_TOOL_ROUNDS):
                round_text, calls = "", []

                async for ev in stream_completion(client, messages, req.tools):
                    if ev[0] == "text":
                        yield sse({"type": "delta", "text": ev[1]})

                    elif ev[0] == "tool_start":
                        yield sse({
                            "type": "tool_start",
                            "name": ev[1]
                        })

                    else:
                        round_text, calls = ev[1], ev[2]

                full_text += round_text
                calls = [c for c in calls if c["name"]]

                if not calls:
                    break

                for c in calls:
                    c["id"] = c["id"] or f"call_{uuid.uuid4().hex[:12]}"

                messages.append({
                    "role": "assistant",
                    "content": round_text or None,
                    "tool_calls": [
                        {
                            "id": c["id"],
                            "type": "function",
                            "function": {
                                "name": c["name"],
                                "arguments": c["arguments"] or "{}"
                            }
                        }
                        for c in calls
                    ]
                })

                for c in calls:
                    try:
                        args = json.loads(c["arguments"] or "{}")
                    except ValueError:
                        raise RuntimeError("Invalid AI tool arguments.")

                    if not isinstance(args, dict):
                        raise RuntimeError("Invalid AI tool argument format.")

                    result = await run_tool(req, c["name"], args)

                    tool_events.append({
                        "name": c["name"],
                        "arguments": args,
                        "result": result
                    })

                    yield sse({
                        "type": "tool_result",
                        "name": c["name"],
                        "result": result
                    })

                    messages.append({
                        "role": "tool",
                        "tool_call_id": c["id"],
                        "content": json.dumps(
                            result,
                            ensure_ascii=False,
                            default=str
                        )
                    })

            else:
                raise RuntimeError("AI reached the maximum tool rounds.")

        yield sse({
            "type": "done",
            "text": full_text,
            "tool_events": tool_events
        })

    except Exception as exc:
        print(
            f"[AI ERROR] {type(exc).__name__}: {str(exc)[:300]}",
            flush=True
        )

        yield sse({
            "type": "error",
            "message": "AI service request failed.",
            "text": full_text,
            "tool_events": tool_events
        })

@app.get("/health")
async def health():
    return {"ok": True, "model": MODEL, "base_url": BASE_URL}


@app.post("/chat/stream")
async def chat_stream(req: ChatRequest, x_ai_secret: str = Header(default="")):
    if x_ai_secret != SECRET:
        raise HTTPException(status_code=401, detail="bad secret")
    return StreamingResponse(stream_chat(req), media_type="text/event-stream",
                             headers={"Cache-Control": "no-cache", "X-Accel-Buffering": "no"})
