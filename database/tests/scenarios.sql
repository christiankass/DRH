-- =============================================================================
-- Tests d'intégrité du schéma SIGRH (critères de recette T01-T15 du cahier des charges)
-- Exécution : database/scripts/test.sh (base jetable PostgreSQL 15+)
-- Les données de test sont créées en super-utilisateur, puis les scénarios sont joués
-- avec un rôle applicatif soumis à la RLS (membre de sigrh_app).
-- =============================================================================
\set ON_ERROR_STOP on
\set QUIET on
\pset tuples_only on
\pset format unaligned
SET client_min_messages = notice;

CREATE OR REPLACE FUNCTION pg_temp.expect_error(p_sql text, p_pattern text, p_label text)
RETURNS void LANGUAGE plpgsql AS $$
BEGIN
    BEGIN
        EXECUTE p_sql;
    EXCEPTION WHEN OTHERS THEN
        IF SQLERRM ~* p_pattern THEN
            RAISE NOTICE 'OK   %', p_label; RETURN;
        END IF;
        RAISE EXCEPTION 'ÉCHEC % : erreur inattendue « % »', p_label, SQLERRM;
    END;
    RAISE EXCEPTION 'ÉCHEC % : aucune erreur levée', p_label;
END $$;

CREATE OR REPLACE FUNCTION pg_temp.expect(p_cond boolean, p_label text)
RETURNS void LANGUAGE plpgsql AS $$
BEGIN
    IF p_cond IS NOT TRUE THEN RAISE EXCEPTION 'ÉCHEC %', p_label; END IF;
    RAISE NOTICE 'OK   %', p_label;
END $$;

-- ---------------------------------------------------------------- jeu de données
INSERT INTO languages VALUES ('fr', '{"fr":"Français","en":"French"}', true, true),
                             ('en', '{"fr":"Anglais","en":"English"}', true, false);
INSERT INTO currencies (code, name, symbol) VALUES ('CDF', '{"fr":"Franc congolais","en":"Congolese franc"}', 'FC'),
                                                  ('USD', '{"fr":"Dollar américain","en":"US dollar"}', '$');
INSERT INTO organizations (id, code, acronym, name, organization_type, default_currency) VALUES
 ('a0000000-0000-0000-0000-00000000000a', 'INSP',  'INSP',  '{"fr":"Institut National de Santé Publique","en":"National Institute of Public Health"}', 'institute', 'CDF'),
 ('b0000000-0000-0000-0000-00000000000b', 'COUSP', 'COUSP', '{"fr":"Centre des Opérations d''Urgence de Santé Publique","en":"Public Health Emergency Operations Centre"}', 'emergency_center', 'CDF');

INSERT INTO users (id, email, display_name) VALUES
 ('a1000000-0000-0000-0000-000000000001', 'prep@insp.test',  'Préparateur INSP'),
 ('a1000000-0000-0000-0000-000000000002', 'valid@insp.test', 'Valideur INSP'),
 ('b1000000-0000-0000-0000-000000000001', 'rh@cousp.test',   'RH COUSP');
INSERT INTO user_organizations (organization_id, user_id) VALUES
 ('a0000000-0000-0000-0000-00000000000a', 'a1000000-0000-0000-0000-000000000001'),
 ('a0000000-0000-0000-0000-00000000000a', 'a1000000-0000-0000-0000-000000000002'),
 ('b0000000-0000-0000-0000-00000000000b', 'b1000000-0000-0000-0000-000000000001');

-- structure de chaque institution
INSERT INTO sites (id, organization_id, code, name) VALUES
 ('a2000000-0000-0000-0000-000000000001', 'a0000000-0000-0000-0000-00000000000a', 'KIN', '{"fr":"Siège Kinshasa","en":"Kinshasa head office"}'),
 ('b2000000-0000-0000-0000-000000000001', 'b0000000-0000-0000-0000-00000000000b', 'KIN', '{"fr":"Siège","en":"Head office"}');
INSERT INTO org_unit_types (id, organization_id, code, name, hierarchy_level) VALUES
 ('a3000000-0000-0000-0000-000000000001', 'a0000000-0000-0000-0000-00000000000a', 'DIR', '{"fr":"Direction","en":"Directorate"}', 2),
 ('b3000000-0000-0000-0000-000000000001', 'b0000000-0000-0000-0000-00000000000b', 'DIR', '{"fr":"Direction","en":"Directorate"}', 2);
INSERT INTO departments (id, organization_id, org_unit_type_id, code, name) VALUES
 ('a4000000-0000-0000-0000-000000000001', 'a0000000-0000-0000-0000-00000000000a', 'a3000000-0000-0000-0000-000000000001', 'DRH',  '{"fr":"Direction des ressources humaines","en":"Human Resources Directorate"}'),
 ('a4000000-0000-0000-0000-000000000002', 'a0000000-0000-0000-0000-00000000000a', 'a3000000-0000-0000-0000-000000000001', 'DEPI', '{"fr":"Direction de l''épidémiologie","en":"Epidemiology Directorate"}'),
 ('b4000000-0000-0000-0000-000000000001', 'b0000000-0000-0000-0000-00000000000b', 'b3000000-0000-0000-0000-000000000001', 'OPS',  '{"fr":"Opérations","en":"Operations"}');
INSERT INTO contract_types (id, organization_id, code, name) VALUES
 ('a5000000-0000-0000-0000-000000000001', 'a0000000-0000-0000-0000-00000000000a', 'CTR', '{"fr":"Contractuel","en":"Contract staff"}'),
 ('b5000000-0000-0000-0000-000000000001', 'b0000000-0000-0000-0000-00000000000b', 'CTR', '{"fr":"Contractuel","en":"Contract staff"}');

-- une même personne travaille dans les deux institutions (§3.4)
INSERT INTO people (id, last_name, middle_name, first_name, sex, birth_date, id_document_type_code, id_document_number, created_by_organization_id) VALUES
 ('c0000000-0000-0000-0000-000000000001', 'KABEYA', 'MUKENDI', 'Grâce', 'F', '1980-05-12', 'national_id', 'X123', 'a0000000-0000-0000-0000-00000000000a'),
 ('c0000000-0000-0000-0000-000000000002', 'LUMBU',  NULL,      'Paul',  'M', '1975-02-01', 'national_id', 'Y456', 'b0000000-0000-0000-0000-00000000000b');
INSERT INTO employees (id, organization_id, person_id, employee_number, hire_date, lifecycle_status) VALUES
 ('a6000000-0000-0000-0000-000000000001', 'a0000000-0000-0000-0000-00000000000a', 'c0000000-0000-0000-0000-000000000001', 'INSP-0001',  '2015-01-05', 'active'),
 ('b6000000-0000-0000-0000-000000000001', 'b0000000-0000-0000-0000-00000000000b', 'c0000000-0000-0000-0000-000000000001', 'COUSP-0001', '2020-03-01', 'active'),
 ('b6000000-0000-0000-0000-000000000002', 'b0000000-0000-0000-0000-00000000000b', 'c0000000-0000-0000-0000-000000000002', 'COUSP-0002', '2019-07-01', 'active');
INSERT INTO employment_contracts (id, organization_id, employee_id, contract_type_id, reference_number, start_date, status, approved_at) VALUES
 ('a7000000-0000-0000-0000-000000000001', 'a0000000-0000-0000-0000-00000000000a', 'a6000000-0000-0000-0000-000000000001', 'a5000000-0000-0000-0000-000000000001', 'CTR-2015-001', '2015-01-05', 'active', now());

-- paie : période, rubrique, serveur Edge
INSERT INTO payroll_periods (id, organization_id, code, period_start, period_end) VALUES
 ('a8000000-0000-0000-0000-000000000001', 'a0000000-0000-0000-0000-00000000000a', '2026-11', '2026-11-01', '2026-11-30');
INSERT INTO payroll_components (id, organization_id, code, name, component_type) VALUES
 ('a9000000-0000-0000-0000-000000000001', 'a0000000-0000-0000-0000-00000000000a', 'BASE', '{"fr":"Salaire de base","en":"Base salary"}', 'base_salary');
INSERT INTO edge_nodes (id, organization_id, site_id, code, name, auth_key_fingerprint, last_synced_until) VALUES
 ('aa000000-0000-0000-0000-000000000001', 'a0000000-0000-0000-0000-00000000000a', 'a2000000-0000-0000-0000-000000000001', 'EDGE-KIN', 'Edge Kinshasa', 'fp-insp-kin', '2026-11-20 10:00+01');
INSERT INTO leave_types (id, organization_id, code, name, category, accrual_method, entitlement_days) VALUES
 ('ab000000-0000-0000-0000-000000000001', 'a0000000-0000-0000-0000-00000000000a', 'ANNUEL', '{"fr":"Congé annuel","en":"Annual leave"}', 'annual', 'annual_grant', 10);

-- ---------------------------------------------------------------- rôle applicatif
DO $$ BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'sigrh_test_app') THEN
        CREATE ROLE sigrh_test_app NOLOGIN IN ROLE sigrh_app;
    END IF;
END $$;
GRANT EXECUTE ON ALL FUNCTIONS IN SCHEMA pg_temp TO sigrh_test_app;
SET ROLE sigrh_test_app;

-- ================================================================ T01 / T02 / RG014
SET app.user_id = 'a1000000-0000-0000-0000-000000000001';
SET app.organization_ids = '{a0000000-0000-0000-0000-00000000000a}';
SET app.platform_admin = 'off';

SELECT pg_temp.expect((SELECT count(*) FROM employees) = 1, 'T02 INSP ne voit que ses agents');
SELECT pg_temp.expect((SELECT count(*) FROM employees WHERE organization_id = 'b0000000-0000-0000-0000-00000000000b') = 0,
                      'T02 dossiers COUSP invisibles depuis INSP');
SELECT pg_temp.expect((SELECT count(*) FROM organizations) = 1, 'T01 une institution ne voit que son espace');
SELECT pg_temp.expect((SELECT count(*) FROM people) = 1, 'T02 seules les personnes ayant un dossier INSP sont visibles');
SELECT pg_temp.expect((SELECT count(*) FROM users) = 2, 'T02 seuls les comptes rattachés à INSP sont visibles');
SELECT pg_temp.expect_error($$
    INSERT INTO employees (organization_id, person_id, employee_number, hire_date)
    VALUES ('b0000000-0000-0000-0000-00000000000b', 'c0000000-0000-0000-0000-000000000002', 'X', '2026-01-01')$$,
    'row-level security', 'T02 écriture dans une autre institution refusée');
-- un UPDATE ciblant un dossier d'une autre institution ne touche aucune ligne
UPDATE employees SET employee_number = 'HACK' WHERE id = 'b6000000-0000-0000-0000-000000000001';
SET app.organization_ids = '{b0000000-0000-0000-0000-00000000000b}';
SELECT pg_temp.expect((SELECT employee_number FROM employees WHERE id = 'b6000000-0000-0000-0000-000000000001') = 'COUSP-0001',
                      'T02 modification inter-institutions sans effet');
SET app.organization_ids = '{a0000000-0000-0000-0000-00000000000a}';

-- clé étrangère composite : impossible d'affecter un agent INSP à une direction COUSP
SELECT pg_temp.expect_error($$
    INSERT INTO employee_assignments (organization_id, employee_id, department_id, start_date)
    VALUES ('a0000000-0000-0000-0000-00000000000a', 'a6000000-0000-0000-0000-000000000001',
            'b4000000-0000-0000-0000-000000000001', '2026-01-01')$$,
    'foreign key', 'RG014 référence croisée entre institutions bloquée par la clé composite');

-- ================================================================ T03 / T04 / RG005
INSERT INTO employee_assignments (organization_id, employee_id, department_id, start_date, end_date, status)
VALUES ('a0000000-0000-0000-0000-00000000000a', 'a6000000-0000-0000-0000-000000000001', 'a4000000-0000-0000-0000-000000000001', '2015-01-05', '2025-12-31', 'ended');
INSERT INTO employee_assignments (organization_id, employee_id, department_id, start_date)
VALUES ('a0000000-0000-0000-0000-00000000000a', 'a6000000-0000-0000-0000-000000000001', 'a4000000-0000-0000-0000-000000000002', '2026-01-01');
SELECT pg_temp.expect((SELECT count(*) FROM employee_assignments) = 2, 'T04 mutation : historique conservé');
SELECT pg_temp.expect((SELECT department_id FROM v_current_assignments) = 'a4000000-0000-0000-0000-000000000002',
                      'T04 affectation actuelle distincte de l''historique');
SELECT pg_temp.expect_error($$
    INSERT INTO employee_assignments (organization_id, employee_id, department_id, start_date)
    VALUES ('a0000000-0000-0000-0000-00000000000a', 'a6000000-0000-0000-0000-000000000001',
            'a4000000-0000-0000-0000-000000000001', '2026-06-01')$$,
    'exclusion', 'RG005 deux affectations principales simultanées refusées');
SELECT pg_temp.expect_error($$
    INSERT INTO career_events (organization_id, employee_id, event_type, effective_date, status)
    VALUES ('a0000000-0000-0000-0000-00000000000a', 'a6000000-0000-0000-0000-000000000001', 'transfer', '2026-01-01', 'applied')$$,
    'check constraint', 'RG005 mutation appliquée sans validation refusée');
SELECT pg_temp.expect_error($$
    INSERT INTO employees (organization_id, person_id, employee_number, hire_date)
    VALUES ('a0000000-0000-0000-0000-00000000000a', 'c0000000-0000-0000-0000-000000000001', 'INSP-0001', '2026-01-01')$$,
    'unique', 'RG003 matricule unique dans l''institution');

-- ================================================================ i18n
SELECT pg_temp.expect_error($$
    INSERT INTO job_categories (organization_id, code, name) VALUES ('a0000000-0000-0000-0000-00000000000a', 'A', '{"es":"x"}')$$,
    'i18n_text', 'I18N langue non supportée refusée');
SELECT pg_temp.expect_error($$
    INSERT INTO job_categories (organization_id, code, name) VALUES ('a0000000-0000-0000-0000-00000000000a', 'A', '{"fr":"","en":""}')$$,
    'i18n_text', 'I18N libellé vide refusé');
SELECT pg_temp.expect((SELECT i18n(name, 'en') FROM departments WHERE code = 'DRH') = 'Human Resources Directorate'
                  AND i18n('{"fr":"Grade A"}'::jsonb, 'en') = 'Grade A', 'I18N lecture anglaise avec repli sur le français');

-- ================================================================ T05 / T06 / T07 / T08 / RG006
INSERT INTO sync_batches (id, organization_id, edge_node_id, item_count)
VALUES ('ac000000-0000-0000-0000-000000000001', 'a0000000-0000-0000-0000-00000000000a', 'aa000000-0000-0000-0000-000000000001', 1);
INSERT INTO attendance_events (id, organization_id, edge_node_id, sync_batch_id, external_user_ref, event_type, capture_method, occurred_at)
VALUES ('ad000000-0000-0000-0000-000000000001', 'a0000000-0000-0000-0000-00000000000a', 'aa000000-0000-0000-0000-000000000001',
        'ac000000-0000-0000-0000-000000000001', '0001', 'check_in', 'fingerprint', '2026-11-18 07:58+01')
ON CONFLICT (id) DO NOTHING;
-- l'Edge renvoie le même événement après une coupure (T07/T08)
INSERT INTO attendance_events (id, organization_id, edge_node_id, external_user_ref, event_type, capture_method, occurred_at)
VALUES ('ad000000-0000-0000-0000-000000000001', 'a0000000-0000-0000-0000-00000000000a', 'aa000000-0000-0000-0000-000000000001',
        '0001', 'check_in', 'fingerprint', '2026-11-18 07:58+01')
ON CONFLICT (id) DO NOTHING;
SELECT pg_temp.expect((SELECT count(*) FROM attendance_events) = 1, 'T08 resynchronisation sans doublon (idempotence)');
-- rapprochement de l'agent autorisé une fois
UPDATE attendance_events SET employee_id = 'a6000000-0000-0000-0000-000000000001', validation_status = 'valid'
 WHERE id = 'ad000000-0000-0000-0000-000000000001';
SELECT pg_temp.expect((SELECT employee_id FROM attendance_events) = 'a6000000-0000-0000-0000-000000000001', 'T05 pointage identifié');
SELECT pg_temp.expect_error($$UPDATE attendance_events SET occurred_at = occurred_at - interval '1 hour'$$,
    'ne peut pas être modifié', 'RG006 pointage brut non modifiable');
SELECT pg_temp.expect_error($$DELETE FROM attendance_events$$, 'ne peut pas être supprimé', 'RG006 pointage brut non supprimable');
SELECT pg_temp.expect_error($$
    INSERT INTO attendance_events (id, organization_id, employee_id, event_type, capture_method, occurred_at, entered_by)
    VALUES (gen_random_uuid(), 'a0000000-0000-0000-0000-00000000000a', 'a6000000-0000-0000-0000-000000000001',
            'check_out', 'manual', now(), 'a1000000-0000-0000-0000-000000000001')$$,
    'check constraint', 'T06 saisie manuelle sans justification refusée');
INSERT INTO attendance_events (id, organization_id, employee_id, event_type, capture_method, occurred_at, entered_by, justification)
VALUES (gen_random_uuid(), 'a0000000-0000-0000-0000-00000000000a', 'a6000000-0000-0000-0000-000000000001',
        'check_out', 'manual', '2026-11-18 16:05+01', 'a1000000-0000-0000-0000-000000000001', 'Panne du terminal');
SELECT pg_temp.expect((SELECT count(*) FROM attendance_events WHERE capture_method = 'manual') = 1, 'T06 saisie manuelle justifiée enregistrée');
SELECT pg_temp.expect_error($$
    INSERT INTO attendance_adjustments (organization_id, employee_id, attendance_event_id, work_date, adjustment_type,
        corrected_occurred_at, reason, status, requested_by, decided_by, decided_at)
    VALUES ('a0000000-0000-0000-0000-00000000000a', 'a6000000-0000-0000-0000-000000000001', 'ad000000-0000-0000-0000-000000000001',
        '2026-11-18', 'change_time', '2026-11-18 07:30+01', 'Erreur horloge', 'approved',
        'a1000000-0000-0000-0000-000000000001', 'a1000000-0000-0000-0000-000000000001', now())$$,
    'check constraint', 'RG007 correction auto-validée par son demandeur refusée');

-- ================================================================ congés RG013
INSERT INTO leave_requests (id, organization_id, employee_id, leave_type_id, start_date, end_date, days_requested, status, decided_by, decided_at)
VALUES ('ae000000-0000-0000-0000-000000000001', 'a0000000-0000-0000-0000-00000000000a', 'a6000000-0000-0000-0000-000000000001',
        'ab000000-0000-0000-0000-000000000001', '2026-12-01', '2026-12-05', 5, 'approved', 'a1000000-0000-0000-0000-000000000002', now());
INSERT INTO leave_balance_movements (organization_id, employee_id, leave_type_id, leave_year, movement_type, days, effective_date, leave_request_id) VALUES
 ('a0000000-0000-0000-0000-00000000000a', 'a6000000-0000-0000-0000-000000000001', 'ab000000-0000-0000-0000-000000000001', 2026, 'grant', 10, '2026-01-01', NULL),
 ('a0000000-0000-0000-0000-00000000000a', 'a6000000-0000-0000-0000-000000000001', 'ab000000-0000-0000-0000-000000000001', 2026, 'consumption', -5, '2026-12-01', 'ae000000-0000-0000-0000-000000000001');
SELECT pg_temp.expect((SELECT balance_days FROM leave_balances) = 5, 'RG013 solde calculé à partir des mouvements');
SELECT pg_temp.expect_error($$
    INSERT INTO leave_requests (organization_id, employee_id, leave_type_id, start_date, end_date, days_requested, status)
    VALUES ('a0000000-0000-0000-0000-00000000000a', 'a6000000-0000-0000-0000-000000000001',
            'ab000000-0000-0000-0000-000000000001', '2026-12-04', '2026-12-08', 3, 'submitted')$$,
    'exclusion', 'T13 deux congés qui se chevauchent refusés');
SELECT pg_temp.expect_error($$UPDATE leave_balance_movements SET days = 20$$, 'permission denied|ajout seul', 'RG013 registre des congés non modifiable');

-- ================================================================ paie T09 / T10 / T11 / RG009 / RG011 / RG012
INSERT INTO payroll_rules (id, organization_id, payroll_component_id, version, calculation_method, parameters, valid_from, status, created_by, approved_by, approved_at)
VALUES ('af000000-0000-0000-0000-000000000001', 'a0000000-0000-0000-0000-00000000000a', 'a9000000-0000-0000-0000-000000000001', 1,
        'grid_lookup', '{}', '2026-01-01', 'active', 'a1000000-0000-0000-0000-000000000001', 'a1000000-0000-0000-0000-000000000002', now());
SELECT pg_temp.expect_error($$UPDATE payroll_rules SET parameters = '{"x":1}'$$, 'nouvelle version', 'RG011 règle validée non modifiable');

INSERT INTO payroll_runs (id, organization_id, payroll_period_id, run_type, prepared_by, currency)
VALUES ('b9000000-0000-0000-0000-000000000001', 'a0000000-0000-0000-0000-00000000000a', 'a8000000-0000-0000-0000-000000000001',
        'regular', 'a1000000-0000-0000-0000-000000000001', 'CDF');
INSERT INTO payroll_run_items (id, organization_id, payroll_run_id, payroll_period_id, run_type, employee_id, employment_contract_id,
                               currency, gross_amount, total_deductions, total_employee_contributions, total_taxes, net_amount)
VALUES ('b9100000-0000-0000-0000-000000000001', 'a0000000-0000-0000-0000-00000000000a', 'b9000000-0000-0000-0000-000000000001',
        'a8000000-0000-0000-0000-000000000001', 'regular', 'a6000000-0000-0000-0000-000000000001', 'a7000000-0000-0000-0000-000000000001',
        'CDF', 1000000, 50000, 35000, 100000, 815000);
SELECT pg_temp.expect_error($$
    UPDATE payroll_run_items SET net_amount = 900000 WHERE id = 'b9100000-0000-0000-0000-000000000001'$$,
    'check constraint', 'T09 net = brut - retenues - cotisations - impôts');
INSERT INTO payroll_calculations (organization_id, payroll_run_item_id, payroll_component_id, payroll_rule_id, calculation_sequence,
                                  component_code, component_type, label, amount, currency, rule_snapshot)
VALUES ('a0000000-0000-0000-0000-00000000000a', 'b9100000-0000-0000-0000-000000000001', 'a9000000-0000-0000-0000-000000000001',
        'af000000-0000-0000-0000-000000000001', 10, 'BASE', 'base_salary', '{"fr":"Salaire de base","en":"Base salary"}', 1000000, 'CDF',
        '{"version":1,"calculation_method":"grid_lookup"}');

-- RG012 : second passage de paie normale pour le même agent et la même période
INSERT INTO payroll_runs (id, organization_id, payroll_period_id, run_number, run_type, prepared_by, currency)
VALUES ('b9000000-0000-0000-0000-000000000002', 'a0000000-0000-0000-0000-00000000000a', 'a8000000-0000-0000-0000-000000000001',
        2, 'regular', 'a1000000-0000-0000-0000-000000000001', 'CDF');
SELECT pg_temp.expect_error($$
    INSERT INTO payroll_run_items (organization_id, payroll_run_id, payroll_period_id, run_type, employee_id, employment_contract_id,
                                   currency, gross_amount, net_amount)
    VALUES ('a0000000-0000-0000-0000-00000000000a', 'b9000000-0000-0000-0000-000000000002', 'a8000000-0000-0000-0000-000000000001',
            'regular', 'a6000000-0000-0000-0000-000000000001', 'a7000000-0000-0000-0000-000000000001', 'CDF', 1000000, 1000000)$$,
    'payroll_run_items_no_double_pay', 'RG012 double paiement d''une même période refusé');
SELECT pg_temp.expect_error($$
    INSERT INTO payroll_run_items (organization_id, payroll_run_id, payroll_period_id, run_type, employee_id, employment_contract_id,
                                   currency, gross_amount, net_amount)
    VALUES ('a0000000-0000-0000-0000-00000000000a', 'b9000000-0000-0000-0000-000000000002', 'a8000000-0000-0000-0000-000000000001',
            'simulation', 'a6000000-0000-0000-0000-000000000001', 'a7000000-0000-0000-0000-000000000001', 'CDF', 1, 1)$$,
    'foreign key', 'RG012 type d''exécution falsifié sur une ligne de paie refusé');

-- T10 : le préparateur ne peut pas valider sa propre paie
SELECT pg_temp.expect_error($$
    UPDATE payroll_runs SET status = 'approved', approved_by = prepared_by, approved_at = now()
    WHERE id = 'b9000000-0000-0000-0000-000000000001'$$,
    'check constraint', 'T10 séparation préparateur / valideur');
SELECT pg_temp.expect_error($$
    UPDATE payroll_runs SET status = 'closed', closed_at = now(), parameters_snapshot = '{}'
    WHERE id = 'b9000000-0000-0000-0000-000000000001'$$,
    'check constraint|sans validation', 'RG008 clôture sans validation refusée');
UPDATE payroll_runs SET status = 'approved', approved_by = 'a1000000-0000-0000-0000-000000000002', approved_at = now()
 WHERE id = 'b9000000-0000-0000-0000-000000000001';
SELECT pg_temp.expect_error($$UPDATE payroll_run_items SET status = 'validated'$$, 'verrouillé', 'RG009 résultat approuvé verrouillé');
SELECT pg_temp.expect_error($$DELETE FROM payroll_calculations$$, 'verrouillé', 'RG009 détail de calcul approuvé verrouillé');

-- RG016 : le serveur Edge n'a synchronisé que jusqu'au 20/11 -> clôture refusée
SELECT pg_temp.expect_error($$
    UPDATE payroll_runs SET status = 'closed', closed_by = 'a1000000-0000-0000-0000-000000000002', closed_at = now(),
           parameters_snapshot = '{"rules":["af000000-0000-0000-0000-000000000001"]}'
    WHERE id = 'b9000000-0000-0000-0000-000000000001'$$,
    'non synchronisés.*EDGE-KIN', 'RG016 clôture refusée tant que l''Edge n''est pas synchronisé');
INSERT INTO payroll_sync_waivers (organization_id, payroll_period_id, edge_node_id, reason, approved_by)
VALUES ('a0000000-0000-0000-0000-00000000000a', 'a8000000-0000-0000-0000-000000000001', 'aa000000-0000-0000-0000-000000000001',
        'Site inaccessible, pointages saisis manuellement', 'a1000000-0000-0000-0000-000000000002');
UPDATE payroll_runs SET status = 'closed', closed_by = 'a1000000-0000-0000-0000-000000000002', closed_at = now(),
       parameters_snapshot = '{"rules":["af000000-0000-0000-0000-000000000001"]}'
 WHERE id = 'b9000000-0000-0000-0000-000000000001';
SELECT pg_temp.expect((SELECT status FROM payroll_runs WHERE id = 'b9000000-0000-0000-0000-000000000001') = 'closed',
                      'T11 clôture après validation et dérogation justifiée');
SELECT pg_temp.expect_error($$UPDATE payroll_runs SET notes = 'x' WHERE id = 'b9000000-0000-0000-0000-000000000001'$$,
    'clôturée', 'T11 paie clôturée non modifiable');

-- T12 : bulletin bilingue
INSERT INTO payslips (organization_id, payroll_run_item_id, payslip_number, language) VALUES
 ('a0000000-0000-0000-0000-00000000000a', 'b9100000-0000-0000-0000-000000000001', 'BP-2026-11-0001', 'fr'),
 ('a0000000-0000-0000-0000-00000000000a', 'b9100000-0000-0000-0000-000000000001', 'BP-2026-11-0001', 'en');
SELECT pg_temp.expect((SELECT count(*) FROM payslips) = 2, 'T12 bulletin généré en français et en anglais');

-- correction d'une paie clôturée = régularisation ultérieure
SELECT pg_temp.expect_error($$
    INSERT INTO payroll_adjustments (organization_id, employee_id, payroll_component_id, origin_run_item_id, target_period_id,
        adjustment_type, amount, currency, reason, status, requested_by, approved_by)
    VALUES ('a0000000-0000-0000-0000-00000000000a', 'a6000000-0000-0000-0000-000000000001', 'a9000000-0000-0000-0000-000000000001',
        'b9100000-0000-0000-0000-000000000001', 'a8000000-0000-0000-0000-000000000001', 'arrears', 20000, 'CDF',
        'Rappel d''échelon', 'approved', 'a1000000-0000-0000-0000-000000000001', 'a1000000-0000-0000-0000-000000000001')$$,
    'check constraint', '§4.2.E régularisation auto-approuvée refusée');

-- ================================================================ T15 audit
SELECT pg_temp.expect((SELECT count(*) FROM audit_logs WHERE entity_type = 'payroll_runs' AND action = 'update') >= 2,
                      'T15 opérations sensibles retrouvables dans l''audit');
SELECT pg_temp.expect((SELECT count(*) FROM audit_logs WHERE user_id = 'a1000000-0000-0000-0000-000000000001') > 0,
                      'T15 auteur de l''opération enregistré');
SELECT pg_temp.expect_error($$DELETE FROM audit_logs$$, 'permission denied|ajout seul', 'T15 journal d''audit non effaçable');

-- ================================================================ amorçage
RESET app.organization_ids;
SELECT pg_temp.expect((SELECT count(*) FROM employees) = 0, 'RG014 sans contexte d''institution, aucune donnée visible');
SELECT pg_temp.expect((SELECT organization_ids FROM app_find_user_for_login('VALID@insp.test'))
                      = '{a0000000-0000-0000-0000-00000000000a}', 'Connexion : compte et institutions retrouvés avant contexte');
SELECT pg_temp.expect(app_find_person_by_identity('national_id', 'Y456') = 'c0000000-0000-0000-0000-000000000002',
                      'Détection de doublon d''identité inter-institutions');

RESET ROLE;
\echo 'Tous les scénarios sont passés.'
