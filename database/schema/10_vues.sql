-- =============================================================================
-- 10 - Vues de lecture (reporting M17, portail, contrôles).
-- Toutes les vues sont en security_invoker : elles respectent la RLS de l'appelant.
-- Les libellés sont fournis en fr et en ; l'API choisit selon la langue de l'utilisateur.
-- =============================================================================

CREATE VIEW v_current_assignments WITH (security_invoker = true) AS
SELECT a.*
FROM employee_assignments a
WHERE a.is_primary
  AND a.status IN ('active', 'planned')
  AND a.start_date <= CURRENT_DATE
  AND (a.end_date IS NULL OR a.end_date >= CURRENT_DATE);
COMMENT ON VIEW v_current_assignments IS 'Affectation principale en cours de chaque agent (l''historique reste dans employee_assignments).';

CREATE VIEW v_employee_directory WITH (security_invoker = true) AS
SELECT e.organization_id,
       e.id                     AS employee_id,
       e.employee_number,
       e.administrative_number,
       p.last_name, p.middle_name, p.first_name, p.sex, p.birth_date,
       e.hire_date,
       e.lifecycle_status,
       ca.department_id,
       i18n(d.name, 'fr')       AS department_name_fr,
       i18n(d.name, 'en')       AS department_name_en,
       ca.position_id,
       i18n(pos.title, 'fr')    AS position_title_fr,
       i18n(pos.title, 'en')    AS position_title_en,
       ca.site_id,
       s.province_id,
       ca.supervisor_employee_id,
       g.job_grade_id,
       g.step                   AS grade_step,
       jg.job_category_id,
       c.contract_type_id
FROM employees e
JOIN people p                  ON p.id = e.person_id
LEFT JOIN v_current_assignments ca ON ca.employee_id = e.id
LEFT JOIN departments d        ON d.id = ca.department_id
LEFT JOIN positions pos        ON pos.id = ca.position_id
LEFT JOIN sites s              ON s.id = ca.site_id
LEFT JOIN LATERAL (
    SELECT eg.job_grade_id, eg.step FROM employee_grades eg
    WHERE eg.employee_id = e.id AND eg.start_date <= CURRENT_DATE
      AND (eg.end_date IS NULL OR eg.end_date >= CURRENT_DATE)
    LIMIT 1) g ON true
LEFT JOIN job_grades jg        ON jg.id = g.job_grade_id
LEFT JOIN LATERAL (
    SELECT ec.contract_type_id FROM employment_contracts ec
    WHERE ec.employee_id = e.id AND ec.status IN ('active', 'suspended')
    ORDER BY ec.start_date DESC LIMIT 1) c ON true
WHERE e.deleted_at IS NULL;
COMMENT ON VIEW v_employee_directory IS 'Annuaire consolidé : identité, affectation, grade et contrat en cours (base des listes et tableaux de bord d''effectifs).';

CREATE VIEW v_workforce_stats WITH (security_invoker = true) AS
SELECT organization_id, department_id, province_id, job_category_id, contract_type_id, sex, lifecycle_status,
       count(*) AS headcount
FROM v_employee_directory
GROUP BY GROUPING SETS (
    (organization_id),
    (organization_id, department_id),
    (organization_id, province_id),
    (organization_id, job_category_id),
    (organization_id, contract_type_id),
    (organization_id, sex),
    (organization_id, lifecycle_status));
COMMENT ON VIEW v_workforce_stats IS 'Effectifs par direction, province, catégorie, statut, sexe (indicateurs M17).';

CREATE VIEW v_position_occupancy WITH (security_invoker = true) AS
SELECT pos.organization_id, pos.id AS position_id, pos.code, pos.title, pos.department_id,
       pos.budgeted_headcount,
       count(ca.id)                                   AS occupied,
       GREATEST(pos.budgeted_headcount - count(ca.id), 0) AS vacancies
FROM positions pos
LEFT JOIN v_current_assignments ca ON ca.position_id = pos.id
WHERE pos.status = 'active' AND pos.deleted_at IS NULL
GROUP BY pos.organization_id, pos.id;
COMMENT ON VIEW v_position_occupancy IS 'Postes budgétisés, occupés et vacants (planification des effectifs).';

CREATE VIEW v_retirement_forecast WITH (security_invoker = true) AS
SELECT d.organization_id, d.employee_id, d.employee_number, d.last_name, d.first_name, d.birth_date,
       (s.value #>> '{}')::int                                          AS retirement_age_limit,
       (d.birth_date + make_interval(years => (s.value #>> '{}')::int))::date AS projected_retirement_date
FROM v_employee_directory d
JOIN LATERAL (
    SELECT os.value FROM organization_settings os
    WHERE os.organization_id = d.organization_id AND os.key = 'retirement.age_limit'
      AND os.valid_from <= CURRENT_DATE AND (os.valid_to IS NULL OR os.valid_to >= CURRENT_DATE)
    ORDER BY os.valid_from DESC LIMIT 1) s ON true
WHERE d.birth_date IS NOT NULL AND d.lifecycle_status IN ('active', 'suspended');
COMMENT ON VIEW v_retirement_forecast IS 'Départs à la retraite prévisionnels, calculés avec l''âge limite paramétré par l''institution (organization_settings retirement.age_limit) ; vide tant que le paramètre n''est pas saisi.';

CREATE VIEW v_attendance_monthly WITH (security_invoker = true) AS
SELECT organization_id, employee_id, date_trunc('month', work_date)::date AS month,
       count(*) FILTER (WHERE day_status IN ('present', 'late'))           AS days_present,
       count(*) FILTER (WHERE day_status = 'late')                         AS days_late,
       count(*) FILTER (WHERE day_status = 'absent')                       AS days_absent,
       count(*) FILTER (WHERE day_status NOT IN ('holiday', 'rest_day'))   AS days_expected,
       sum(late_minutes)     AS late_minutes,
       sum(overtime_minutes) AS overtime_minutes,
       round(100.0 * count(*) FILTER (WHERE day_status = 'absent')
             / NULLIF(count(*) FILTER (WHERE day_status NOT IN ('holiday', 'rest_day', 'on_leave', 'on_mission')), 0), 2)
             AS absenteeism_rate,
       round(100.0 * count(*) FILTER (WHERE day_status = 'present')
             / NULLIF(count(*) FILTER (WHERE day_status IN ('present', 'late')), 0), 2)
             AS punctuality_rate
FROM attendance_summaries
GROUP BY organization_id, employee_id, date_trunc('month', work_date);
COMMENT ON VIEW v_attendance_monthly IS 'Synthèse mensuelle de présence par agent : taux d''absentéisme et de ponctualité.';

CREATE VIEW v_edge_sync_status WITH (security_invoker = true) AS
SELECT n.organization_id, n.id AS edge_node_id, n.code, n.site_id, n.status, n.last_seen_at, n.last_synced_until,
       now() - n.last_synced_until AS sync_lag,
       (SELECT count(*) FROM attendance_events ev
         WHERE ev.edge_node_id = n.id AND ev.validation_status IN ('pending', 'unmatched')) AS events_to_process
FROM edge_nodes n;
COMMENT ON VIEW v_edge_sync_status IS 'État de synchronisation des serveurs Edge (retard, événements non traités) - RG016.';

CREATE VIEW v_payroll_period_readiness WITH (security_invoker = true) AS
SELECT p.organization_id, p.id AS payroll_period_id, p.code, p.status,
       (SELECT count(*) FROM payroll_period_unsynced_nodes(p.id))      AS unsynced_edge_nodes,
       (SELECT count(*) FROM attendance_adjustments aa
         WHERE aa.organization_id = p.organization_id AND aa.status = 'requested'
           AND aa.work_date BETWEEN p.period_start AND p.period_end)    AS pending_attendance_adjustments,
       (SELECT count(*) FROM overtime_records o
         WHERE o.organization_id = p.organization_id AND o.status = 'pending'
           AND o.work_date BETWEEN p.period_start AND p.period_end)     AS pending_overtime
FROM payroll_periods p;
COMMENT ON VIEW v_payroll_period_readiness IS 'Contrôles préalables à la clôture d''une paie : synchronisation Edge, corrections et heures supplémentaires en attente.';

CREATE VIEW v_missing_required_documents WITH (security_invoker = true) AS
SELECT e.organization_id, e.id AS employee_id, dt.id AS document_type_id, dt.code AS document_type_code, dt.name
FROM employees e
JOIN document_types dt ON dt.is_required_for_employee
                      AND (dt.organization_id IS NULL OR dt.organization_id = e.organization_id)
WHERE e.lifecycle_status IN ('pre_hire', 'active', 'suspended')
  AND NOT EXISTS (SELECT 1 FROM documents d
                  WHERE d.employee_id = e.id AND d.document_type_id = dt.id AND d.status = 'active'
                    AND (d.expires_on IS NULL OR d.expires_on >= CURRENT_DATE));
COMMENT ON VIEW v_missing_required_documents IS 'Pièces obligatoires manquantes ou expirées par agent (alertes M16).';
