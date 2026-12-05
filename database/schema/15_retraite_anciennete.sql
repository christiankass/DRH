-- =============================================================================
-- 15 - Retraite : âge limite OU durée de carrière (loi n° 16/013 du 15 juillet 2016, art. 80)
-- L'agent de carrière est mis à la retraite d'office à 65 ans ou après 35 ans de carrière, au
-- premier des deux termes atteint. Les deux seuils restent des paramètres de l'institution
-- (retirement.age_limit, retirement.max_service_years) ; la durée de carrière est comptée à
-- partir de la date d'engagement (employees.hire_date).
-- =============================================================================

CREATE OR REPLACE VIEW v_retirement_forecast WITH (security_invoker = true) AS
SELECT d.organization_id, d.employee_id, d.employee_number, d.last_name, d.first_name, d.birth_date,
       (a.value #>> '{}')::int AS retirement_age_limit,
       LEAST(d.birth_date + make_interval(years => (a.value #>> '{}')::int),
             d.hire_date + make_interval(years => (y.value #>> '{}')::int))::date AS projected_retirement_date,
       d.hire_date,
       (y.value #>> '{}')::int AS max_service_years,
       CASE WHEN (d.hire_date + make_interval(years => (y.value #>> '{}')::int))::date
                 < COALESCE((d.birth_date + make_interval(years => (a.value #>> '{}')::int))::date, 'infinity'::date)
            THEN 'length_of_service' ELSE 'age' END AS retirement_basis
FROM v_employee_directory d
LEFT JOIN LATERAL (
    SELECT os.value FROM organization_settings os
    WHERE os.organization_id = d.organization_id AND os.key = 'retirement.age_limit'
      AND os.valid_from <= CURRENT_DATE AND (os.valid_to IS NULL OR os.valid_to >= CURRENT_DATE)
    ORDER BY os.valid_from DESC LIMIT 1) a ON true
LEFT JOIN LATERAL (
    SELECT os.value FROM organization_settings os
    WHERE os.organization_id = d.organization_id AND os.key = 'retirement.max_service_years'
      AND os.valid_from <= CURRENT_DATE AND (os.valid_to IS NULL OR os.valid_to >= CURRENT_DATE)
    ORDER BY os.valid_from DESC LIMIT 1) y ON true
WHERE d.lifecycle_status IN ('active', 'suspended')
  AND ((a.value IS NOT NULL AND d.birth_date IS NOT NULL) OR (y.value IS NOT NULL AND d.hire_date IS NOT NULL));
COMMENT ON VIEW v_retirement_forecast IS 'Départs à la retraite prévisionnels : premier terme atteint entre l''âge limite (retirement.age_limit) et la durée de carrière maximale depuis l''engagement (retirement.max_service_years), loi 16/013 art. 80 ; vide tant qu''aucun des deux paramètres n''est saisi.';
