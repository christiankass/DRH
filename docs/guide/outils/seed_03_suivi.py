"""Données d'exemple 3/3 : recrutement, formations, évaluations, discipline, missions, départs, Edge."""
from demo_api import as_user, t, ERRORS

drh, adj, dg, agent = as_user("drh@insp.test"), as_user("adjoint@insp.test"), as_user("dg@insp.test"), as_user("agent@insp.test")
emps = {e["employee_number"]: e for e in drh.get("employees?per_page=200")}
E = lambda n: emps[n]["id"]
dept = {d["code"]: d["id"] for d in drh.get("departments?per_page=200")}
pos = {p["code"]: p["id"] for p in drh.get("positions?per_page=200")}
cdd = drh.find("contract-types", "code", "CDD")

# --- Recrutement
if not drh.find("recruitment-plans", "code", "PR-2027"):
    plan = drh.post("recruitment-plans", {"code": "PR-2027", "name": t("Plan de recrutement 2027", "2027 recruitment plan"), "fiscal_year": 2027})
    need = drh.post("recruitment-needs", {"recruitment_plan_id": plan["id"], "department_id": dept["LAB"], "position_id": pos["TECH"],
        "headcount": 1, "justification": "Renforcement de la surveillance génomique (exemple)", "priority": "high"})
    adj.post(f"recruitment-needs/{need['id']}/validate")
    need2 = drh.post("recruitment-needs", {"recruitment_plan_id": plan["id"], "department_id": dept["EPI"], "position_id": pos["EPI"],
        "headcount": 2, "justification": "Couverture des antennes provinciales (exemple)", "priority": "medium"})
    offer = drh.post("recruitment-offers", {"recruitment_need_id": need["id"], "contract_type_id": cdd["id"],
        "title": t("Technicien de laboratoire", "Laboratory technician"),
        "description": t("Analyses de biologie moléculaire au Laboratoire national. Poste basé à Kinshasa (offre d'exemple).",
                         "Molecular biology analyses at the National laboratory. Based in Kinshasa (example offer).")})
    drh.post(f"recruitment-offers/{offer['id']}/publish")
    apps = []
    for last, first, sex, doc, deg, yrs in [("KASONGO", "Aimée", "F", "OP0012345", "Licence en biologie médicale", 4),
                                          ("MWAMBA", "Christophe", "M", "OP0067890", "Graduat en techniques de laboratoire", 6),
                                          ("LOKWA", "Nadège", "F", "OP0024680", "Licence en biologie", 2)]:
        c = drh.post("candidates", {"last_name": last, "first_name": first, "sex": sex, "id_document_type_code": "passport",
            "id_document_number": doc, "email": f"{first.lower()}.{last.lower()}@exemple.cd", "highest_degree": deg,
            "years_of_experience": yrs, "consent": True})
        apps.append(drh.post("applications", {"recruitment_offer_id": offer["id"], "candidate_id": c["id"]}))
    for app, (w, i) in zip(apps, [(16, 78), (14, 85), (None, None)]):
        if w is None:
            continue
        drh.post(f"applications/{app['id']}/shortlist")
        drh.post("candidate-evaluations", {"application_id": app["id"], "evaluation_type": "written_test", "score": w, "max_score": 20})
        drh.post("candidate-evaluations", {"application_id": app["id"], "evaluation_type": "interview", "score": i, "max_score": 100})
    drh.post(f"recruitment-offers/{offer['id']}/rank")

# --- Formations et compétences
if not drh.find("competencies", "code", "SEQ"):
    seq = drh.post("competencies", {"code": "SEQ", "name": t("Séquençage génomique", "Genomic sequencing"), "domain_code": "laboratory"})
    sur = drh.post("competencies", {"code": "SURV", "name": t("Surveillance épidémiologique", "Epidemiological surveillance"), "domain_code": "public_health"})
    prog = drh.post("training-programs", {"code": "GEN-01", "title": t("Surveillance génomique", "Genomic surveillance"), "duration_hours": 40,
        "is_certifying": True, "competencies": [{"competency_id": seq["id"], "target_level": 3}]})
    prog2 = drh.post("training-programs", {"code": "EPI-02", "title": t("Investigation des épidémies", "Outbreak investigation"), "duration_hours": 24,
        "competencies": [{"competency_id": sur["id"], "target_level": 3}]})
    drh.post("employee-competencies", {"employee_id": E("INSP-0008"), "competency_id": seq["id"], "level": 4, "source": "supervisor"})
    drh.post("employee-competencies", {"employee_id": E("INSP-0009"), "competency_id": seq["id"], "level": 2, "source": "supervisor"})
    drh.post("employee-competencies", {"employee_id": E("INSP-0005"), "competency_id": sur["id"], "level": 3, "source": "supervisor"})
    drh.post("training-needs", {"employee_id": E("INSP-0009"), "competency_id": seq["id"], "description": "Maîtriser le séquençage",
                                "source": "supervisor", "priority": "high"})
    s1 = drh.post("training-sessions", {"training_program_id": prog["id"], "code": "GEN-01-S1", "start_date": "2026-11-16", "end_date": "2026-11-20",
        "capacity": 12, "provider_name": "Organisme de formation (exemple)", "cost_amount": 1500, "cost_currency": "USD", "language": "fr"})
    a = drh.post("employee-trainings", {"employee_id": E("INSP-0009"), "training_session_id": s1["id"]})
    b = drh.post("employee-trainings", {"employee_id": E("INSP-0008"), "training_session_id": s1["id"]})
    drh.post(f"training-sessions/{s1['id']}/start")
    drh.post(f"employee-trainings/{a['id']}/result", {"status": "completed", "score": 16, "evaluation_rating": 5})
    drh.post(f"employee-trainings/{b['id']}/result", {"status": "completed", "score": 18, "evaluation_rating": 4})
    drh.post(f"training-sessions/{s1['id']}/complete")
    s2 = drh.post("training-sessions", {"training_program_id": prog2["id"], "code": "EPI-02-S1", "start_date": "2027-02-08", "end_date": "2027-02-10",
        "capacity": 20, "provider_name": "INSP (formation interne)", "language": "fr"})
    for n in ("INSP-0005", "INSP-0006", "INSP-0007"):
        drh.post("employee-trainings", {"employee_id": E(n), "training_session_id": s2["id"]})
    drh.post("employee-certifications", {"employee_id": E("INSP-0008"), "name": "Biosécurité niveau 3 (exemple)", "issued_on": "2025-01-15",
                                         "expires_on": "2026-12-31"})

# --- Évaluations
if not drh.find("performance-cycles", "code", "EVAL-2026"):
    cyc = drh.post("performance-cycles", {"code": "EVAL-2026", "name": t("Évaluation annuelle 2026", "2026 annual review"),
        "period_start": "2026-01-01", "period_end": "2026-12-31", "rating_scale_max": 20,
        "rating_bands": "TB;16;Très bien;Very good\nB;12;Bien;Good\nP;10;Passable;Fair\nI;0;Insuffisant;Insufficient"})
    crit = drh.post("performance-criteria", {"code": "QUAL", "name": t("Qualité du travail", "Quality of work"), "default_weight": 1})
    drh.post("performance-criteria", {"code": "ASSI", "name": t("Assiduité", "Attendance"), "default_weight": 1})
    objs = {}
    for n, title, ind, tgt in [("INSP-0005", "Produire le bulletin épidémiologique hebdomadaire", "Bulletins publiés", "52"),
                               ("INSP-0009", "Analyser 500 échantillons", "Échantillons analysés", "500")]:
        o = drh.post("performance-objectives", {"performance_cycle_id": cyc["id"], "employee_id": E(n), "title": title, "indicator": ind,
                                                 "target_value": tgt, "weight": 3})
        if o:
            drh.post(f"performance-objectives/{o['id']}/agree")
            objs[n] = o
    drh.post(f"performance-cycles/{cyc['id']}/start")
    rv = drh.post("performance-reviews", {"performance_cycle_id": cyc["id"], "employee_id": E("INSP-0009"), "review_type": "supervisor"})
    if rv:
        items = drh.get(f"performance-reviews/{rv['id']}").get("items", [])
        scores = {}
        for it, note in zip(items, (14, 16, 17)):
            scores[f"score_{it['kind']}_{it['id']}"] = note
        drh.call("PUT", f"performance-reviews/{rv['id']}/scores", {**scores, "strengths": "Rigueur et ponctualité (exemple)"})
        drh.post(f"performance-reviews/{rv['id']}/submit")

# --- Discipline et distinctions (types = listes de valeurs de l'institution)
if not (drh.get("disciplinary-cases?per_page=5") or []):
    for domain, code, fr, en in [("sanction_type", "BLAME", "Blâme", "Reprimand"), ("sanction_type", "AVERT", "Avertissement", "Warning"),
                                 ("award_type", "MERITE", "Lettre de félicitations", "Letter of commendation")]:
        drh.post("reference-values", {"domain": domain, "code": code, "label": t(fr, en)})
    refs = {r["code"]: r["id"] for r in (drh.get("reference-values?per_page=500") or [])}
    case = drh.post("disciplinary-cases", {"employee_id": E("INSP-0012"), "case_type": "procedure",
        "facts": "Absences répétées non justifiées (exemple)", "facts_date": "2026-10-01"})
    if case:
        drh.post(f"disciplinary-cases/{case['id']}/hearing", {"hearing_date": "2026-10-15"})
    w = drh.post("disciplinary-cases", {"employee_id": E("INSP-0009"), "case_type": "warning", "facts": "Retards répétés (exemple)"})
    if w:
        drh.post(f"disciplinary-cases/{w['id']}/decisions", {"sanction_type_id": refs.get("AVERT"), "decision_reference": "DEC-DISC-001 (exemple)",
            "decision_date": "2026-11-10", "authority": "Directeur des ressources humaines"})
    drh.post("awards", {"employee_id": E("INSP-0006"), "award_type_id": refs.get("MERITE"), "award_date": "2026-06-30",
                        "reason": "Riposte à l'épidémie de choléra (exemple)"})

# --- Missions
if not (drh.get("missions?per_page=5") or []):
    drh.call("PUT", "settings/missions.default_per_diem_currency", {"value": "USD"})
    m1 = drh.post("missions", {"purpose": "Investigation de cas de choléra", "mission_type": "domestic", "destination_text": "Kalemie (Tanganyika)",
        "departure_date": "2026-11-24", "return_date": "2026-11-28", "funding_source": "Partenaire (exemple)"})
    if m1:
        p = drh.post("mission-participants", {"mission_id": m1["id"], "employee_id": E("INSP-0005"), "role": "Épidémiologiste",
                                               "daily_allowance": 50, "allowance_days": 5})
        drh.post("mission-participants", {"mission_id": m1["id"], "employee_id": E("INSP-0006"), "role": "Épidémiologiste",
                                          "daily_allowance": 50, "allowance_days": 5})
        drh.post(f"missions/{m1['id']}/submit")
        dg.post(f"missions/{m1['id']}/approve")
        drh.post(f"missions/{m1['id']}/start")
        drh.post("mission-expenses", {"mission_participant_id": p["id"], "expense_category": "transport", "expense_date": "2026-11-24",
            "amount": 180, "currency": "USD", "description": "Billet Kinshasa-Kalemie (exemple)"})
        drh.post(f"missions/{m1['id']}/complete")
        agent.post(f"me/missions/{m1['id']}/reports", {"summary": "12 cas confirmés, riposte organisée avec la zone de santé (exemple)."})
    m2 = drh.post("missions", {"purpose": "Supervision de l'antenne du Nord-Kivu", "mission_type": "domestic", "destination_text": "Goma (Nord-Kivu)",
        "departure_date": "2026-12-14", "return_date": "2026-12-18", "funding_source": "Budget de l'INSP"})
    if m2:
        drh.post("mission-participants", {"mission_id": m2["id"], "employee_id": E("INSP-0004"), "role": "Chef de mission",
                                          "daily_allowance": 60, "allowance_days": 5})
        drh.post(f"missions/{m2['id']}/submit")

# --- Départs
if not (drh.get("employee-exits?per_page=5") or []):
    x = drh.post("employee-exits", {"employee_id": E("INSP-0011"), "exit_type": "retirement", "effective_date": "2027-06-01",
        "decision_reference": "ARR-2026-31 (exemple)", "pension_body": "Caisse de retraite (exemple)"})
    if x:
        drh.post(f"employee-exits/{x['id']}/validate")

# --- Edge : un serveur de site
if not (drh.get("edge-nodes?per_page=5") or []):
    drh.post("edge-nodes", {"code": "EDGE-GOM", "name": "Serveur local de Goma (exemple)",
                            "site_id": drh.find("sites", "code", "GOM")["id"]})

# --- Export de données (reporting)
drh.post("data-exports", {"export_type": "workforce", "format": "csv"}, quiet=True)

print(f"Étape 3 terminée, {len(ERRORS)} erreur(s).")
for e in ERRORS:
    print(" -", e[:300])
