"""Backend regression tests for Samaritan Laravel API (iteration 4)."""
import os
import json
import time
import re
import requests
import pytest

BASE_URL = os.environ.get("REACT_APP_BACKEND_URL", "http://localhost:8001").rstrip("/")
HDRS = {"Accept": "application/json", "Content-Type": "application/json"}


def _login(email, password="Password123!"):
    r = requests.post(f"{BASE_URL}/api/v1/auth/login", json={"email": email, "password": password}, headers=HDRS, timeout=15)
    assert r.status_code == 200, f"login failed {email}: {r.status_code} {r.text}"
    return r.json()["token"], r.json()["user"]


@pytest.fixture(scope="session")
def member_token():
    return _login("juan.dela.cruz@gmail.com")[0]


@pytest.fixture(scope="session")
def admin_token():
    return _login("admin@samaritan.com")[0]


@pytest.fixture(scope="session")
def super_token():
    return _login("superadmin@samaritan.com")[0]


@pytest.fixture(scope="session")
def manager_token():
    return _login("manager.bongabong@samaritan.com")[0]


def auth(tok):
    return {**HDRS, "Authorization": f"Bearer {tok}"}


# ---------------- Health & Auth ----------------
def test_health():
    r = requests.get(f"{BASE_URL}/api/health", headers=HDRS, timeout=10)
    assert r.status_code == 200 and r.json().get("ok") is True


def test_login_bad_password():
    r = requests.post(f"{BASE_URL}/api/v1/auth/login", json={"email": "juan.dela.cruz@gmail.com", "password": "wrong"}, headers=HDRS, timeout=10)
    assert r.status_code in (401, 422)


def test_me(member_token):
    r = requests.get(f"{BASE_URL}/api/v1/auth/me", headers=auth(member_token), timeout=10)
    assert r.status_code == 200
    data = r.json()
    u = data.get("user", data)
    assert u["email"] == "juan.dela.cruz@gmail.com"


# ---------------- RBAC & auth guards ----------------
def test_dashboard_unauth_json_401():
    r = requests.get(f"{BASE_URL}/api/v1/member/dashboard", headers=HDRS, timeout=10)
    assert r.status_code == 401
    assert "Unauthenticated" in r.text or r.json().get("errors")


def test_internal_tool_requires_secret():
    r = requests.post(f"{BASE_URL}/api/v1/internal/ai/tool", json={"name": "x", "arguments": {}}, headers=HDRS, timeout=10)
    assert r.status_code == 401


def test_member_cannot_approve(member_token):
    r = requests.post(f"{BASE_URL}/api/v1/agent/actions/1/approve", headers=auth(member_token), timeout=10)
    assert r.status_code == 403


def test_manager_cannot_approve(manager_token):
    r = requests.post(f"{BASE_URL}/api/v1/agent/actions/1/approve", headers=auth(manager_token), timeout=10)
    assert r.status_code == 403


def test_manager_cannot_see_knowledge(manager_token):
    r = requests.get(f"{BASE_URL}/api/v1/knowledge", headers=auth(manager_token), timeout=10)
    assert r.status_code == 403


# ---------------- Member dashboard ----------------
def test_member_dashboard(member_token):
    r = requests.get(f"{BASE_URL}/api/v1/member/dashboard", headers=auth(member_token), timeout=15)
    assert r.status_code == 200
    d = r.json()
    # Validate shape - at least one of these keys should be present
    assert any(k in d for k in ("balance", "account", "stats", "plan", "member"))


def test_notifications(member_token):
    r = requests.get(f"{BASE_URL}/api/v1/notifications", headers=auth(member_token), timeout=10)
    assert r.status_code == 200
    assert isinstance(r.json(), (list, dict))


# ---------------- Chat sessions ----------------
def test_chat_session_crud(member_token):
    # Create
    r = requests.post(f"{BASE_URL}/api/v1/chat/sessions", headers=auth(member_token), json={"title": "TEST session"}, timeout=10)
    assert r.status_code in (200, 201), r.text
    sid = r.json().get("id") or r.json().get("session_id") or r.json().get("sid")
    assert sid, f"no session id in {r.json()}"

    # List
    r = requests.get(f"{BASE_URL}/api/v1/chat/sessions", headers=auth(member_token), timeout=10)
    assert r.status_code == 200

    # Messages (empty)
    r = requests.get(f"{BASE_URL}/api/v1/chat/sessions/{sid}/messages", headers=auth(member_token), timeout=10)
    assert r.status_code == 200

    # Delete
    r = requests.delete(f"{BASE_URL}/api/v1/chat/sessions/{sid}", headers=auth(member_token), timeout=10)
    assert r.status_code in (200, 204)


# ---------------- Public chat ----------------
def test_public_chat_create_and_message():
    r = requests.post(f"{BASE_URL}/api/v1/public/chat/sessions", headers=HDRS, timeout=10)
    assert r.status_code in (200, 201), r.text
    sid = r.json().get("id") or r.json().get("session_id") or r.json().get("sid")
    assert sid
    r = requests.get(f"{BASE_URL}/api/v1/public/chat/sessions/{sid}/messages", headers=HDRS, timeout=10)
    assert r.status_code == 200


# ---------------- SSE streaming (member asks balance in Filipino) ----------------
def _consume_sse(resp, max_seconds=30):
    """Collect SSE events until 'done' or timeout."""
    deltas = []
    tool_events = []
    done = False
    start = time.time()
    for raw in resp.iter_lines(decode_unicode=True):
        if raw is None:
            continue
        if not raw:
            continue
        if raw.startswith("data:"):
            payload = raw[5:].strip()
            try:
                evt = json.loads(payload)
            except Exception:
                continue
            t = evt.get("type")
            if t == "delta":
                deltas.append(evt.get("text") or evt.get("content") or evt.get("delta") or "")
            elif t in ("tool_start", "tool_result"):
                tool_events.append(evt)
            elif t == "done":
                done = True
                break
            elif t == "error":
                break
        if time.time() - start > max_seconds:
            break
    return "".join(deltas), tool_events, done


def test_member_chat_balance_filipino(member_token):
    """Member asks balance in Filipino -> reply contains 8,250 and Filipino."""
    r = requests.post(f"{BASE_URL}/api/v1/chat/sessions", headers=auth(member_token), json={"title": "TEST balance"}, timeout=10)
    sid = r.json().get("id") or r.json().get("session_id") or r.json().get("sid")
    assert sid

    with requests.post(
        f"{BASE_URL}/api/v1/chat/sessions/{sid}/message",
        headers={**auth(member_token), "Accept": "text/event-stream"},
        json={"text": "Magkano pa ang balance ko?"},
        stream=True,
        timeout=45,
    ) as resp:
        assert resp.status_code == 200, resp.text[:300]
        text, tools, done = _consume_sse(resp, max_seconds=35)

    print("REPLY:", text[:400])
    assert done, "SSE did not reach done"
    assert len(text) > 10
    # Must contain the exact balance figure
    assert "8,250" in text or "8250" in text, f"balance not in reply: {text[:300]}"

    # cleanup
    requests.delete(f"{BASE_URL}/api/v1/chat/sessions/{sid}", headers=auth(member_token), timeout=10)


# ---------------- Agent actions listing ----------------
def test_agent_actions_admin_list(admin_token):
    r = requests.get(f"{BASE_URL}/api/v1/agent/actions", headers=auth(admin_token), timeout=10)
    assert r.status_code == 200
    data = r.json()
    assert isinstance(data, (list, dict))


def test_agent_actions_counts(admin_token):
    r = requests.get(f"{BASE_URL}/api/v1/agent/actions/counts", headers=auth(admin_token), timeout=10)
    assert r.status_code == 200
    d = r.json()
    assert any(k in d for k in ("waiting", "approved", "rejected", "all", "pending", "proposed"))


# ---------------- Approvals: double-decide 409 ----------------
def test_double_reject_returns_409(admin_token):
    # Find a waiting action
    r = requests.get(f"{BASE_URL}/api/v1/agent/actions", headers=auth(admin_token), timeout=10, params={"status": "waiting"})
    items = r.json() if isinstance(r.json(), list) else (r.json().get("data") or r.json().get("items") or [])
    waiting = [x for x in items if (x.get("status") in ("waiting", "waiting_approval", "pending"))]
    if not waiting:
        pytest.skip("No waiting action available to test 409")
    aid = waiting[0]["id"]
    r1 = requests.post(f"{BASE_URL}/api/v1/agent/actions/{aid}/reject", headers=auth(admin_token), json={"note": "TEST double"}, timeout=15)
    assert r1.status_code in (200, 201), r1.text
    r2 = requests.post(f"{BASE_URL}/api/v1/agent/actions/{aid}/reject", headers=auth(admin_token), json={"note": "TEST double 2"}, timeout=15)
    assert r2.status_code == 409, f"expected 409 got {r2.status_code}: {r2.text[:200]}"


# ---------------- Knowledge CRUD ----------------
def test_knowledge_crud(admin_token):
    # Create
    payload = {"title": "TEST article", "category": "plan", "body": "test body content"}
    r = requests.post(f"{BASE_URL}/api/v1/knowledge", headers=auth(admin_token), json=payload, timeout=10)
    assert r.status_code in (200, 201), r.text
    kid = r.json().get("id")
    assert kid

    # List
    r = requests.get(f"{BASE_URL}/api/v1/knowledge", headers=auth(admin_token), timeout=10)
    assert r.status_code == 200

    # Update
    r = requests.put(f"{BASE_URL}/api/v1/knowledge/{kid}", headers=auth(admin_token), json={"title": "TEST article updated", "category": "plan", "body": "updated"}, timeout=10)
    assert r.status_code in (200, 204)

    # Delete
    r = requests.delete(f"{BASE_URL}/api/v1/knowledge/{kid}", headers=auth(admin_token), timeout=10)
    assert r.status_code in (200, 204)


# ---------------- Staff overview ----------------
def test_staff_overview(admin_token):
    r = requests.get(f"{BASE_URL}/api/v1/staff/overview", headers=auth(admin_token), timeout=10)
    assert r.status_code == 200
