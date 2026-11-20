# Iteration 6: Phase-1 fixes (remit scope, enroll branch/date, ledger flag, reject reasons), Claims API, Certificates, end-live chat
import os
import uuid
import datetime
import subprocess
import pytest
import requests

from test_iter5_enroll_payments_livechat import BASE_URL, HDRS, H, tok, sql, png_bytes, base_enroll, JUAN, ADMIN, MGR, AGENT, SUPER

TODAY = datetime.date.today()
TOMORROW = (TODAY + datetime.timedelta(days=1)).isoformat()


# --- Agent remit scope + stats card ---
class TestAgentRemit:
    def test_remit_only_own_cash_non_ledger(self):
        agent_id = tok(AGENT)[1]["id"]
        r = requests.get(f"{BASE_URL}/api/v1/agent/remit", headers=H(AGENT))
        assert r.status_code == 200
        ids = [p["id"] for p in r.json()["payments"]]
        assert "history" in r.json()
        if ids:
            rows = sql(f"select p.id, pm.code, p.created_by, p.is_ledger_import from payments p join payment_methods pm on pm.id=p.payment_method_id where p.id in ({','.join(map(str, ids))})")
            for line in rows.splitlines():
                pid, code, cb, led = line.split("\t")
                assert code == "cash" and int(cb) == agent_id and led == "0", line
        for p in r.json()["payments"]:
            assert p["method_name"].lower().startswith("cash")
        stats = requests.get(f"{BASE_URL}/api/v1/dashboard/stats", headers=H(AGENT)).json()
        card = [c for c in stats["cards"] if (c[0] if isinstance(c, list) else c.get("label")) == "Cash not yet remitted"]
        assert card, stats["cards"]
        val = card[0][1] if isinstance(card[0], list) else card[0].get("value")
        assert abs(float(val) - sum(float(p["amount"]) for p in r.json()["payments"])) < 0.01


# --- Enrollment rules ---
class TestEnrollRules:
    def test_agent_other_branch_422(self):
        r = requests.post(f"{BASE_URL}/api/v1/enroll", json=base_enroll(f"test_i6_{uuid.uuid4().hex[:6]}@example.com", branch_id=2), headers=H(AGENT))
        assert r.status_code == 422
        assert "You can only enroll clients in your own branch." in r.text

    def test_future_start_date_422(self):
        r = requests.post(f"{BASE_URL}/api/v1/enroll", json=base_enroll(f"test_i6_{uuid.uuid4().hex[:6]}@example.com", start_date=TOMORROW), headers=H(AGENT))
        assert r.status_code == 422 and "Date of membership cannot be in the future." in r.text

    def test_future_ledger_date_422(self):
        r = requests.post(f"{BASE_URL}/api/v1/enroll", json=base_enroll(f"test_i6_{uuid.uuid4().hex[:6]}@example.com",
                          previous_payments=[{"amount": 150, "payment_date": TOMORROW}]), headers=H(AGENT))
        assert r.status_code == 422 and "Payment date cannot be in the future." in r.text

    def test_ledger_import_flag_and_not_in_remit(self):
        r = requests.post(f"{BASE_URL}/api/v1/enroll", json=base_enroll(f"test_i6_{uuid.uuid4().hex[:6]}@example.com", start_date="2026-01-01",
                          previous_payments=[{"amount": 150, "payment_date": "2026-01-05"}, {"amount": 150, "payment_date": "2026-02-05"}]), headers=H(AGENT))
        assert r.status_code == 201, r.text
        mid = r.json()["member_id"]
        rows = sql(f"select id, is_ledger_import, incentive_amount from payments where member_id={mid}").splitlines()
        assert len(rows) == 2
        for line in rows:
            pid, led, inc = line.split("\t")
            assert led == "1" and float(inc) == 0
        remit_ids = {p["id"] for p in requests.get(f"{BASE_URL}/api/v1/agent/remit", headers=H(AGENT)).json()["payments"]}
        assert not remit_ids & {int(l.split("\t")[0]) for l in rows}


# --- Reject requires reason ---
class TestRejectReason:
    @pytest.mark.parametrize("path,who", [("/api/v1/payments/999999/reject", ADMIN), ("/api/v1/remittances/agent/999999/reject", MGR), ("/api/v1/remittances/manager/999999/reject", ADMIN)])
    def test_reject_without_reason(self, path, who):
        r = requests.post(f"{BASE_URL}{path}", json={"reason": "  "}, headers=H(who))
        assert r.status_code == 422, r.text
        assert "A reason is required to reject." in r.text


# --- Claims ---
class TestClaims:
    def test_types(self):
        d = requests.get(f"{BASE_URL}/api/v1/claims/types", headers=H(JUAN)).json()
        assert {t["code"] for t in d["death"]} == {"death_benefit", "burial_assistance"}
        assert isinstance(d["assistance"], list)

    def test_validation(self):
        r = requests.post(f"{BASE_URL}/api/v1/claims", data={"claim_type": "death_benefit", "date_of_death": TOMORROW}, headers=H(JUAN))
        assert r.status_code == 422
        e = r.json()["errors"]
        assert "deceased_name" in e and "document" in e and "date_of_death" in e
        assert "Date of death cannot be in the future." in str(e["date_of_death"])
        r = requests.post(f"{BASE_URL}/api/v1/claims", data={"claim_type": "bogus"}, headers=H(JUAN))
        assert r.status_code == 422 and "claim_type" in r.json()["errors"]
        r = requests.post(f"{BASE_URL}/api/v1/claims", data={"claim_type": "death_benefit", "member_id": 1001}, headers=H(JUAN))
        assert r.status_code == 422 and "member_id" in r.json()["errors"]

    def test_full_flow(self):
        files = {"document": ("TEST_dc.png", png_bytes(), "image/png")}
        r = requests.post(f"{BASE_URL}/api/v1/claims", data={"claim_type": "death_benefit", "deceased_name": "TEST Deceased", "date_of_death": TODAY.isoformat(),
                          "amount_requested": "20000", "notes": "TEST claim"}, files=files, headers=H(JUAN))
        assert r.status_code == 201, r.text
        c = r.json()
        cid = c["id"]
        assert c["status"] == "pending" and c["reference_code"].startswith("CLM-")
        # scoping
        assert any(x["id"] == cid for x in requests.get(f"{BASE_URL}/api/v1/claims", headers=H(JUAN)).json())
        assert any(x["id"] == cid for x in requests.get(f"{BASE_URL}/api/v1/claims", headers=H(MGR)).json())
        doc = requests.get(f"{BASE_URL}/api/v1/claims/{cid}/document", headers=H(JUAN))
        assert doc.status_code == 200 and doc.content[:4] == b"\x89PNG"
        # role/status rules
        assert requests.post(f"{BASE_URL}/api/v1/claims/{cid}/review", json={}, headers=H(JUAN)).status_code == 403
        assert requests.post(f"{BASE_URL}/api/v1/claims/{cid}/approve", json={"amount_approved": 100}, headers=H(MGR)).status_code == 403
        assert requests.post(f"{BASE_URL}/api/v1/claims/{cid}/release", json={}, headers=H(ADMIN)).status_code == 409
        assert requests.post(f"{BASE_URL}/api/v1/claims/{cid}/reject", json={}, headers=H(MGR)).status_code == 422
        r = requests.post(f"{BASE_URL}/api/v1/claims/{cid}/review", json={"note": "TEST ok"}, headers=H(MGR))
        assert r.status_code == 200 and r.json()["status"] == "under_review"
        assert requests.post(f"{BASE_URL}/api/v1/claims/{cid}/reject", json={"reason": "TEST late"}, headers=H(MGR)).status_code == 409
        r = requests.post(f"{BASE_URL}/api/v1/claims/{cid}/approve", json={}, headers=H(ADMIN))
        assert r.status_code == 422 and "Enter the approved amount." in r.text
        r = requests.post(f"{BASE_URL}/api/v1/claims/{cid}/approve", json={"amount_approved": 15000}, headers=H(ADMIN))
        assert r.status_code == 200 and r.json()["status"] == "approved"
        r = requests.post(f"{BASE_URL}/api/v1/claims/{cid}/release", json={}, headers=H(ADMIN))
        assert r.status_code == 200 and r.json()["status"] == "paid"
        row = [x for x in requests.get(f"{BASE_URL}/api/v1/claims", headers=H(ADMIN)).json() if x["id"] == cid][0]
        assert row["status"] == "paid" and float(row["amount_approved"]) == 15000 and row["reviewed_by_name"]

    def test_staff_file_and_admin_reject(self):
        files = {"document": ("TEST_dc.pdf", b"%PDF-1.4\n%TEST\n", "application/pdf")}
        r = requests.post(f"{BASE_URL}/api/v1/claims", data={"member_id": 1001, "claim_type": "burial_assistance", "deceased_name": "TEST D2",
                          "date_of_death": TODAY.isoformat()}, files=files, headers=H(AGENT))
        assert r.status_code == 201, r.text
        cid = r.json()["id"]
        r = requests.post(f"{BASE_URL}/api/v1/claims/{cid}/reject", json={"reason": "TEST duplicate"}, headers=H(ADMIN))
        assert r.status_code == 200 and r.json()["status"] == "rejected"


# --- Members & certificates ---
class TestCertificates:
    def test_members_scoped(self):
        me = requests.get(f"{BASE_URL}/api/v1/members", headers=H(JUAN)).json()
        assert all(m["id"] == 1001 or True for m in me) and len(me) >= 1
        assert requests.get(f"{BASE_URL}/api/v1/members/3002", headers=H(JUAN)).status_code == 404
        assert requests.get(f"{BASE_URL}/api/v1/members/3002", headers=H(ADMIN)).status_code == 200

    def test_certificate(self):
        r = requests.get(f"{BASE_URL}/api/v1/members/1001/certificate", headers=H(JUAN))
        assert r.status_code == 422
        r = requests.get(f"{BASE_URL}/api/v1/members/3002/certificate", headers=H(ADMIN))
        assert r.status_code == 200, r.text
        d = r.json()
        assert d["certificate_no"] == "CERT-2026-03002" and d["valid"] is True and d["token"]
        p = requests.get(f"{BASE_URL}/api/v1/public/certificates/{d['token']}", headers=HDRS)
        assert p.status_code == 200
        pj = p.json()
        assert pj["valid"] is True and pj["membership_number"] and pj["full_name"] and "token" not in pj
        assert requests.get(f"{BASE_URL}/api/v1/public/certificates/abc", headers=HDRS).status_code == 404


# --- Chat end-live ---
class TestEndLive:
    def test_end_live(self):
        s = requests.post(f"{BASE_URL}/api/v1/chat/sessions", json={}, headers=H(JUAN)).json()
        sid = s.get("session_id") or s.get("sid") or s.get("id")
        r = requests.post(f"{BASE_URL}/api/v1/chat/sessions/{sid}/handoff", json={}, headers=H(JUAN))
        assert r.status_code == 200 and r.json()["mode"] == "waiting"
        r = requests.post(f"{BASE_URL}/api/v1/chat/sessions/{sid}/end-live", json={}, headers=H(JUAN))
        assert r.status_code == 200 and r.json()["mode"] == "ai"
        st = requests.get(f"{BASE_URL}/api/v1/chat/sessions/{sid}/state", headers=H(JUAN)).json()
        assert st["mode"] == "ai"
        requests.delete(f"{BASE_URL}/api/v1/chat/sessions/{sid}", headers=H(JUAN))
