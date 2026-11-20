# Iteration 7: Reports & Exports API (/api/reports/*) + payment channels regression
import requests
import pytest

from test_iter5_enroll_payments_livechat import BASE_URL, H, sql, JUAN, ADMIN, MGR, AGENT, SUPER

WIDE = {"from": "2020-01-01", "to": "2026-12-31"}
TYPES = ["collections", "remittances", "claims", "members"]


def rep(who, t, **p):
    return requests.get(f"{BASE_URL}/api/v1/reports/{t}", params={**WIDE, **p}, headers=H(who), timeout=30)


def card(d, label):
    return [c for c in d["cards"] if c[0] == label][0][1]


# --- Shape & access ---
class TestAccess:
    @pytest.mark.parametrize("t", TYPES)
    def test_admin_shape_all_branches(self, t):
        r = rep(ADMIN, t)
        assert r.status_code == 200, r.text
        d = r.json()
        assert d["type"] == t and d["from"] == WIDE["from"] and d["to"] == WIDE["to"] and d["branch"] == "All branches"
        assert isinstance(d["cards"], list) and all(len(c) == 3 for c in d["cards"])
        assert isinstance(d["groups"], list) and all({"title", "key", "rows"} <= set(g) for g in d["groups"])
        assert isinstance(d["rows"], list)

    @pytest.mark.parametrize("t", TYPES)
    def test_admin_branch_filter(self, t):
        d = rep(ADMIN, t, branch_id=2).json()
        assert d["branch"] == "Bansud Branch"
        assert all(r["branch"] == "Bansud Branch" for r in d["rows"]), [r["branch"] for r in d["rows"]]

    @pytest.mark.parametrize("t", TYPES)
    def test_manager_locked(self, t):
        d = rep(MGR, t, branch_id=2).json()
        assert d["branch"] == "Bongabong Main"
        assert all(r["branch"] == "Bongabong Main" for r in d["rows"])

    @pytest.mark.parametrize("who", [JUAN, AGENT])
    def test_forbidden(self, who):
        assert rep(who, "collections").status_code == 403
        assert requests.get(f"{BASE_URL}/api/v1/reports/branches", headers=H(who)).status_code == 403

    def test_superadmin_ok(self):
        assert rep(SUPER, "claims").status_code == 200

    def test_to_before_from_422(self):
        r = rep(ADMIN, "collections", **{"from": "2026-05-10", "to": "2026-05-01"})
        assert r.status_code == 422 and "The end date must be on or after the start date." in r.text

    def test_missing_dates_422(self):
        r = requests.get(f"{BASE_URL}/api/v1/reports/collections", headers=H(ADMIN))
        assert r.status_code == 422

    def test_unknown_type_404(self):
        assert requests.get(f"{BASE_URL}/api/v1/reports/foo", params=WIDE, headers=H(ADMIN)).status_code == 404

    def test_branches(self):
        a = requests.get(f"{BASE_URL}/api/v1/reports/branches", headers=H(ADMIN)).json()
        m = requests.get(f"{BASE_URL}/api/v1/reports/branches", headers=H(MGR)).json()
        assert len(a) == int(sql("select count(*) from branches where is_active=1"))
        assert m == [{"id": 1, "name": "Bongabong Main"}]

    def test_nonexistent_branch_id(self):
        r = rep(ADMIN, "collections", branch_id=9999)
        # branch name should not be null (frontend uses data.branch.replace)
        assert r.status_code in (200, 422)
        if r.status_code == 200:
            assert r.json()["branch"] is not None, "branch null for unknown branch_id"


# --- Number consistency ---
class TestNumbers:
    def test_collections(self):
        d = rep(ADMIN, "collections").json()
        tot = sum(float(r["amount"]) for r in d["rows"])
        assert abs(float(card(d, "Total collected")) - tot) < 0.01
        assert card(d, "Payments") == len(d["rows"])
        db = sql("select count(*), coalesce(sum(amount),0) from payments where status='paid' and is_ledger_import=0 and payment_date between '2020-01-01 00:00:00' and '2026-12-31 23:59:59'").split("\t")
        assert int(db[0]) == len(d["rows"]) and abs(float(db[1]) - tot) < 0.01
        for g in d["groups"]:
            assert abs(sum(x["amount"] for x in g["rows"]) - tot) < 0.05, g["key"]
            assert sum(x["count"] for x in g["rows"]) == len(d["rows"])
        inc = float(card(d, "Agent incentives"))
        assert abs(float(card(d, "Net to Samaritan")) - (tot - inc)) < 0.01

    def test_collections_branch_sum(self):
        all_tot = float(card(rep(ADMIN, "collections").json(), "Total collected"))
        per = sum(float(card(rep(ADMIN, "collections", branch_id=b).json(), "Total collected")) for b in [1, 2, 3, 4])
        assert abs(all_tot - per) < 0.05

    def test_remittances_levels(self):
        d = rep(ADMIN, "remittances").json()
        levels = {r["level"] for r in d["rows"]}
        assert "Agent → Manager" in levels and "Manager → Admin" in levels, levels
        for g in d["groups"]:
            assert sum(x["count"] for x in g["rows"]) == len(d["rows"])

    def test_claims(self):
        d = rep(ADMIN, "claims").json()
        assert card(d, "Claims filed") == len(d["rows"])
        rel = sum(float(r["approved"]) for r in d["rows"] if r["status"] == "paid")
        assert abs(float(card(d, "Released amount")) - rel) < 0.01
        assert card(d, "Still open") == len([r for r in d["rows"] if r["status"] in ("pending", "under_review")])

    def test_members_date_independent(self):
        a = rep(ADMIN, "members").json()
        b = rep(ADMIN, "members", **{"from": "2026-01-01", "to": "2026-01-02"}).json()
        assert card(a, "Active") == card(b, "Active") and len(a["rows"]) == len(b["rows"])
        assert card(a, "New enrollments in range") == len([r for r in a["rows"] if r["enrollment_date"] and "2020-01-01" <= r["enrollment_date"][:10] <= "2026-12-31"])
        assert card(b, "New enrollments in range") == len([r for r in b["rows"] if r["enrollment_date"] and "2026-01-01" <= r["enrollment_date"][:10] <= "2026-01-02"])
        assert len(a["rows"]) == int(sql("select count(*) from members"))


# --- Regression: payment channels ---
def test_payment_channels():
    r = requests.get(f"{BASE_URL}/api/v1/payments/channels", headers=H(JUAN))
    assert r.status_code == 200
    s = r.text.lower()
    assert "paymongo" not in s
    for k in ["gcash", "paymaya", "bank_transfer"]:
        assert k in s, r.text
