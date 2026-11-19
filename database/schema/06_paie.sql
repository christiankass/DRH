-- =============================================================================
-- 06 - Paie intégrée et avantages (M09, M10)
-- Principes du moteur :
--   * Rubriques (payroll_components) = QUOI ; règles versionnées (payroll_rules) = COMMENT.
--     Aucune règle officielle (barème fiscal, cotisations) n'est pré-remplie (D-PAIE-1..4).
--   * Chaque ligne de calcul référence la version exacte de la règle utilisée et en garde
--     une copie (rule_snapshot) : un bulletin historique est toujours reproductible (RG011, RG018).
--   * Cycle d'une exécution : draft -> calculated -> under_review -> approved -> closed.
--     Une exécution approuvée/clôturée est verrouillée (RG009) ; toute erreur se corrige
--     par une régularisation sur une période ultérieure.
--   * Préparateur et valideur distincts (RG008, T10) ; double paiement interdit (RG012).
--   * Clôture impossible si des serveurs Edge attendus ne sont pas synchronisés au-delà
--     de la fin de période, sauf dérogation justifiée (RG016, §4.4).
-- =============================================================================

CREATE TABLE salary_grids (
    id              uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id uuid NOT NULL REFERENCES organizations (id),
    code            varchar(30)  NOT NULL,
    name            i18n_text    NOT NULL,
    currency        currency_code NOT NULL REFERENCES currencies (code),
    legal_reference varchar(255),
    valid_from      date         NOT NULL,
    valid_to        date,
    status          varchar(20)  NOT NULL DEFAULT 'draft' CHECK (status IN ('draft', 'active', 'retired')),
    approved_by     uuid REFERENCES users (id),
    approved_at     timestamptz,
    created_at      timestamptz  NOT NULL DEFAULT now(),
    updated_at      timestamptz  NOT NULL DEFAULT now(),
    UNIQUE (organization_id, id),
    UNIQUE (organization_id, code, valid_from),
    CHECK (valid_to IS NULL OR valid_to >= valid_from),
    CHECK (status <> 'active' OR approved_by IS NOT NULL)
);
SELECT doc('salary_grids', 'Grilles salariales versionnées dans le temps (à fournir par l''institution ; aucune valeur officielle pré-remplie).', '{
  "legal_reference": "Texte de référence (décret, arrêté, décision interne).",
  "valid_from": "Date d''entrée en vigueur de la grille.",
  "status": "Une grille active doit avoir été approuvée."}');

CREATE TABLE salary_scales (
    id              uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id uuid NOT NULL REFERENCES organizations (id),
    salary_grid_id  uuid NOT NULL,
    job_grade_id    uuid NOT NULL,
    step            smallint     NOT NULL DEFAULT 1 CHECK (step > 0),
    base_amount     money_amount NOT NULL CHECK (base_amount >= 0),
    UNIQUE (organization_id, id),
    UNIQUE (salary_grid_id, job_grade_id, step),
    FOREIGN KEY (organization_id, salary_grid_id) REFERENCES salary_grids (organization_id, id) ON DELETE CASCADE,
    FOREIGN KEY (organization_id, job_grade_id)   REFERENCES job_grades (organization_id, id)
);
SELECT doc('salary_scales', 'Barème : montant de base par grade et échelon dans une grille.', '{
  "step": "Échelon.",
  "base_amount": "Salaire de base mensuel dans la devise de la grille."}');

CREATE TABLE payroll_components (
    id                  uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id     uuid NOT NULL REFERENCES organizations (id),
    code                varchar(30)  NOT NULL,
    name                i18n_text    NOT NULL,
    component_type      varchar(30)  NOT NULL
        CHECK (component_type IN ('base_salary', 'bonus', 'allowance', 'benefit_in_kind', 'deduction',
                                  'employee_contribution', 'employer_contribution', 'tax', 'advance_recovery',
                                  'informational')),
    is_taxable          boolean      NOT NULL DEFAULT false,
    is_contributory     boolean      NOT NULL DEFAULT false,
    is_recurring        boolean      NOT NULL DEFAULT true,
    affects_net         boolean      NOT NULL DEFAULT true,
    display_order       smallint     NOT NULL DEFAULT 0,
    payslip_section     varchar(20)  NOT NULL DEFAULT 'earnings'
        CHECK (payslip_section IN ('earnings', 'deductions', 'employer', 'info')),
    accounting_code     varchar(30),
    is_active           boolean      NOT NULL DEFAULT true,
    created_at          timestamptz  NOT NULL DEFAULT now(),
    updated_at          timestamptz  NOT NULL DEFAULT now(),
    UNIQUE (organization_id, id),
    UNIQUE (organization_id, code),
    CHECK (component_type NOT IN ('employer_contribution', 'informational') OR NOT affects_net)
);
SELECT doc('payroll_components', 'Rubriques de paie : salaire de base, primes (fonction, responsabilité, rendement), indemnités (transport, logement), avantages, retenues, cotisations, impôts. Libellés bilingues repris sur les bulletins.', '{
  "component_type": "Catégorie fonctionnelle (détermine le sens dans la formule brut/net).",
  "is_taxable": "Entre dans l''assiette imposable.",
  "is_contributory": "Entre dans l''assiette des cotisations.",
  "is_recurring": "Rubrique mensuelle récurrente (sinon exceptionnelle).",
  "affects_net": "Impacte le net à payer (faux pour les charges patronales et rubriques informatives).",
  "payslip_section": "Section d''affichage sur le bulletin.",
  "accounting_code": "Imputation comptable/budgétaire pour les exports."}');

CREATE TABLE payroll_rules (
    id                      uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id         uuid NOT NULL REFERENCES organizations (id),
    payroll_component_id    uuid NOT NULL,
    version                 integer      NOT NULL CHECK (version > 0),
    calculation_method      varchar(20)  NOT NULL
        CHECK (calculation_method IN ('fixed_amount', 'percentage', 'grid_lookup', 'bracket_scale',
                                      'per_unit', 'formula', 'manual_input')),
    parameters              jsonb        NOT NULL DEFAULT '{}'::jsonb,
    conditions              jsonb        NOT NULL DEFAULT '{}'::jsonb,
    base_component_codes    text[],
    calculation_sequence    smallint     NOT NULL DEFAULT 100,
    rounding_mode           varchar(20)  NOT NULL DEFAULT 'half_up'
        CHECK (rounding_mode IN ('half_up', 'half_even', 'up', 'down')),
    valid_from              date         NOT NULL,
    valid_to                date,
    legal_reference         varchar(255),
    status                  varchar(20)  NOT NULL DEFAULT 'draft'
        CHECK (status IN ('draft', 'active', 'retired')),
    created_by              uuid REFERENCES users (id),
    approved_by             uuid REFERENCES users (id),
    approved_at             timestamptz,
    created_at              timestamptz  NOT NULL DEFAULT now(),
    UNIQUE (organization_id, id),
    UNIQUE (payroll_component_id, version),
    FOREIGN KEY (organization_id, payroll_component_id) REFERENCES payroll_components (organization_id, id),
    CHECK (valid_to IS NULL OR valid_to >= valid_from),
    CHECK (status = 'draft' OR (approved_by IS NOT NULL AND approved_by IS DISTINCT FROM created_by)),
    -- une seule version active d'une règle à une date donnée pour un même jeu de conditions
    EXCLUDE USING gist (payroll_component_id WITH =, (md5(conditions::text)) WITH =, daterange(valid_from, valid_to, '[]') WITH &&)
        WHERE (status = 'active')
);
SELECT doc('payroll_rules', 'Règles de calcul VERSIONNÉES par rubrique et période d''application (RG011). Une version active n''est jamais modifiée : on crée une nouvelle version.', '{
  "version": "Numéro de version de la règle pour la rubrique.",
  "calculation_method": "fixed_amount (montant fixe), percentage (taux x assiette), grid_lookup (barème grade/échelon), bracket_scale (barème par tranches, ex. impôt), per_unit (par jour/heure/garde), formula (expression évaluée par le moteur), manual_input (saisie).",
  "parameters": "Paramètres de la méthode : montant, taux, tranches [{from,to,rate}], plafonds, planchers, expression...",
  "conditions": "Conditions d''application : types de contrat, catégories, grades, sites... ({} = tous les agents).",
  "base_component_codes": "Rubriques composant l''assiette (pour percentage/bracket_scale).",
  "calculation_sequence": "Ordre de calcul (les assiettes avant les rubriques qui en dépendent).",
  "legal_reference": "Texte justifiant la règle.",
  "approved_by": "Valideur de la règle, distinct de son auteur."}');

CREATE OR REPLACE FUNCTION payroll_rules_immutable() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP = 'DELETE' AND OLD.status <> 'draft' THEN
        RAISE EXCEPTION 'Une règle de paie validée ne peut pas être supprimée';
    END IF;
    IF TG_OP = 'UPDATE' AND OLD.status <> 'draft' THEN
        -- seule évolution permise : clôturer la validité / retirer la règle
        IF (NEW.calculation_method, NEW.parameters, NEW.conditions, NEW.base_component_codes,
            NEW.calculation_sequence, NEW.rounding_mode, NEW.valid_from, NEW.version, NEW.payroll_component_id)
           IS DISTINCT FROM
           (OLD.calculation_method, OLD.parameters, OLD.conditions, OLD.base_component_codes,
            OLD.calculation_sequence, OLD.rounding_mode, OLD.valid_from, OLD.version, OLD.payroll_component_id)
        THEN
            RAISE EXCEPTION 'Règle de paie validée : créer une nouvelle version au lieu de la modifier (RG011)';
        END IF;
    END IF;
    RETURN COALESCE(NEW, OLD);
END $$;
CREATE TRIGGER payroll_rules_immutable BEFORE UPDATE OR DELETE ON payroll_rules
    FOR EACH ROW EXECUTE FUNCTION payroll_rules_immutable();

CREATE TABLE employee_compensations (
    id                      uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id         uuid NOT NULL REFERENCES organizations (id),
    employee_id             uuid NOT NULL,
    employment_contract_id  uuid,
    payroll_component_id    uuid NOT NULL,
    amount                  money_amount,
    rate                    numeric(9, 6),
    quantity                numeric(10, 2),
    currency                currency_code REFERENCES currencies (code),
    start_date              date         NOT NULL,
    end_date                date,
    source                  varchar(20)  NOT NULL DEFAULT 'decision'
        CHECK (source IN ('contract', 'decision', 'grid', 'mission', 'manual', 'import')),
    decision_reference      varchar(100),
    status                  varchar(20)  NOT NULL DEFAULT 'pending'
        CHECK (status IN ('pending', 'active', 'ended', 'cancelled')),
    created_by              uuid REFERENCES users (id),
    approved_by             uuid REFERENCES users (id),
    approved_at             timestamptz,
    created_at              timestamptz  NOT NULL DEFAULT now(),
    updated_at              timestamptz  NOT NULL DEFAULT now(),
    UNIQUE (organization_id, id),
    FOREIGN KEY (organization_id, employee_id)            REFERENCES employees (organization_id, id),
    FOREIGN KEY (organization_id, employment_contract_id) REFERENCES employment_contracts (organization_id, id),
    FOREIGN KEY (organization_id, payroll_component_id)   REFERENCES payroll_components (organization_id, id),
    CHECK (end_date IS NULL OR end_date >= start_date),
    CHECK (amount IS NOT NULL OR rate IS NOT NULL OR quantity IS NOT NULL),
    CHECK (status <> 'active' OR (approved_by IS NOT NULL AND approved_by IS DISTINCT FROM created_by)),
    EXCLUDE USING gist (employee_id WITH =, payroll_component_id WITH =, daterange(start_date, end_date, '[]') WITH &&)
        WHERE (status IN ('pending', 'active'))
);
SELECT doc('employee_compensations', 'Éléments de rémunération individuels (primes, indemnités, retenues récurrentes) attribués à un agent sur une période. Historisés (RG010).', '{
  "employment_contract_id": "Relation d''emploi concernée.",
  "amount": "Montant fixe individuel (si la règle l''exige).",
  "rate": "Taux individuel.",
  "quantity": "Quantité (jours, heures, gardes).",
  "source": "Origine : contrat, décision, grille, mission, saisie, import.",
  "approved_by": "Valideur distinct de l''auteur."}');

CREATE TABLE employee_payment_methods (
    id                      uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id         uuid NOT NULL REFERENCES organizations (id),
    employee_id             uuid NOT NULL,
    method                  varchar(20) NOT NULL CHECK (method IN ('bank_transfer', 'mobile_money', 'cash', 'cheque')),
    provider_name           varchar(100),
    account_holder_name     varchar(150),
    account_number_encrypted text,
    account_number_last4    varchar(4),
    currency                currency_code REFERENCES currencies (code),
    is_default              boolean     NOT NULL DEFAULT true,
    valid_from              date        NOT NULL DEFAULT CURRENT_DATE,
    valid_to                date,
    verified_by             uuid REFERENCES users (id),
    verified_at             timestamptz,
    created_at              timestamptz NOT NULL DEFAULT now(),
    updated_at              timestamptz NOT NULL DEFAULT now(),
    UNIQUE (organization_id, id),
    FOREIGN KEY (organization_id, employee_id) REFERENCES employees (organization_id, id),
    CHECK (method IN ('cash', 'cheque') OR account_number_encrypted IS NOT NULL)
);
CREATE UNIQUE INDEX employee_payment_methods_default_uq ON employee_payment_methods (employee_id)
    WHERE is_default AND valid_to IS NULL;
SELECT doc('employee_payment_methods', 'Modes de paiement de l''agent (banque, mobile money...). Numéro de compte chiffré par l''application ; seuls les 4 derniers chiffres sont lisibles.', '{
  "account_number_encrypted": "Numéro de compte/téléphone chiffré (clé applicative).",
  "account_number_last4": "4 derniers caractères pour affichage.",
  "verified_by": "Contrôle des coordonnées bancaires (anti-fraude)."}');

CREATE TABLE payroll_periods (
    id              uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id uuid NOT NULL REFERENCES organizations (id),
    code            varchar(20)  NOT NULL,
    frequency       varchar(20)  NOT NULL DEFAULT 'monthly' CHECK (frequency IN ('monthly', 'off_cycle')),
    period_start    date         NOT NULL,
    period_end      date         NOT NULL,
    payment_date    date,
    attendance_cutoff_date date,
    status          varchar(20)  NOT NULL DEFAULT 'open'
        CHECK (status IN ('open', 'locked', 'closed')),
    closed_by       uuid REFERENCES users (id),
    closed_at       timestamptz,
    created_at      timestamptz  NOT NULL DEFAULT now(),
    updated_at      timestamptz  NOT NULL DEFAULT now(),
    UNIQUE (organization_id, id),
    UNIQUE (organization_id, code),
    CHECK (period_end >= period_start),
    CHECK ((status = 'closed') = (closed_at IS NOT NULL)),
    EXCLUDE USING gist (organization_id WITH =, daterange(period_start, period_end, '[]') WITH &&)
        WHERE (frequency = 'monthly')
);
SELECT doc('payroll_periods', 'Périodes de paie (ex. 2026-11). Ouverte -> verrouillée (plus de saisie de variables) -> clôturée.', '{
  "code": "Libellé court, ex. 2026-11.",
  "frequency": "monthly ou off_cycle (paie hors cycle : rappels, décomptes finaux).",
  "attendance_cutoff_date": "Date limite de prise en compte des présences.",
  "status": "open, locked, closed."}');

ALTER TABLE overtime_records
    ADD FOREIGN KEY (organization_id, payroll_period_id) REFERENCES payroll_periods (organization_id, id);
ALTER TABLE attendance_summaries
    ADD FOREIGN KEY (organization_id, locked_by_payroll_period_id) REFERENCES payroll_periods (organization_id, id);

CREATE TABLE payroll_runs (
    id                      uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id         uuid NOT NULL REFERENCES organizations (id),
    payroll_period_id       uuid NOT NULL,
    run_number              smallint     NOT NULL DEFAULT 1,
    run_type                varchar(20)  NOT NULL
        CHECK (run_type IN ('regular', 'supplementary', 'regularization', 'final_settlement', 'simulation')),
    scope                   jsonb        NOT NULL DEFAULT '{}'::jsonb,
    status                  varchar(20)  NOT NULL DEFAULT 'draft'
        CHECK (status IN ('draft', 'calculating', 'calculated', 'under_review', 'approved', 'closed', 'cancelled')),
    prepared_by             uuid NOT NULL REFERENCES users (id),
    calculated_at           timestamptz,
    approved_by             uuid REFERENCES users (id),
    approved_at             timestamptz,
    closed_by               uuid REFERENCES users (id),
    closed_at               timestamptz,
    parameters_snapshot     jsonb,
    inputs_checksum         char(64),
    employee_count          integer,
    total_gross             money_amount,
    total_net               money_amount,
    total_employer_cost     money_amount,
    currency                currency_code NOT NULL REFERENCES currencies (code),
    notes                   text,
    created_at              timestamptz  NOT NULL DEFAULT now(),
    updated_at              timestamptz  NOT NULL DEFAULT now(),
    UNIQUE (organization_id, id),
    UNIQUE (id, payroll_period_id, run_type),
    UNIQUE (payroll_period_id, run_number),
    FOREIGN KEY (organization_id, payroll_period_id) REFERENCES payroll_periods (organization_id, id),
    -- séparation préparateur / valideur (T10)
    CHECK (approved_by IS NULL OR approved_by <> prepared_by),
    CHECK (status NOT IN ('approved', 'closed') OR (approved_by IS NOT NULL AND approved_at IS NOT NULL)),
    CHECK (status <> 'closed' OR (closed_at IS NOT NULL AND parameters_snapshot IS NOT NULL)),
    CHECK (run_type <> 'simulation' OR status NOT IN ('approved', 'closed'))
);
SELECT doc('payroll_runs', 'Exécutions de paie d''une période : paie normale, complémentaire, régularisation, décompte final, simulation. Une exécution clôturée conserve l''instantané des paramètres utilisés (RG018).', '{
  "run_number": "Numéro d''ordre dans la période.",
  "run_type": "regular, supplementary, regularization, final_settlement, simulation (jamais approuvable).",
  "scope": "Population calculée (filtres : unités, sites, catégories ; {} = tous).",
  "status": "draft -> calculating -> calculated -> under_review -> approved -> closed ; cancelled.",
  "prepared_by": "Préparateur de la paie.",
  "approved_by": "Valideur final, obligatoirement différent du préparateur.",
  "parameters_snapshot": "Instantané JSON des grilles, règles, taux de change et paramètres utilisés (obligatoire à la clôture).",
  "inputs_checksum": "Empreinte des données d''entrée (contrôle d''intégrité / non-recalcul).",
  "total_employer_cost": "Coût total employeur (brut + charges patronales)."}');

CREATE TABLE payroll_run_items (
    id                          uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id             uuid NOT NULL REFERENCES organizations (id),
    payroll_run_id              uuid NOT NULL,
    payroll_period_id           uuid NOT NULL,
    run_type                    varchar(20) NOT NULL,
    employee_id                 uuid NOT NULL,
    employment_contract_id      uuid NOT NULL,
    currency                    currency_code NOT NULL REFERENCES currencies (code),
    gross_amount                money_amount NOT NULL DEFAULT 0,
    total_deductions            money_amount NOT NULL DEFAULT 0,
    total_employee_contributions money_amount NOT NULL DEFAULT 0,
    total_taxes                 money_amount NOT NULL DEFAULT 0,
    net_amount                  money_amount NOT NULL DEFAULT 0,
    total_employer_contributions money_amount NOT NULL DEFAULT 0,
    worked_days                 numeric(5, 2),
    previous_net_amount         money_amount,
    anomaly_flags               jsonb       NOT NULL DEFAULT '[]'::jsonb,
    status                      varchar(20) NOT NULL DEFAULT 'calculated'
        CHECK (status IN ('calculated', 'flagged', 'validated', 'excluded', 'cancelled')),
    created_at                  timestamptz NOT NULL DEFAULT now(),
    updated_at                  timestamptz NOT NULL DEFAULT now(),
    UNIQUE (organization_id, id),
    UNIQUE (payroll_run_id, employee_id, employment_contract_id),
    FOREIGN KEY (payroll_run_id, payroll_period_id, run_type) REFERENCES payroll_runs (id, payroll_period_id, run_type),
    FOREIGN KEY (organization_id, payroll_run_id)         REFERENCES payroll_runs (organization_id, id),
    FOREIGN KEY (organization_id, employee_id)            REFERENCES employees (organization_id, id),
    FOREIGN KEY (organization_id, employment_contract_id) REFERENCES employment_contracts (organization_id, id),
    -- Net à payer = Brut - Retenues - Cotisations salariales - Impôts (§4.2.C)
    CHECK (net_amount = gross_amount - total_deductions - total_employee_contributions - total_taxes)
);
-- RG012 : un agent n'est payé qu'une fois par période et par relation d'emploi en paie normale.
CREATE UNIQUE INDEX payroll_run_items_no_double_pay ON payroll_run_items
    (organization_id, payroll_period_id, employee_id, employment_contract_id)
    WHERE run_type = 'regular' AND status NOT IN ('cancelled', 'excluded');
SELECT doc('payroll_run_items', 'Résultat de paie par agent et par exécution (une ligne = un futur bulletin). Le net est contrôlé par la formule générale.', '{
  "payroll_period_id": "Copie contrôlée de la période de l''exécution (permet l''unicité RG012).",
  "run_type": "Copie contrôlée du type d''exécution.",
  "employment_contract_id": "Relation d''emploi payée.",
  "gross_amount": "Brut = base + primes + indemnités (+ avantages imposables selon règles).",
  "total_deductions": "Retenues (dont remboursements d''avances).",
  "total_employee_contributions": "Cotisations salariales.",
  "total_taxes": "Impôts et prélèvements.",
  "net_amount": "Net à payer (contrôlé par CHECK).",
  "total_employer_contributions": "Charges patronales (hors net).",
  "previous_net_amount": "Net de la période précédente (détection des variations anormales).",
  "anomaly_flags": "Anomalies détectées : variation > seuil, net négatif, absence de mode de paiement, doublon...",
  "status": "excluded = retiré de l''exécution (ex. dossier incomplet)."}');

CREATE TABLE payroll_calculations (
    id                      uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id         uuid NOT NULL REFERENCES organizations (id),
    payroll_run_item_id     uuid NOT NULL,
    payroll_component_id    uuid NOT NULL,
    payroll_rule_id         uuid,
    employee_compensation_id uuid,
    payroll_adjustment_id   uuid,       -- FK ajoutée après payroll_adjustments
    calculation_sequence    smallint     NOT NULL,
    component_code          varchar(30)  NOT NULL,
    component_type          varchar(30)  NOT NULL,
    label                   i18n_text    NOT NULL,
    base_amount             money_amount,
    rate                    numeric(9, 6),
    quantity                numeric(10, 2),
    amount                  money_amount NOT NULL,
    currency                currency_code NOT NULL REFERENCES currencies (code),
    original_amount         money_amount,
    original_currency       currency_code REFERENCES currencies (code),
    currency_rate_id        uuid,
    rule_snapshot           jsonb,
    details                 jsonb        NOT NULL DEFAULT '{}'::jsonb,
    UNIQUE (organization_id, id),
    FOREIGN KEY (organization_id, payroll_run_item_id)      REFERENCES payroll_run_items (organization_id, id) ON DELETE CASCADE,
    FOREIGN KEY (organization_id, payroll_component_id)     REFERENCES payroll_components (organization_id, id),
    FOREIGN KEY (organization_id, payroll_rule_id)          REFERENCES payroll_rules (organization_id, id),
    FOREIGN KEY (organization_id, employee_compensation_id) REFERENCES employee_compensations (organization_id, id),
    FOREIGN KEY (organization_id, currency_rate_id)         REFERENCES currency_rates (organization_id, id),
    CHECK (payroll_rule_id IS NULL OR rule_snapshot IS NOT NULL),
    CHECK ((original_currency IS NULL) OR (original_amount IS NOT NULL AND currency_rate_id IS NOT NULL))
);
CREATE INDEX payroll_calculations_item_idx ON payroll_calculations (payroll_run_item_id, calculation_sequence);
SELECT doc('payroll_calculations', 'Détail ligne à ligne du calcul (une ligne par rubrique) : assiette, taux, quantité, montant, version de règle utilisée et sa copie. Permet d''expliquer et de reproduire chaque bulletin.', '{
  "payroll_rule_id": "Version exacte de la règle appliquée (RG011).",
  "employee_compensation_id": "Élément individuel ayant alimenté la ligne.",
  "component_code": "Code de la rubrique au moment du calcul (figé).",
  "label": "Libellé bilingue figé, imprimé sur le bulletin.",
  "base_amount": "Assiette.",
  "amount": "Montant signé dans la devise de paie.",
  "original_amount": "Montant avant conversion de devise (ex. prime en USD payée en CDF).",
  "currency_rate_id": "Taux de change appliqué.",
  "rule_snapshot": "Copie de la règle (méthode, paramètres) au moment du calcul.",
  "details": "Trace du calcul (tranches appliquées, plafonds, arrondis)."}');

CREATE TABLE payroll_adjustments (
    id                      uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id         uuid NOT NULL REFERENCES organizations (id),
    employee_id             uuid NOT NULL,
    payroll_component_id    uuid NOT NULL,
    origin_run_item_id      uuid,
    target_period_id        uuid NOT NULL,
    applied_run_item_id     uuid,
    adjustment_type         varchar(20) NOT NULL
        CHECK (adjustment_type IN ('arrears', 'correction', 'recovery', 'exceptional_bonus', 'advance')),
    amount                  money_amount NOT NULL CHECK (amount <> 0),
    currency                currency_code NOT NULL REFERENCES currencies (code),
    installments            smallint     NOT NULL DEFAULT 1 CHECK (installments > 0),
    reason                  text         NOT NULL CHECK (reason <> ''),
    supporting_document_id  uuid,
    status                  varchar(20)  NOT NULL DEFAULT 'requested'
        CHECK (status IN ('requested', 'approved', 'rejected', 'applied', 'cancelled')),
    requested_by            uuid NOT NULL REFERENCES users (id),
    approved_by             uuid REFERENCES users (id),
    approved_at             timestamptz,
    created_at              timestamptz  NOT NULL DEFAULT now(),
    updated_at              timestamptz  NOT NULL DEFAULT now(),
    UNIQUE (organization_id, id),
    FOREIGN KEY (organization_id, employee_id)            REFERENCES employees (organization_id, id),
    FOREIGN KEY (organization_id, payroll_component_id)   REFERENCES payroll_components (organization_id, id),
    FOREIGN KEY (organization_id, origin_run_item_id)     REFERENCES payroll_run_items (organization_id, id),
    FOREIGN KEY (organization_id, target_period_id)       REFERENCES payroll_periods (organization_id, id),
    FOREIGN KEY (organization_id, applied_run_item_id)    REFERENCES payroll_run_items (organization_id, id),
    FOREIGN KEY (organization_id, supporting_document_id) REFERENCES documents (organization_id, id),
    CHECK (approved_by IS NULL OR approved_by <> requested_by),
    CHECK (status NOT IN ('approved', 'applied') OR approved_by IS NOT NULL),
    CHECK (status <> 'applied' OR applied_run_item_id IS NOT NULL)
);
SELECT doc('payroll_adjustments', 'Régularisations, rappels, avances et retenues exceptionnelles. Seul moyen de corriger une paie clôturée (§4.2.E) : la correction s''applique sur une période ultérieure, justifiée et approuvée.', '{
  "origin_run_item_id": "Bulletin erroné à l''origine de la régularisation.",
  "target_period_id": "Période sur laquelle la régularisation sera payée/retenue.",
  "applied_run_item_id": "Ligne de paie où elle a été effectivement appliquée.",
  "adjustment_type": "arrears (rappel), correction, recovery (trop-perçu), exceptional_bonus, advance (avance sur salaire).",
  "installments": "Nombre d''échéances de récupération (avances).",
  "approved_by": "Valideur distinct du demandeur."}');

ALTER TABLE payroll_calculations
    ADD FOREIGN KEY (organization_id, payroll_adjustment_id) REFERENCES payroll_adjustments (organization_id, id);

CREATE TABLE payroll_approvals (
    id                  uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id     uuid NOT NULL REFERENCES organizations (id),
    payroll_run_id      uuid NOT NULL,
    approval_level      smallint    NOT NULL CHECK (approval_level > 0),
    level_name          i18n_text   NOT NULL,
    approver_user_id    uuid NOT NULL REFERENCES users (id),
    decision            varchar(20) NOT NULL CHECK (decision IN ('approved', 'rejected', 'returned')),
    comment             text,
    totals_snapshot     jsonb,
    decided_at          timestamptz NOT NULL DEFAULT now(),
    UNIQUE (organization_id, id),
    FOREIGN KEY (organization_id, payroll_run_id) REFERENCES payroll_runs (organization_id, id),
    CHECK (decision = 'approved' OR COALESCE(comment, '') <> '')
);
CREATE TRIGGER payroll_approvals_append_only BEFORE UPDATE OR DELETE ON payroll_approvals
    FOR EACH ROW EXECUTE FUNCTION app_forbid_change();
SELECT doc('payroll_approvals', 'Validations successives d''une exécution (ex. 1 = contrôle RH, 2 = contrôle financier, 3 = autorité). Journal en ajout seul.', '{
  "approval_level": "Niveau de validation.",
  "level_name": "Libellé du niveau (bilingue).",
  "totals_snapshot": "Totaux vus par le valideur au moment de sa décision.",
  "comment": "Obligatoire en cas de rejet ou de renvoi."}');

CREATE TABLE payslips (
    id                  uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id     uuid NOT NULL REFERENCES organizations (id),
    payroll_run_item_id uuid NOT NULL,
    payslip_number      varchar(50) NOT NULL,
    language            locale_code NOT NULL REFERENCES languages (code),
    document_id         uuid,
    issued_at           timestamptz NOT NULL DEFAULT now(),
    is_published_to_employee boolean NOT NULL DEFAULT false,
    UNIQUE (organization_id, id),
    UNIQUE (organization_id, payslip_number, language),
    UNIQUE (payroll_run_item_id, language),
    FOREIGN KEY (organization_id, payroll_run_item_id) REFERENCES payroll_run_items (organization_id, id),
    FOREIGN KEY (organization_id, document_id)         REFERENCES documents (organization_id, id)
);
SELECT doc('payslips', 'Bulletins de paie générés (PDF stocké dans documents), dans la langue de l''agent ; une version FR et EN peut coexister pour un même numéro.', '{
  "payslip_number": "Numéro du bulletin (identique dans les deux langues).",
  "language": "Langue du bulletin.",
  "is_published_to_employee": "Visible dans le portail agent."}');

-- Verrouillage des résultats approuvés/clôturés (RG009).
CREATE OR REPLACE FUNCTION payroll_lock_guard() RETURNS trigger LANGUAGE plpgsql AS $$
DECLARE v_status text; v_run uuid;
BEGIN
    IF TG_TABLE_NAME = 'payroll_run_items' THEN
        v_run := COALESCE(OLD.payroll_run_id, NEW.payroll_run_id);
    ELSE -- payroll_calculations
        SELECT payroll_run_id INTO v_run FROM payroll_run_items
         WHERE id = COALESCE(OLD.payroll_run_item_id, NEW.payroll_run_item_id);
    END IF;
    SELECT status INTO v_status FROM payroll_runs WHERE id = v_run;
    IF v_status IN ('approved', 'closed') THEN
        RAISE EXCEPTION 'Paie % : résultat verrouillé, passer par une régularisation (RG009)', v_status
            USING ERRCODE = 'insufficient_privilege';
    END IF;
    RETURN COALESCE(NEW, OLD);
END $$;
CREATE TRIGGER payroll_run_items_lock BEFORE INSERT OR UPDATE OR DELETE ON payroll_run_items
    FOR EACH ROW EXECUTE FUNCTION payroll_lock_guard();
CREATE TRIGGER payroll_calculations_lock BEFORE INSERT OR UPDATE OR DELETE ON payroll_calculations
    FOR EACH ROW EXECUTE FUNCTION payroll_lock_guard();

-- ---------------------------------------------------------------- synchronisation et clôture
CREATE TABLE payroll_sync_waivers (
    id                  uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id     uuid NOT NULL REFERENCES organizations (id),
    payroll_period_id   uuid NOT NULL,
    edge_node_id        uuid NOT NULL,
    reason              text NOT NULL CHECK (reason <> ''),
    approved_by         uuid NOT NULL REFERENCES users (id),
    approved_at         timestamptz NOT NULL DEFAULT now(),
    UNIQUE (organization_id, id),
    UNIQUE (payroll_period_id, edge_node_id),
    FOREIGN KEY (organization_id, payroll_period_id) REFERENCES payroll_periods (organization_id, id),
    FOREIGN KEY (organization_id, edge_node_id)      REFERENCES edge_nodes (organization_id, id)
);
SELECT doc('payroll_sync_waivers', 'Dérogation justifiée permettant de clôturer une paie alors qu''un serveur Edge n''a pas transmis tous ses pointages de la période (panne, site inaccessible).');

CREATE OR REPLACE FUNCTION payroll_period_unsynced_nodes(p_period_id uuid)
RETURNS TABLE (edge_node_id uuid, code varchar, last_synced_until timestamptz)
LANGUAGE sql STABLE AS $$
    SELECT n.id, n.code, n.last_synced_until
    FROM payroll_periods p
    JOIN organizations o ON o.id = p.organization_id
    JOIN edge_nodes n ON n.organization_id = p.organization_id
    WHERE p.id = p_period_id
      AND n.status = 'active' AND n.expected_sync
      AND (n.last_synced_until IS NULL
           OR n.last_synced_until < ((p.period_end + 1)::timestamp AT TIME ZONE o.timezone))
      AND NOT EXISTS (SELECT 1 FROM payroll_sync_waivers w
                      WHERE w.payroll_period_id = p.id AND w.edge_node_id = n.id)
$$;
COMMENT ON FUNCTION payroll_period_unsynced_nodes(uuid) IS
    'Serveurs Edge actifs dont les pointages de la période ne sont pas entièrement synchronisés et sans dérogation.';

CREATE OR REPLACE FUNCTION payroll_runs_guard() RETURNS trigger LANGUAGE plpgsql AS $$
DECLARE v_nodes text;
BEGIN
    IF TG_OP = 'DELETE' THEN
        IF OLD.status IN ('approved', 'closed') THEN
            RAISE EXCEPTION 'Une paie approuvée ou clôturée ne peut pas être supprimée';
        END IF;
        RETURN OLD;
    END IF;
    IF OLD.status = 'closed' THEN
        RAISE EXCEPTION 'Paie clôturée : aucune modification possible (RG009)' USING ERRCODE = 'insufficient_privilege';
    END IF;
    IF OLD.status = 'approved' AND NEW.status NOT IN ('approved', 'closed') THEN
        RAISE EXCEPTION 'Une paie approuvée ne peut que être clôturée';
    END IF;
    IF NEW.status = 'closed' AND OLD.status <> 'closed' THEN
        IF OLD.status <> 'approved' THEN
            RAISE EXCEPTION 'Une paie ne peut être clôturée sans validation (RG008)';
        END IF;
        SELECT string_agg(code, ', ') INTO v_nodes FROM payroll_period_unsynced_nodes(NEW.payroll_period_id);
        IF v_nodes IS NOT NULL THEN
            RAISE EXCEPTION 'Clôture impossible : pointages non synchronisés pour les serveurs Edge % (RG016)', v_nodes;
        END IF;
    END IF;
    IF NEW.status = 'cancelled' AND OLD.status <> 'cancelled' THEN
        UPDATE payroll_run_items SET status = 'cancelled', updated_at = now()
         WHERE payroll_run_id = NEW.id AND status <> 'cancelled';
    END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER payroll_runs_guard BEFORE UPDATE OR DELETE ON payroll_runs
    FOR EACH ROW EXECUTE FUNCTION payroll_runs_guard();

-- ---------------------------------------------------------------- paiements
CREATE TABLE payment_batches (
    id                  uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id     uuid NOT NULL REFERENCES organizations (id),
    payroll_run_id      uuid NOT NULL,
    batch_number        varchar(50) NOT NULL,
    method              varchar(20) NOT NULL CHECK (method IN ('bank_transfer', 'mobile_money', 'cash', 'cheque')),
    provider_name       varchar(100),
    currency            currency_code NOT NULL REFERENCES currencies (code),
    total_amount        money_amount NOT NULL CHECK (total_amount >= 0),
    record_count        integer      NOT NULL CHECK (record_count >= 0),
    file_document_id    uuid,
    file_checksum       char(64),
    status              varchar(20)  NOT NULL DEFAULT 'prepared'
        CHECK (status IN ('prepared', 'approved', 'sent', 'confirmed', 'partially_failed', 'failed', 'cancelled')),
    prepared_by         uuid NOT NULL REFERENCES users (id),
    approved_by         uuid REFERENCES users (id),
    sent_at             timestamptz,
    confirmed_at        timestamptz,
    created_at          timestamptz  NOT NULL DEFAULT now(),
    updated_at          timestamptz  NOT NULL DEFAULT now(),
    UNIQUE (organization_id, id),
    UNIQUE (organization_id, batch_number),
    FOREIGN KEY (organization_id, payroll_run_id)   REFERENCES payroll_runs (organization_id, id),
    FOREIGN KEY (organization_id, file_document_id) REFERENCES documents (organization_id, id),
    CHECK (approved_by IS NULL OR approved_by <> prepared_by),
    CHECK (status IN ('prepared', 'cancelled') OR approved_by IS NOT NULL)
);
SELECT doc('payment_batches', 'Lots de paiement (ordre de virement, fichier banque/mobile money) issus d''une paie approuvée.', '{
  "file_document_id": "Fichier exporté vers la banque ou l''opérateur.",
  "file_checksum": "Empreinte du fichier transmis (preuve).",
  "approved_by": "Valideur distinct du préparateur."}');

CREATE TABLE payment_records (
    id                          uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id             uuid NOT NULL REFERENCES organizations (id),
    payment_batch_id            uuid NOT NULL,
    payroll_run_item_id         uuid NOT NULL,
    employee_payment_method_id  uuid,
    amount                      money_amount NOT NULL CHECK (amount > 0),
    currency                    currency_code NOT NULL REFERENCES currencies (code),
    status                      varchar(20) NOT NULL DEFAULT 'pending'
        CHECK (status IN ('pending', 'paid', 'failed', 'returned', 'cancelled')),
    external_reference          varchar(100),
    failure_reason              text,
    paid_at                     timestamptz,
    created_at                  timestamptz NOT NULL DEFAULT now(),
    updated_at                  timestamptz NOT NULL DEFAULT now(),
    UNIQUE (organization_id, id),
    FOREIGN KEY (organization_id, payment_batch_id)           REFERENCES payment_batches (organization_id, id),
    FOREIGN KEY (organization_id, payroll_run_item_id)        REFERENCES payroll_run_items (organization_id, id),
    FOREIGN KEY (organization_id, employee_payment_method_id) REFERENCES employee_payment_methods (organization_id, id),
    CHECK (status <> 'paid' OR paid_at IS NOT NULL)
);
-- Contrôle des doublons de paiement : une ligne de paie n'est payée qu'une fois.
CREATE UNIQUE INDEX payment_records_no_double_payment ON payment_records (payroll_run_item_id)
    WHERE status IN ('pending', 'paid');
SELECT doc('payment_records', 'Paiement individuel d''une ligne de paie et son résultat (retour banque/opérateur). Un seul paiement actif par ligne de paie.', '{
  "external_reference": "Référence de transaction de la banque ou de l''opérateur.",
  "status": "pending, paid, failed, returned (rejeté après paiement), cancelled."}');
