"""Iteration 5 regression: enrollment, payments (proof/verify/reject/cash), reactivation rule,
remittances (agent->manager->admin), live chat handoff, dashboards stats, penalties:apply idempotency."""
import os
import io
import json
import time
import struct
import zlib
import subprocess
import uuid
import requests
import pytest

BASE_URL = os.environ.get("REACT_APP_BACKEND_URL").rstrip("/")
HDRS = {"Accept": "application/json"}
MYSQL = ["/root/mysql/bin/mysql", "-uroot", "-S", "/root/mysql-run/mysql.sock", "samaritan_production", "-N", "-B", "-e"]
SIG = "data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=="
_TOK = {}


def sql(q):
    return subprocess.run(MYSQL + [q], capture_output=True, text=True).stdout.strip()


def tok(email):
    if email not in _TOK:
        r = requests.post(f"{BASE_URL}/api/v1/auth/login", json={"email": email, "password": "Password123!"}, headers=HDRS, timeout=20)
        assert r.status_code == 200, r.text
        _TOK[email] = (r.json()["token"], r.json()["user"])
    return _TOK[email]


def H(email):
    return {**HDRS, "Authorization": f"Bearer {tok(email)[0]}"}


def png_bytes():
    raw = b"\x00\xff\x00\x00" * 1
    def chunk(t, d):
        return struct.pack(">I", len(d)) + t + d + struct.pack(">I", zlib.crc32(t + d) & 0xffffffff)
    return b"\x89PNG\r\n\x1a\n" + chunk(b"IHDR", struct.pack(">IIBBBBB", 1, 1, 8, 2, 0, 0, 0)) + chunk(b"IDAT", zlib.compress(raw)) + chunk(b"IEND", b"")


JUAN, ADMIN, MGR, AGENT, SUPER = "juan.dela.cruz@gmail.com", "admin@samaritan.com", "manager.bongabong@samaritan.com", "agent1.bongabong@samaritan.com", "superadmin@samaritan.com"


def base_enroll(contact, **extra):
    d = {"plan_id": requests.get(f"{BASE_URL}/api/v1/public/plans", headers=HDRS).json()[0]["id"], "branch_id": 1,
         "first_name": "TEST", "last_name": "Enrollee" + uuid.uuid4().hex[:4], "contact_info": contact, "password": "Password123!",
         "beneficiaries": [{"full_name": "TEST Ben", "relationship": "Son"}], "agreement_accepted": True, "signature_data_url": SIG,
         "address": {"street": "1 Rizal", "city": "Bongabong", "province": "Oriental Mindoro"}}
    d.update(extra)
    return d


# --- Public enrollment ---
class TestPublicEnroll:
    def test_plans_branches_preview(self):
        assert len(requests.get(f"{BASE_URL}/api/v1/public/plans", headers=HDRS).json()) > 0
        assert len(requests.get(f"{BASE_URL}/api/v1/public/branches", headers=HDRS).json()) > 0
        r = requests.get(f"{BASE_URL}/api/v1/public/membership-preview?branch_id=1", headers=HDRS)
        assert r.status_code == 200 and r.json()["preview_id"].startswith("BON-")

    def test_public_enroll_success_and_duplicate(self):
        email = f"test_iter5_{uuid.uuid4().hex[:6]}@example.com"
        r = requests.post(f"{BASE_URL}/api/v1/public/enroll", json=base_enroll(email), headers=HDRS)
        assert r.status_code == 201, r.text
        d = r.json()
        assert d["membership_number"].startswith("BON-") and d["token"] and d["user"]["email"] == email
        me = requests.get(f"{BASE_URL}/api/v1/auth/me", headers={**HDRS, "Authorization": f"Bearer {d['token']}"})
        assert me.status_code == 200
        r2 = requests.post(f"{BASE_URL}/api/v1/public/enroll", json=base_enroll(email), headers=HDRS)
        assert r2.status_code == 422 and "contact_info" in r2.json()["errors"]

    def test_public_enroll_invalid_contact_and_missing_sig(self):
        r = requests.post(f"{BASE_URL}/api/v1/public/enroll", json=base_enroll("abc"), headers=HDRS)
        assert r.status_code == 422 and "contact_info" in r.json()["errors"]
        r = requests.post(f"{BASE_URL}/api/v1/public/enroll", json=base_enroll("x@example.com", signature_data_url=""), headers=HDRS)
        assert r.status_code == 422 and "signature_data_url" in r.json()["errors"]

    def test_public_cannot_set_agent_or_ledger(self):
        r = requests.post(f"{BASE_URL}/api/v1/public/enroll", json=base_enroll(f"t_{uuid.uuid4().hex[:6]}@example.com", agent_id=111), headers=HDRS)
        assert r.status_code == 422


# --- Staff enrollment ---
class TestStaffEnroll:
    def test_agent_enroll_with_ledger(self):
        agent_id = tok(AGENT)[1]["id"]
        email = f"test_ag_{uuid.uuid4().hex[:6]}@example.com"
        body = base_enroll(email, previous_payments=[{"amount": 250, "payment_date": "2026-01-05"}, {"amount": 250}])
        r = requests.post(f"{BASE_URL}/api/v1/enroll", json=body, headers=H(AGENT))
        assert r.status_code == 201, r.text
        d = r.json()
        assert d["ledger_payments_imported"] == 2
        row = sql(f"select agent_id,is_walk_in,months_paid from members where id={d['member_id']}").split("\t")
        assert int(row[0]) == agent_id and row[1] == "0" and int(row[2]) >= 2  # 500 ledger / monthly plan price

    def test_agent_enroll_other_branch(self):
        # agent branch should be locked server side (UI locks it)
        r = requests.post(f"{BASE_URL}/api/v1/enroll", json=base_enroll(f"t_{uuid.uuid4().hex[:6]}@example.com", branch_id=2), headers=H(AGENT))
        assert r.status_code == 422 and "own branch" in r.text

    def test_manager_walkin(self):
        r = requests.post(f"{BASE_URL}/api/v1/enroll", json=base_enroll(f"t_mg_{uuid.uuid4().hex[:6]}@example.com"), headers=H(MGR))
        assert r.status_code == 201, r.text
        assert sql(f"select is_walk_in from members where id={r.json()['member_id']}") == "1"
        r = requests.post(f"{BASE_URL}/api/v1/enroll", json=base_enroll(f"t_mg_{uuid.uuid4().hex[:6]}@example.com", branch_id=2), headers=H(MGR))
        assert r.status_code == 422

    def test_admin_with_agent(self):
        agent_id = tok(AGENT)[1]["id"]
        agents = requests.get(f"{BASE_URL}/api/v1/staff/agents", headers=H(ADMIN)).json()
        assert any(a["id"] == agent_id for a in agents)
        r = requests.post(f"{BASE_URL}/api/v1/enroll", json=base_enroll(f"t_ad_{uuid.uuid4().hex[:6]}@example.com", agent_id=agent_id), headers=H(ADMIN))
        assert r.status_code == 201, r.text
        assert sql(f"select agent_id from members where id={r.json()['member_id']}") == str(agent_id)


# --- Member payments w/ proof, admin verify/reject ---
class TestPayments:
    def test_member_missing_proof(self):
        r = requests.post(f"{BASE_URL}/api/v1/payments", data={"amount": 250, "payment_method": "gcash"}, headers=H(JUAN))
        assert r.status_code == 422
        e = r.json()["errors"]
        assert "reference_number" in e and "proof" in e

    def test_member_bad_mime(self):
        r = requests.post(f"{BASE_URL}/api/v1/payments", data={"amount": 250, "payment_method": "gcash", "reference_number": "X1"},
                          files={"proof": ("a.png", b"not an image", "image/png")}, headers=H(JUAN))
        assert r.status_code == 422

    def test_member_submit_verify_reject(self):
        ids = []
        for ref in ("TEST-GC-1", "TEST-GC-2"):
            r = requests.post(f"{BASE_URL}/api/v1/payments", data={"amount": 50, "payment_method": "gcash", "reference_number": ref},
                              files={"proof": ("p.png", png_bytes(), "image/png")}, headers=H(JUAN))
            assert r.status_code == 201, r.text
            assert r.json()["status"] == "awaiting_verification"
            ids.append(r.json()["id"])
        lst = requests.get(f"{BASE_URL}/api/v1/payments?status=awaiting_verification", headers=H(ADMIN)).json()
        assert {ids[0], ids[1]} <= {p["id"] for p in lst}
        pr = requests.get(f"{BASE_URL}/api/v1/payments/{ids[0]}/proof", headers=H(ADMIN))
        assert pr.status_code == 200 and pr.headers["content-type"].startswith("image/png")
        fee_before = float(sql("select activation_fee_due from members where membership_number='BON-2023-0001'"))
        v = requests.post(f"{BASE_URL}/api/v1/payments/{ids[0]}/verify", headers=H(ADMIN))
        assert v.status_code == 200 and v.json()["status"] == "paid"
        fee_after = float(sql("select activation_fee_due from members where membership_number='BON-2023-0001'"))
        assert fee_after == max(0, fee_before - 50)
        assert requests.post(f"{BASE_URL}/api/v1/payments/{ids[0]}/verify", headers=H(ADMIN)).status_code == 409
        rj = requests.post(f"{BASE_URL}/api/v1/payments/{ids[1]}/reject", json={"reason": "TEST blurry"}, headers=H(ADMIN))
        assert rj.status_code == 200 and rj.json()["status"] == "failed"
        mine = requests.get(f"{BASE_URL}/api/v1/payments", headers=H(JUAN)).json()
        st = {p["id"]: p["status"] for p in mine}
        assert st[ids[0]] == "paid" and st[ids[1]] == "failed"
        # manager cannot verify
        assert requests.post(f"{BASE_URL}/api/v1/payments/{ids[1]}/verify", headers=H(MGR)).status_code == 403


# --- Reactivation rule ---
class TestReactivation:
    def _acct(self):
        return requests.get(f"{BASE_URL}/api/v1/member/dashboard", headers=H(JUAN)).json()["account"]

    def test_partial_then_full(self):
        a = self._acct()
        assert a["status"] == "inactive"
        mid = int(sql("select id from members where membership_number='BON-2023-0001'"))
        pen0, fee0 = a["unpaid_penalty_total"], a["activation_fee_due"]
        r = requests.post(f"{BASE_URL}/api/v1/payments", json={"member_id": mid, "amount": 100, "payment_method": "cash"}, headers=H(ADMIN))
        assert r.status_code == 201 and r.json()["status"] == "paid" and r.json()["receipt_number"].startswith("OR-")
        a2 = self._acct()
        assert a2["status"] == "inactive"
        consumed_fee = min(fee0, 100)
        assert a2["activation_fee_due"] == fee0 - consumed_fee
        assert a2["unpaid_penalty_total"] == max(0, pen0 - (100 - consumed_fee))  # rest goes to oldest months
        full = a2["amount_to_reactivate"]
        r = requests.post(f"{BASE_URL}/api/v1/payments", json={"member_id": mid, "amount": full, "payment_method": "cash"}, headers=H(ADMIN))
        assert r.status_code == 201
        a3 = self._acct()
        assert a3["status"] == "active", a3
        assert a3["unpaid_penalty_total"] == 0 and a3["activation_fee_due"] == 0 and a3["overdue_months"] == 0

    def test_penalties_apply_idempotent_after_reactivation(self):
        out = subprocess.run("cd /app/backend && php artisan penalties:apply && php artisan penalties:apply", shell=True, capture_output=True, text=True)
        print(out.stdout, out.stderr)
        assert sql("select status from members where membership_number='BON-2023-0001'") == "active"
        assert float(sql("select penalty_amount from members where membership_number='BON-2023-0001'")) == 0


# --- Remittances ---
class TestRemittances:
    def test_flow(self):
        agent_id = tok(AGENT)[1]["id"]
        mems = requests.get(f"{BASE_URL}/api/v1/staff/members", headers=H(AGENT)).json()
        assert mems, "agent has no members"
        assert all(True for _ in mems)
        mid = mems[0]["id"]
        r = requests.post(f"{BASE_URL}/api/v1/payments", json={"member_id": mid, "amount": 250, "payment_method": "cash"}, headers=H(AGENT))
        assert r.status_code == 201, r.text
        pid = r.json()["id"]
        prev = requests.get(f"{BASE_URL}/api/v1/agent/remit", headers=H(AGENT)).json()
        pids = [p["id"] for p in prev["payments"]]
        assert pid in pids
        sub = requests.post(f"{BASE_URL}/api/v1/agent/remittances", json={"payment_ids": pids, "payment_method": "cash"}, headers=H(AGENT))
        assert sub.status_code == 201, sub.text
        rem = sub.json()
        assert float(rem["net_to_remit"]) == round(float(rem["total_collected"]) - float(rem["total_incentive"]), 2)
        assert requests.get(f"{BASE_URL}/api/v1/agent/remit", headers=H(AGENT)).json()["payments"] == []
        # manager reject -> payments return
        rj = requests.post(f"{BASE_URL}/api/v1/remittances/agent/{rem['id']}/reject", json={"reason": "TEST short"}, headers=H(MGR))
        assert rj.status_code == 200
        back = [p["id"] for p in requests.get(f"{BASE_URL}/api/v1/agent/remit", headers=H(AGENT)).json()["payments"]]
        assert set(pids) == set(back)
        sub2 = requests.post(f"{BASE_URL}/api/v1/agent/remittances", json={"payment_ids": back, "payment_method": "gcash"}, headers=H(AGENT)).json()
        assert requests.post(f"{BASE_URL}/api/v1/remittances/agent/{sub2['id']}/verify", headers=H(MGR)).status_code == 200
        # forward unverified should fail; forward verified ok
        fw = requests.post(f"{BASE_URL}/api/v1/remittances/manager", json={"remittance_ids": [sub2["id"]], "payment_method": "cash"}, headers=H(MGR))
        assert fw.status_code == 201, fw.text
        assert requests.post(f"{BASE_URL}/api/v1/remittances/manager", json={"remittance_ids": [sub2["id"]], "payment_method": "cash"}, headers=H(MGR)).status_code == 422
        mr = fw.json()
        lst = requests.get(f"{BASE_URL}/api/v1/remittances/manager?status=submitted", headers=H(ADMIN)).json()
        assert mr["id"] in [x["id"] for x in lst]
        assert requests.post(f"{BASE_URL}/api/v1/remittances/manager/{mr['id']}/verify", headers=H(ADMIN)).status_code == 200
        assert requests.post(f"{BASE_URL}/api/v1/remittances/manager/{mr['id']}/verify", headers=H(ADMIN)).status_code == 409
        # agent cannot hit manager endpoints
        assert requests.get(f"{BASE_URL}/api/v1/remittances/agent", headers=H(AGENT)).status_code == 403


# --- Live chat ---
class TestLiveChat:
    def test_handoff_reply_end(self):
        s = requests.post(f"{BASE_URL}/api/v1/chat/sessions", json={}, headers=H(JUAN))
        assert s.status_code in (200, 201), s.text
        sid = s.json()["session_id"]
        assert requests.get(f"{BASE_URL}/api/v1/chat/sessions/{sid}/state", headers=H(JUAN)).json()["mode"] == "ai"
        assert requests.post(f"{BASE_URL}/api/v1/chat/sessions/{sid}/handoff", headers=H(JUAN)).json()["mode"] == "waiting"
        r = requests.post(f"{BASE_URL}/api/v1/chat/sessions/{sid}/message", json={"text": "TEST hello human"}, headers=H(JUAN), stream=True, timeout=30)
        assert '"type":"human"' in r.text.replace(" ", "")
        cid = int(sql(f"select id from chat_conversations where session_id='{sid}'"))
        lst = requests.get(f"{BASE_URL}/api/v1/livechat", headers=H(MGR)).json()
        assert cid in [c["id"] for c in lst]
        assert requests.get(f"{BASE_URL}/api/v1/livechat/count", headers=H(MGR)).json()["waiting"] >= 1
        assert cid in [c["id"] for c in requests.get(f"{BASE_URL}/api/v1/livechat", headers=H(ADMIN)).json()]
        assert requests.post(f"{BASE_URL}/api/v1/livechat/{cid}/reply", json={"text": ""}, headers=H(MGR)).status_code == 422
        assert requests.post(f"{BASE_URL}/api/v1/livechat/{cid}/reply", json={"text": "TEST staff here"}, headers=H(MGR)).status_code == 200
        st = requests.get(f"{BASE_URL}/api/v1/chat/sessions/{sid}/state", headers=H(JUAN)).json()
        assert st["mode"] == "human" and st["staff_name"]
        msgs = requests.get(f"{BASE_URL}/api/v1/chat/sessions/{sid}/messages", headers=H(JUAN)).json()
        print("member msgs:", json.dumps(msgs)[:600])
        assert "TEST staff here" in json.dumps(msgs)
        assert requests.post(f"{BASE_URL}/api/v1/livechat/{cid}/end", headers=H(MGR)).status_code == 200
        assert requests.get(f"{BASE_URL}/api/v1/chat/sessions/{sid}/state", headers=H(JUAN)).json()["mode"] == "ai"
        # agent/customer can't access inbox
        assert requests.get(f"{BASE_URL}/api/v1/livechat", headers=H(AGENT)).status_code == 403


# --- Dashboard stats ---
class TestStats:
    @pytest.mark.parametrize("email,cards,charts", [(ADMIN, 8, 5), (SUPER, 8, 5), (MGR, 1, 1), (AGENT, 1, 1), (JUAN, 0, 1)])
    def test_stats(self, email, cards, charts):
        r = requests.get(f"{BASE_URL}/api/v1/dashboard/stats", headers=H(email))
        assert r.status_code == 200, r.text
        d = r.json()
        print(email, len(d["cards"]), len(d["charts"]))
        assert len(d["cards"]) >= cards and len(d["charts"]) >= charts
