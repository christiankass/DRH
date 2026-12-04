"""Données d'exemple 1/3 : comptes, structure, agents, contrats, carrières, documents.
Toutes les valeurs sont fictives (exemples pour le guide)."""
import io, subprocess, os
from demo_api import as_user as Client, t, INSP, ERRORS

PSQL = ["psql", "-X", "-q", "-v", "ON_ERROR_STOP=1", "-d", os.environ.get("PGDATABASE", "sigrh")]

def sql(q):
    subprocess.run(PSQL, input=q, text=True, check=True)

# --- Comptes d'exemple supplémentaires (même mot de passe que les comptes de démonstration)
USERS = [
    ("dg@insp.test", "Directrice générale (exemple)", "general_director"),
    ("paie@insp.test", "Gestionnaire de paie (exemple)", "payroll_officer"),
    ("adjoint@insp.test", "DRH adjoint (exemple)", "hr_director"),
    ("chef.epi@insp.test", "Chef du service Épidémiologie (exemple)", "unit_head"),
    ("agent@insp.test", "Agent INSP (exemple)", "employee"),
]
for email, name, role in USERS:
    sql(f"""
INSERT INTO users (id, email, display_name, password_hash, status, locale, failed_login_count)
SELECT gen_random_uuid(), '{email}', '{name.replace("'", "''")}', password_hash, 'active', 'fr', 0
FROM users WHERE email = 'drh@insp.test' ON CONFLICT DO NOTHING;
INSERT INTO user_organizations (organization_id, user_id, is_default)
SELECT '{INSP}', id, true FROM users WHERE email = '{email}' ON CONFLICT DO NOTHING;
INSERT INTO user_role_assignments (organization_id, user_id, role_id)
SELECT '{INSP}', u.id, r.id FROM users u, roles r WHERE u.email = '{email}' AND r.code = '{role}' AND r.organization_id IS NULL
AND NOT EXISTS (SELECT 1 FROM user_role_assignments a WHERE a.user_id = u.id AND a.role_id = r.id);
""")

drh = Client("drh@insp.test")
prov = {p["code"]: p["id"] for p in (drh.get("provinces?per_page=100") or [])}

# --- Sites
sites = {"KIN": drh.find("sites", "code", "KIN")}
sites["LUB"] = drh.ensure("sites", "code", {"code": "LUB", "name": t("Antenne du Haut-Katanga", "Haut-Katanga branch"),
    "site_type": "provincial_office", "city": "Lubumbashi", "province_id": prov.get("CD-HK")})
sites["GOM"] = drh.ensure("sites", "code", {"code": "GOM", "name": t("Antenne du Nord-Kivu", "North Kivu branch"),
    "site_type": "provincial_office", "city": "Goma", "province_id": prov.get("CD-NK")})
sites["LNSP"] = drh.ensure("sites", "code", {"code": "LNSP", "name": t("Laboratoire national, Kinshasa", "National laboratory, Kinshasa"),
    "site_type": "laboratory", "city": "Kinshasa", "province_id": prov.get("CD-KN")})

# --- Types d'unités et organigramme
ut = {}
for code, fr, en, lvl in [("DG", "Direction générale", "Directorate general", 1), ("DIR", "Direction", "Directorate", 2),
                          ("SVC", "Service", "Unit", 3)]:
    ut[code] = drh.ensure("org-unit-types", "code", {"code": code, "name": t(fr, en), "hierarchy_level": lvl})

dept = {}
def department(code, fr, en, typ, parent=None, site="KIN"):
    body = {"code": code, "name": t(fr, en), "org_unit_type_id": ut[typ]["id"], "valid_from": "2020-01-01",
            "site_id": sites[site]["id"]}
    if parent:
        body["parent_id"] = dept[parent]["id"]
    dept[code] = drh.ensure("departments", "code", body)

department("DG", "Direction générale", "Directorate general", "DG")
department("DS", "Direction scientifique", "Science directorate", "DIR", "DG")
department("DAF", "Direction administrative et financière", "Administration and finance directorate", "DIR", "DG")
department("EPI", "Service d'épidémiologie", "Epidemiology unit", "SVC", "DS")
department("LAB", "Laboratoire national", "National laboratory", "SVC", "DS", "LNSP")
department("RH", "Service des ressources humaines", "Human resources unit", "SVC", "DAF")
department("FIN", "Service des finances", "Finance unit", "SVC", "DAF")
department("ANT", "Antennes provinciales", "Provincial branches", "SVC", "DS", "LUB")

# --- Catégories, grades, postes (exemples : la nomenclature officielle se paramètre)
cat = {}
for code, fr, en in [("CAD", "Cadres", "Senior staff"), ("MAI", "Agents de maîtrise", "Supervisory staff"), ("EXE", "Agents d'exécution", "Operational staff")]:
    cat[code] = drh.ensure("job-categories", "code", {"code": code, "name": t(fr, en)})
grade = {}
for i, (code, fr, en, c) in enumerate([("DIR", "Directeur", "Director", "CAD"), ("CB", "Chef de bureau", "Head of office", "CAD"),
        ("ATB1", "Attaché de bureau de 1re classe", "Office attaché, 1st class", "MAI"),
        ("ATB2", "Attaché de bureau de 2e classe", "Office attaché, 2nd class", "MAI"),
        ("AGB1", "Agent de bureau de 1re classe", "Office clerk, 1st class", "EXE")], start=1):
    grade[code] = drh.ensure("job-grades", "code", {"code": code, "name": t(fr, en), "rank_order": i, "job_category_id": cat[c]["id"]})

pos = {}
for code, fr, en, d, g, n, head in [
        ("DG", "Directeur général", "Director general", "DG", "DIR", 1, True),
        ("DS", "Directeur scientifique", "Science director", "DS", "DIR", 1, True),
        ("DAF", "Directeur administratif et financier", "Administration and finance director", "DAF", "DIR", 1, True),
        ("CEPI", "Chef du service d'épidémiologie", "Head of epidemiology", "EPI", "CB", 1, True),
        ("EPI", "Épidémiologiste", "Epidemiologist", "EPI", "ATB1", 4, False),
        ("BIO", "Biologiste", "Biologist", "LAB", "ATB1", 3, False),
        ("TECH", "Technicien de laboratoire", "Laboratory technician", "LAB", "ATB2", 4, False),
        ("GRH", "Gestionnaire RH", "HR officer", "RH", "ATB2", 2, False),
        ("CPT", "Comptable", "Accountant", "FIN", "ATB2", 2, False),
        ("SEC", "Secrétaire", "Secretary", "DG", "AGB1", 2, False)]:
    pos[code] = drh.ensure("positions", "code", {"code": code, "title": t(fr, en), "department_id": dept[d]["id"],
        "job_grade_id": grade[g]["id"], "budgeted_headcount": n, "is_unit_head": head})

# --- Agents (noms fictifs)
AGENTS = [
    # matricule, nom, postnom, prénom, sexe, naissance, embauche, dept, poste, site, grade, échelon, chef
    ("INSP-0001", "MBUYI", "KALALA", "Josée", "F", "1972-03-14", "2005-02-01", "DG", "DG", "KIN", "DIR", 4, None),
    ("INSP-0002", "KABONGO", "TSHIBANDA", "Patrick", "M", "1975-07-22", "2008-09-01", "DS", "DS", "KIN", "DIR", 3, "INSP-0001"),
    ("INSP-0003", "NSIMBA", "LUZOLO", "Bernadette", "F", "1978-11-05", "2010-01-15", "DAF", "DAF", "KIN", "DIR", 2, "INSP-0001"),
    ("INSP-0004", "ILUNGA", "MWAMBA", "Didier", "M", "1980-04-18", "2012-03-01", "EPI", "CEPI", "KIN", "CB", 3, "INSP-0002"),
    ("INSP-0005", "MUKENDI", "KAZADI", "Grâce", "F", "1988-06-30", "2016-07-01", "EPI", "EPI", "KIN", "ATB1", 2, "INSP-0004"),
    ("INSP-0006", "LUKUSA", "MBALA", "Jean-Pierre", "M", "1985-09-12", "2014-05-02", "EPI", "EPI", "LUB", "ATB1", 3, "INSP-0004"),
    ("INSP-0007", "BAHATI", "MUHINDO", "Esther", "F", "1990-01-25", "2018-10-01", "EPI", "EPI", "GOM", "ATB1", 1, "INSP-0004"),
    ("INSP-0008", "KAPINGA", "NGALULA", "Sarah", "F", "1983-08-09", "2011-04-01", "LAB", "BIO", "LNSP", "ATB1", 3, "INSP-0002"),
    ("INSP-0009", "MAKIESE", "NZUZI", "Olivier", "M", "1992-12-03", "2020-02-03", "LAB", "TECH", "LNSP", "ATB2", 1, "INSP-0008"),
    ("INSP-0010", "TSHILOMBO", "KABEYA", "Chantal", "F", "1987-02-17", "2015-09-01", "RH", "GRH", "KIN", "ATB2", 2, "INSP-0003"),
    ("INSP-0011", "MASIKA", "KAVIRA", "Pascal", "M", "1966-05-08", "1995-06-01", "FIN", "CPT", "KIN", "ATB2", 5, "INSP-0003"),
    ("INSP-0012", "NGOY", "KASONGO", "Rachel", "F", "1995-10-21", "2023-01-09", "DG", "SEC", "KIN", "AGB1", 1, "INSP-0001"),
]
emp = {}
for (num, last, middle, first, sex, birth, hire, d, p, s, g, step, boss) in AGENTS:
    existing = drh.find("employees?search=" + num, "employee_number", num)
    if existing:
        emp[num] = existing
        continue
    body = {"employee_number": num, "last_name": last, "middle_name": middle, "first_name": first, "sex": sex,
            "birth_date": birth, "birth_place": "Kinshasa", "nationality_code": "CD", "hire_date": hire,
            "department_id": dept[d]["id"], "position_id": pos[p]["id"], "site_id": sites[s]["id"],
            "job_grade_id": grade[g]["id"], "grade_step": step, "lifecycle_status": "active",
            "phone": "+243 81 000 00" + num[-2:], "email": f"{first.lower().replace('é','e').replace('â','a').replace('-','')}.{last.lower()}@insp.exemple"}
    if boss:
        body["supervisor_employee_id"] = emp[boss]["id"]
    emp[num] = drh.post("employees", body)

# Comptes liés à un dossier agent
for email, num in [("agent@insp.test", "INSP-0005"), ("chef.epi@insp.test", "INSP-0004"), ("dg@insp.test", "INSP-0001"),
                   ("drh@insp.test", "INSP-0003")]:
    sql(f"UPDATE user_organizations SET employee_id = '{emp[num]['id']}' FROM users u WHERE u.id = user_organizations.user_id "
        f"AND u.email = '{email}' AND organization_id = '{INSP}';")

# --- Types de contrat et contrats
ctype = {}
ctype["CDI"] = drh.ensure("contract-types", "code", {"code": "CDI", "name": t("Contrat à durée indéterminée", "Permanent contract"), "has_end_date": False})
ctype["CDD"] = drh.ensure("contract-types", "code", {"code": "CDD", "name": t("Contrat à durée déterminée", "Fixed-term contract"), "has_end_date": True})
existing = drh.get("contracts?per_page=200") or []
done = {c.get("reference_number") for c in existing}
for i, (num, *_rest) in enumerate(AGENTS, start=1):
    ref = f"CT-2026-{i:03d}"
    if ref in done:
        continue
    fixed = num in ("INSP-0009", "INSP-0012")
    body = {"employee_id": emp[num]["id"], "contract_type_id": ctype["CDD" if fixed else "CDI"]["id"],
            "reference_number": ref, "start_date": "2026-01-01"}
    if fixed:
        body["end_date"] = "2027-01-31" if num == "INSP-0009" else "2026-12-31"
    c = drh.post("contracts", body)
    if c and num != "INSP-0012":
        drh.post(f"contracts/{c['id']}/submit")
        adj = Client("adjoint@insp.test")
        adj.post(f"contracts/{c['id']}/approve") or drh.post(f"contracts/{c['id']}/approve", quiet=True)

# --- Carrières : un avancement validé, une promotion en attente
ev = drh.get("career-events?per_page=50") or []
if not ev:
    e1 = drh.post("career-events", {"employee_id": emp["INSP-0009"]["id"], "event_type": "step_advancement", "effective_date": "2026-07-01",
                                    "comment": "Avancement d'échelon (exemple)"})
    if e1:
        drh.post(f"career-events/{e1['id']}/submit")
        Client("adjoint@insp.test").post(f"career-events/{e1['id']}/approve")
    e2 = drh.post("career-events", {"employee_id": emp["INSP-0005"]["id"], "event_type": "promotion", "effective_date": "2027-01-01",
                                    "to_job_grade_id": grade["CB"]["id"], "to_grade_step": 1, "decision_reference": "DEC-2026-114 (exemple)"})
    if e2:
        drh.post(f"career-events/{e2['id']}/submit")

# --- Documents
dtype = {}
for code, fr, en, catg, exp, req in [("CNI", "Carte d'identité / passeport", "Identity card / passport", "identity", True, True),
        ("DIP", "Diplôme", "Diploma", "education", False, True), ("ACTE", "Acte de nomination", "Appointment decision", "decision", False, False)]:
    dtype[code] = drh.ensure("document-types", "code", {"code": code, "name": t(fr, en), "category": catg, "has_expiry": exp,
                                                        "is_required_for_employee": req})
if not (drh.get("documents?per_page=5") or []):
    pdf = b"%PDF-1.4\n% Document d'exemple SIGRH\n"
    for num, code, title, extra in [("INSP-0005", "DIP", "Master en santé publique (exemple)", {}),
                                    ("INSP-0005", "CNI", "Passeport (exemple)", {"issued_on": "2022-01-10", "expires_on": "2027-01-09"}),
                                    ("INSP-0004", "ACTE", "Arrêté de nomination (exemple)", {}),
                                    ("INSP-0008", "DIP", "Doctorat en biologie médicale (exemple)", {})]:
        drh.post("documents", {"document_type_id": dtype[code]["id"], "employee_id": emp[num]["id"], "title": title, **extra},
                 files={"file": (f"{code.lower()}.pdf", io.BytesIO(pdf), "application/pdf")})

print(f"Étape 1 terminée, {len(ERRORS)} erreur(s).")
