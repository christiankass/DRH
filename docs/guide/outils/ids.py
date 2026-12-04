"""Identifiants des fiches à photographier (sortie JSON)."""
import json
from demo_api import as_user
drh, agent = as_user("drh@insp.test"), as_user("agent@insp.test")
emps = {e["employee_number"]: e["id"] for e in drh.get("employees?per_page=200")}
runs = drh.get("payroll-runs?per_page=20") or []
pick = lambda lst, **kw: next((x["id"] for x in lst if all(x.get(k) == v for k, v in kw.items())), lst[0]["id"] if lst else None)
contracts = drh.get("contracts?per_page=50") or []
offers = drh.get("recruitment-offers?per_page=10") or []
missions = drh.get("missions?per_page=10") or []
reviews = drh.get("performance-reviews?per_page=10") or []
slips = agent.get("me/payslips?per_page=10") or []
wfs = drh.get("workflow-definitions?per_page=10") or []
roles = drh.get("roles?per_page=50") or []
print(json.dumps({
    "employee": emps["INSP-0005"], "run": next((r["id"] for r in runs if r.get("status") == "under_review"), None),
    "contract": contracts[0]["id"] if contracts else None, "offer": offers[0]["id"] if offers else None,
    "mission": next((m["id"] for m in missions if m.get("status") == "completed"), missions[0]["id"] if missions else None),
    "review": reviews[0]["id"] if reviews else None, "payslip": slips[0]["id"] if slips else None,
    "workflow": wfs[0]["id"] if wfs else None, "role": next((r["id"] for r in roles if r.get("code") == "hr_officer"), None),
}))
