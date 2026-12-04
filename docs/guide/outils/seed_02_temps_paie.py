"""Données d'exemple 2/3 : présences, congés et circuits, paie et avantages.
Les montants, taux et droits sont des EXEMPLES : les règles officielles se paramètrent dans l'application."""
from demo_api import as_user, t, ERRORS

drh, adj, paie = as_user("drh@insp.test"), as_user("adjoint@insp.test"), as_user("paie@insp.test")
emps = {e["employee_number"]: e for e in drh.get("employees?per_page=200")}
E = lambda n: emps[n]["id"]

# --- Présences : horaire, affectations, pointages d'une semaine, consolidation
sched = drh.find("work-schedules", "code", "STD")
if not sched:
    pattern = {f"pattern_{d}": "JOUR" for d in ("mon", "tue", "wed", "thu", "fri")}
    sched = drh.post("work-schedules", {"code": "STD", "name": t("Horaire administratif (exemple)", "Office hours (example)"),
        "schedule_type": "standard", "late_tolerance_minutes": 15, "valid_from": "2026-01-01", **pattern})
    drh.post("work-shifts", {"work_schedule_id": sched["id"], "code": "jour", "name": t("Journée", "Day"),
        "start_time": "08:00", "end_time": "16:00", "break_minutes": 60})
    for n in emps:
        drh.post("employee-schedules", {"employee_id": E(n), "work_schedule_id": sched["id"], "start_date": "2026-01-01"})
    drh.post("public-holidays", {"holiday_date": "2026-12-25", "name": t("Noël", "Christmas Day")})
    drh.post("public-holidays", {"holiday_date": "2027-01-01", "name": t("Nouvel an", "New Year's Day")})
    times = {"INSP-0004": ("07:52", "16:05"), "INSP-0005": ("08:31", "16:10"), "INSP-0006": ("07:58", "17:45"),
             "INSP-0007": ("08:05", None), "INSP-0008": ("07:45", "16:02"), "INSP-0009": ("08:12", "16:00"),
             "INSP-0010": ("07:59", "16:01")}
    for day in ("2026-11-23", "2026-11-24", "2026-11-25", "2026-11-26", "2026-11-27"):
        for n, (cin, cout) in times.items():
            if n == "INSP-0009" and day == "2026-11-25":
                continue  # absence (exemple)
            drh.post("attendance-events", {"employee_id": E(n), "event_type": "check_in", "occurred_at": f"{day}T{cin}:00+01:00",
                                           "justification": "Saisie manuelle (exemple)"})
            if cout and not (n == "INSP-0007" and day == "2026-11-27"):
                drh.post("attendance-events", {"employee_id": E(n), "event_type": "check_out", "occurred_at": f"{day}T{cout}:00+01:00",
                                               "justification": "Saisie manuelle (exemple)"})
    drh.post("attendance-summaries/consolidate", {"from": "2026-11-23", "to": "2026-11-27"})
    dev = drh.post("attendance-devices", {"code": "POINT-KIN-01", "site_id": drh.find("sites", "code", "KIN")["id"], "capture_method": "fingerprint",
                                          "name": "Pointeuse du hall (exemple)"})
    drh.post("attendance-adjustments", {"employee_id": E("INSP-0007"), "adjustment_type": "add_event", "work_date": "2026-11-27",
        "corrected_occurred_at": "2026-11-27T16:00:00+01:00", "corrected_event_type": "check_out", "reason": "Oubli de pointage à la sortie"})

# --- Congés : type, circuit (avis du chef puis décision de la DG), soldes, demandes
ltype = drh.find("leave-types", "code", "ANN")
if not ltype:
    ltype = drh.post("leave-types", {"code": "ANN", "name": t("Congé annuel", "Annual leave"), "category": "annual",
        "accrual_method": "annual_grant", "entitlement_days": 30, "max_carry_over_days": 10})
    drh.post("leave-types", {"code": "MAT", "name": t("Congé de maternité", "Maternity leave"), "category": "maternity",
        "eligible_sex": "F", "tracks_balance": False})
    roles = drh.get("roles?per_page=100") or []
    dg_role = next(r for r in roles if r.get("code") == "general_director")
    wf = drh.post("workflow-definitions", {"code": "CONGE", "subject_type": "leave_request",
        "name": t("Circuit de validation des congés", "Leave approval workflow")})
    drh.post("workflow-steps", {"workflow_definition_id": wf["id"], "step_order": 1, "name": t("Avis du chef direct", "Line manager opinion"),
        "approver_type": "supervisor", "action_kind": "opinion"})
    drh.post("workflow-steps", {"workflow_definition_id": wf["id"], "step_order": 2, "name": t("Décision de la Direction générale", "Director general decision"),
        "approver_type": "role", "approver_role_id": dg_role["id"]})
    drh.post("leave-balances/grant", {"leave_type_id": ltype["id"], "leave_year": 2026})
    agent, chef, dg = as_user("agent@insp.test"), as_user("chef.epi@insp.test"), as_user("dg@insp.test")
    # Demande de l'agent : avis favorable du chef, en attente de la DG
    r1 = agent.post("me/leave-requests", {"leave_type_id": ltype["id"], "start_date": "2026-12-21", "end_date": "2027-01-08",
                                          "reason": "Congé de fin d'année"})
    if r1:
        chef.post(f"leave-requests/{r1['id']}/approve", {"comment": "Avis favorable, intérim assuré par M. LUKUSA"})
    # Demandes saisies par la RH
    for n, start, end, final in [("INSP-0006", "2026-08-03", "2026-08-21", True), ("INSP-0008", "2026-12-14", "2026-12-18", False)]:
        r = drh.post("leave-requests", {"employee_id": E(n), "leave_type_id": ltype["id"], "start_date": start, "end_date": end})
        if r:
            drh.post(f"leave-requests/{r['id']}/submit")
            if final:
                chef.post(f"leave-requests/{r['id']}/approve", {"comment": "Avis favorable"})
                dg.post(f"leave-requests/{r['id']}/approve", {"comment": "Accordé"})

# --- Paie : grille, rubriques, règles (validées par une seconde personne), période, calcul
if not drh.find("salary-grids", "code", "GRILLE-EX"):
    grid = drh.post("salary-grids", {"code": "GRILLE-EX", "name": t("Grille barémique (exemple)", "Salary grid (example)"),
                                     "currency": "CDF", "valid_from": "2026-01-01"})
    grades = {g["code"]: g["id"] for g in drh.get("job-grades?per_page=100")}
    base = {"DIR": 2400000, "CB": 1800000, "ATB1": 1300000, "ATB2": 1050000, "AGB1": 800000}
    for g, amount in base.items():
        for step in range(1, 6):
            drh.post("salary-scales", {"salary_grid_id": grid["id"], "job_grade_id": grades[g], "step": step,
                                       "base_amount": amount + (step - 1) * 40000})
    drh.post(f"salary-grids/{grid['id']}/approve")
    drh.post("currency-rates", {"base_currency": "USD", "quote_currency": "CDF", "rate": 2850, "rate_date": "2026-11-01",
                                "source": "Taux d'exemple"})
    comp = {}
    for code, fr, en, typ, extra in [
            ("BASE", "Salaire de base", "Base salary", "base_salary", {"is_taxable": True, "is_contributory": True, "display_order": 1}),
            ("TRANSP", "Indemnité de transport", "Transport allowance", "allowance", {"display_order": 2}),
            ("LOGT", "Indemnité de logement", "Housing allowance", "allowance", {"is_taxable": True, "display_order": 3}),
            ("PRIME", "Prime de risque", "Risk allowance", "bonus", {"is_taxable": True, "display_order": 4}),
            ("CNSS", "Cotisation sociale (part agent)", "Social contribution (employee)", "employee_contribution", {"display_order": 10}),
            ("CNSS_PAT", "Cotisation sociale (part employeur)", "Social contribution (employer)", "employer_contribution", {"display_order": 20}),
            ("IPR", "Impôt sur le revenu", "Income tax", "tax", {"display_order": 30})]:
        comp[code] = drh.post("payroll-components", {"code": code, "name": t(fr + " (exemple)", en + " (example)"), "component_type": typ, **extra})
    def rule(c, method, seq, **fields):
        r = drh.post("payroll-rules", {"payroll_component_id": comp[c]["id"], "calculation_method": method, "calculation_sequence": seq,
                                       "valid_from": "2026-01-01", **fields})
        if r:
            adj.post(f"payroll-rules/{r['id']}/approve")
    rule("BASE", "grid_lookup", 10, param_prorate=True)
    rule("TRANSP", "fixed_amount", 20, param_amount=60000)
    rule("PRIME", "formula", 30, param_expression="BASE * 0.15")
    rule("CNSS", "percentage", 50, param_rate=5, param_base="CONTRIBUTORY")
    rule("CNSS_PAT", "percentage", 50, param_rate=9, param_base="CONTRIBUTORY")
    rule("IPR", "bracket_scale", 60, param_base="TAXABLE", param_brackets="0;500000;0\n500000;1500000;15\n1500000;;30")
    # Avantage individuel (M10) en USD, validé par une seconde personne
    c = drh.post("employee-compensations", {"employee_id": E("INSP-0004"), "payroll_component_id": comp["LOGT"]["id"], "amount": 150,
        "currency": "USD", "start_date": "2026-01-01", "decision_reference": "DEC-2026-021 (exemple)"})
    if c:
        adj.post(f"employee-compensations/{c['id']}/approve")
    drh.post("employee-compensations", {"employee_id": E("INSP-0008"), "payroll_component_id": comp["LOGT"]["id"], "amount": 100,
        "currency": "USD", "start_date": "2026-12-01", "decision_reference": "DEC-2026-140 (exemple)"})
    for n, bank, acct in [("INSP-0004", "Banque d'exemple", "0012 3456 7890"), ("INSP-0005", "Banque d'exemple", "0012 9876 5432")]:
        m = paie.post("employee-payment-methods", {"employee_id": E(n), "method": "bank_transfer", "provider_name": bank, "account_number": acct})
        if m:
            drh.post(f"employee-payment-methods/{m['id']}/verify")
    m = paie.post("employee-payment-methods", {"employee_id": E("INSP-0009"), "method": "mobile_money", "provider_name": "Opérateur d'exemple",
                                               "account_number": "+243 81 000 0009"})

    oct_ = paie.post("payroll-periods", {"code": "2026-10", "period_start": "2026-10-01", "period_end": "2026-10-31", "payment_date": "2026-10-31"})
    nov = paie.post("payroll-periods", {"code": "2026-11", "period_start": "2026-11-01", "period_end": "2026-11-30", "payment_date": "2026-11-30"})
    if nov:
        paie.post("payroll-adjustments", {"employee_id": E("INSP-0006"), "payroll_component_id": comp["PRIME"]["id"], "target_period_id": nov["id"],
            "adjustment_type": "exceptional_bonus", "amount": 75000, "reason": "Prime ponctuelle d'exemple"}, quiet=True)
    for period, final in [(oct_, True), (nov, False)]:
        if not period:
            continue
        run = paie.post("payroll-runs", {"payroll_period_id": period["id"], "run_type": "regular"})
        if run:
            paie.post(f"payroll-runs/{run['id']}/calculate")
            paie.post(f"payroll-runs/{run['id']}/submit")
            if final:
                drh.post(f"payroll-runs/{run['id']}/approve")
                drh.post(f"payroll-runs/{run['id']}/close")
                drh.post(f"payroll-runs/{run['id']}/payment-batches")

print(f"Étape 2 terminée, {len(ERRORS)} erreur(s).")
