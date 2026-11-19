-- =============================================================================
-- 04 - Temps de travail, pointage hybride et synchronisation Cloud-Edge (M07, M18)
-- Principes :
--   * Un pointage brut (attendance_events) n'est jamais modifié ni supprimé (RG006).
--   * Les corrections sont des lignes séparées, justifiées et autorisées (RG007).
--   * L'identifiant d'un événement est généré à la source (serveur Edge / terminal) :
--     un renvoi du même événement est absorbé par INSERT ... ON CONFLICT (id) DO NOTHING
--     (synchronisation idempotente).
--   * Aucun gabarit biométrique n'est stocké : le terminal vérifie l'empreinte/le visage
--     et ne transmet que l'identifiant externe de l'agent et l'horodatage (§7.3).
-- =============================================================================

CREATE TABLE work_schedules (
    id              uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id uuid NOT NULL REFERENCES organizations (id),
    code            varchar(30) NOT NULL,
    name            i18n_text   NOT NULL,
    schedule_type   varchar(20) NOT NULL
        CHECK (schedule_type IN ('standard', 'night', 'guard', 'on_call', 'rotation', 'exceptional')),
    weekly_pattern  jsonb       NOT NULL DEFAULT '{}'::jsonb,
    rotation_cycle_days smallint CHECK (rotation_cycle_days > 0),
    late_tolerance_minutes smallint CHECK (late_tolerance_minutes >= 0),
    valid_from      date        NOT NULL DEFAULT CURRENT_DATE,
    valid_to        date,
    is_active       boolean     NOT NULL DEFAULT true,
    created_at      timestamptz NOT NULL DEFAULT now(),
    updated_at      timestamptz NOT NULL DEFAULT now(),
    UNIQUE (organization_id, id),
    UNIQUE (organization_id, code)
);
SELECT doc('work_schedules', 'Régimes horaires : journée normale, travail de nuit, gardes 12 h / 24 h, permanences, rotations, mobilisation exceptionnelle. Les durées et tolérances sont fixées par chaque institution.', '{
  "schedule_type": "standard, night, guard, on_call (permanence), rotation, exceptional (mobilisation).",
  "weekly_pattern": "Modèle hebdomadaire : jours travaillés et poste par jour, ex. {\"mon\": \"JOUR\", \"sat\": null}.",
  "rotation_cycle_days": "Longueur du cycle pour les rotations.",
  "late_tolerance_minutes": "Tolérance de retard ; NULL = paramètre de l''institution."}');

CREATE TABLE work_shifts (
    id                  uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id     uuid NOT NULL REFERENCES organizations (id),
    work_schedule_id    uuid NOT NULL,
    code                varchar(30) NOT NULL,
    name                i18n_text   NOT NULL,
    start_time          time        NOT NULL,
    end_time            time        NOT NULL,
    crosses_midnight    boolean     NOT NULL DEFAULT false,
    duration_minutes    integer     NOT NULL CHECK (duration_minutes > 0 AND duration_minutes <= 1440),
    break_minutes       integer     NOT NULL DEFAULT 0 CHECK (break_minutes >= 0),
    is_guard            boolean     NOT NULL DEFAULT false,
    UNIQUE (organization_id, id),
    UNIQUE (work_schedule_id, code),
    FOREIGN KEY (organization_id, work_schedule_id) REFERENCES work_schedules (organization_id, id) ON DELETE CASCADE,
    CHECK (crosses_midnight OR end_time > start_time OR duration_minutes = 1440)
);
SELECT doc('work_shifts', 'Postes (vacations) d''un régime : ex. JOUR 08:00-16:00, NUIT 20:00-08:00, GARDE24.', '{
  "crosses_midnight": "Le poste se termine le lendemain.",
  "duration_minutes": "Durée théorique (1440 = garde de 24 h).",
  "is_guard": "Poste de garde (règles de rémunération spécifiques possibles)."}');

CREATE TABLE employee_schedules (
    id                  uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id     uuid NOT NULL REFERENCES organizations (id),
    employee_id         uuid NOT NULL,
    work_schedule_id    uuid NOT NULL,
    start_date          date NOT NULL,
    end_date            date,
    UNIQUE (organization_id, id),
    FOREIGN KEY (organization_id, employee_id)      REFERENCES employees (organization_id, id),
    FOREIGN KEY (organization_id, work_schedule_id) REFERENCES work_schedules (organization_id, id),
    CHECK (end_date IS NULL OR end_date >= start_date),
    EXCLUDE USING gist (employee_id WITH =, daterange(start_date, end_date, '[]') WITH &&)
);
SELECT doc('employee_schedules', 'Régime horaire de référence de l''agent sur une période.');

CREATE TABLE shift_assignments (
    id                  uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id     uuid NOT NULL REFERENCES organizations (id),
    employee_id         uuid NOT NULL,
    work_shift_id       uuid NOT NULL,
    site_id             uuid,
    team_id             uuid,
    work_date           date        NOT NULL,
    starts_at           timestamptz NOT NULL,
    ends_at             timestamptz NOT NULL,
    assignment_type     varchar(20) NOT NULL DEFAULT 'planned'
        CHECK (assignment_type IN ('planned', 'on_call', 'mobilization', 'replacement')),
    status              varchar(20) NOT NULL DEFAULT 'planned'
        CHECK (status IN ('planned', 'confirmed', 'completed', 'cancelled')),
    created_by          uuid REFERENCES users (id),
    created_at          timestamptz NOT NULL DEFAULT now(),
    updated_at          timestamptz NOT NULL DEFAULT now(),
    UNIQUE (organization_id, id),
    FOREIGN KEY (organization_id, employee_id)   REFERENCES employees (organization_id, id),
    FOREIGN KEY (organization_id, work_shift_id) REFERENCES work_shifts (organization_id, id),
    FOREIGN KEY (organization_id, site_id)       REFERENCES sites (organization_id, id),
    FOREIGN KEY (organization_id, team_id)       REFERENCES teams (organization_id, id),
    CHECK (ends_at > starts_at),
    EXCLUDE USING gist (employee_id WITH =, tstzrange(starts_at, ends_at) WITH &&) WHERE (status <> 'cancelled')
);
SELECT doc('shift_assignments', 'Planning nominatif : gardes, permanences, rotations, mobilisations. Pas de double planification d''un agent sur des créneaux qui se chevauchent.', '{
  "work_date": "Journée de rattachement du poste (date de début).",
  "starts_at": "Début effectif prévu (horodatage avec fuseau).",
  "assignment_type": "planned, on_call (permanence), mobilization (urgence), replacement."}');

-- ---------------------------------------------------------------- infrastructure Edge
CREATE TABLE edge_nodes (
    id                      uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id         uuid NOT NULL REFERENCES organizations (id),
    site_id                 uuid NOT NULL,
    code                    varchar(30) NOT NULL,
    name                    varchar(150) NOT NULL,
    auth_key_fingerprint    varchar(128) NOT NULL,
    status                  varchar(20) NOT NULL DEFAULT 'active'
        CHECK (status IN ('provisioning', 'active', 'disabled', 'retired')),
    software_version        varchar(30),
    last_seen_at            timestamptz,
    last_synced_until       timestamptz,
    expected_sync           boolean     NOT NULL DEFAULT true,
    created_at              timestamptz NOT NULL DEFAULT now(),
    updated_at              timestamptz NOT NULL DEFAULT now(),
    UNIQUE (organization_id, id),
    UNIQUE (organization_id, code),
    UNIQUE (auth_key_fingerprint),
    FOREIGN KEY (organization_id, site_id) REFERENCES sites (organization_id, id)
);
SELECT doc('edge_nodes', 'Serveurs locaux (Edge) installés dans les sites : collecte des pointages hors connexion et synchronisation avec le Cloud. Ne sont jamais source de vérité pour la paie.', '{
  "auth_key_fingerprint": "Empreinte du certificat/clé d''authentification propre au serveur (identité unique).",
  "last_seen_at": "Dernier contact (heartbeat).",
  "last_synced_until": "Horodatage jusqu''auquel tous les événements locaux ont été transmis et acquittés (point de cohérence).",
  "expected_sync": "Le serveur doit être synchronisé avant clôture de paie (RG016)."}');

CREATE TABLE attendance_devices (
    id                  uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id     uuid NOT NULL REFERENCES organizations (id),
    site_id             uuid NOT NULL,
    edge_node_id        uuid,
    code                varchar(30)  NOT NULL,
    vendor              varchar(60),
    model               varchar(60),
    serial_number       varchar(100),
    capture_method      varchar(20)  NOT NULL
        CHECK (capture_method IN ('fingerprint', 'face', 'rfid', 'nfc', 'pin', 'multi')),
    protocol            varchar(30),
    timezone            varchar(50),
    status              varchar(20)  NOT NULL DEFAULT 'active'
        CHECK (status IN ('active', 'maintenance', 'disabled', 'retired')),
    last_event_at       timestamptz,
    created_at          timestamptz  NOT NULL DEFAULT now(),
    updated_at          timestamptz  NOT NULL DEFAULT now(),
    UNIQUE (organization_id, id),
    UNIQUE (organization_id, code),
    UNIQUE (vendor, serial_number),
    FOREIGN KEY (organization_id, site_id)      REFERENCES sites (organization_id, id),
    FOREIGN KEY (organization_id, edge_node_id) REFERENCES edge_nodes (organization_id, id)
);
SELECT doc('attendance_devices', 'Terminaux de pointage (biométrie, badge RFID, NFC...). Compatibilité à vérifier modèle par modèle.', '{
  "edge_node_id": "Serveur Edge qui collecte ce terminal (NULL = terminal connecté directement au Cloud).",
  "protocol": "Mode d''intégration (SDK, API HTTP, export fichier...).",
  "timezone": "Fuseau de l''horloge du terminal (conversion des horodatages)."}');

CREATE TABLE employee_device_enrollments (
    id                  uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id     uuid NOT NULL REFERENCES organizations (id),
    employee_id         uuid NOT NULL,
    attendance_device_id uuid,
    external_user_ref   varchar(60) NOT NULL,
    enrolled_at         timestamptz NOT NULL DEFAULT now(),
    revoked_at          timestamptz,
    UNIQUE (organization_id, id),
    FOREIGN KEY (organization_id, employee_id)          REFERENCES employees (organization_id, id),
    FOREIGN KEY (organization_id, attendance_device_id) REFERENCES attendance_devices (organization_id, id)
);
CREATE UNIQUE INDEX enrollments_device_ref_uq ON employee_device_enrollments (organization_id, attendance_device_id, external_user_ref)
    WHERE revoked_at IS NULL AND attendance_device_id IS NOT NULL;
CREATE UNIQUE INDEX enrollments_org_ref_uq ON employee_device_enrollments (organization_id, external_user_ref)
    WHERE revoked_at IS NULL AND attendance_device_id IS NULL;
SELECT doc('employee_device_enrollments', 'Correspondance entre l''identifiant utilisateur du terminal et le dossier agent. AUCUNE donnée biométrique n''est stockée ici.', '{
  "attendance_device_id": "Terminal concerné ; NULL = identifiant valable sur tous les terminaux de l''institution.",
  "external_user_ref": "Identifiant de l''agent dans le terminal (numéro d''enrôlement, badge)."}');

CREATE TABLE sync_batches (
    id                  uuid PRIMARY KEY,
    organization_id     uuid NOT NULL REFERENCES organizations (id),
    edge_node_id        uuid NOT NULL,
    direction           varchar(10) NOT NULL DEFAULT 'upload' CHECK (direction IN ('upload', 'download')),
    payload_type        varchar(30) NOT NULL DEFAULT 'attendance_events',
    first_sequence      bigint,
    last_sequence       bigint,
    covers_until        timestamptz,
    item_count          integer     NOT NULL DEFAULT 0 CHECK (item_count >= 0),
    accepted_count      integer     NOT NULL DEFAULT 0,
    duplicate_count     integer     NOT NULL DEFAULT 0,
    rejected_count      integer     NOT NULL DEFAULT 0,
    status              varchar(20) NOT NULL DEFAULT 'received'
        CHECK (status IN ('received', 'processing', 'acknowledged', 'partially_rejected', 'failed')),
    error_details       jsonb,
    payload_checksum    char(64),
    received_at         timestamptz NOT NULL DEFAULT now(),
    acknowledged_at     timestamptz,
    UNIQUE (organization_id, id),
    FOREIGN KEY (organization_id, edge_node_id) REFERENCES edge_nodes (organization_id, id),
    CHECK (last_sequence IS NULL OR first_sequence IS NULL OR last_sequence >= first_sequence)
);
CREATE INDEX sync_batches_node_idx ON sync_batches (edge_node_id, received_at DESC);
SELECT doc('sync_batches', 'Lots de synchronisation envoyés par les serveurs Edge (correspond à sync_events du cahier des charges). L''identifiant est généré par l''Edge : un lot renvoyé est reconnu. Chaque envoi et accusé de réception est tracé.', '{
  "id": "Identifiant du lot généré par le serveur Edge (idempotence).",
  "first_sequence": "Premier numéro de séquence local contenu.",
  "last_sequence": "Dernier numéro de séquence local contenu.",
  "covers_until": "L''Edge garantit avoir transmis tous ses événements antérieurs à cet instant.",
  "duplicate_count": "Événements déjà reçus (ignorés sans erreur).",
  "acknowledged_at": "Accusé de réception renvoyé à l''Edge."}');

CREATE TABLE attendance_events (
    id                      uuid PRIMARY KEY,
    organization_id         uuid NOT NULL REFERENCES organizations (id),
    site_id                 uuid,
    edge_node_id            uuid,
    attendance_device_id    uuid,
    sync_batch_id           uuid,
    employee_id             uuid,
    external_user_ref       varchar(60),
    event_type              varchar(20) NOT NULL
        CHECK (event_type IN ('check_in', 'check_out', 'break_start', 'break_end', 'authorized_exit', 'return', 'other')),
    capture_method          varchar(20) NOT NULL
        CHECK (capture_method IN ('fingerprint', 'face', 'rfid', 'nfc', 'pin', 'web', 'manual', 'import')),
    occurred_at             timestamptz NOT NULL,
    received_at             timestamptz NOT NULL DEFAULT now(),
    device_sequence_number  bigint,
    entered_by              uuid REFERENCES users (id),
    justification           text,
    import_reference        varchar(100),
    payload                 jsonb       NOT NULL DEFAULT '{}'::jsonb,
    validation_status       varchar(20) NOT NULL DEFAULT 'pending'
        CHECK (validation_status IN ('pending', 'valid', 'duplicate', 'unmatched', 'rejected')),
    processed_at            timestamptz,
    UNIQUE (organization_id, id),
    FOREIGN KEY (organization_id, site_id)              REFERENCES sites (organization_id, id),
    FOREIGN KEY (organization_id, edge_node_id)         REFERENCES edge_nodes (organization_id, id),
    FOREIGN KEY (organization_id, attendance_device_id) REFERENCES attendance_devices (organization_id, id),
    FOREIGN KEY (organization_id, sync_batch_id)        REFERENCES sync_batches (organization_id, id),
    FOREIGN KEY (organization_id, employee_id)          REFERENCES employees (organization_id, id),
    -- saisie manuelle : auteur et justification obligatoires (T06)
    CHECK (capture_method <> 'manual' OR (entered_by IS NOT NULL AND COALESCE(justification, '') <> '')),
    CHECK (capture_method <> 'import' OR import_reference IS NOT NULL),
    CHECK (employee_id IS NOT NULL OR external_user_ref IS NOT NULL)
);
CREATE UNIQUE INDEX attendance_events_device_seq_uq ON attendance_events (attendance_device_id, device_sequence_number)
    WHERE device_sequence_number IS NOT NULL;
CREATE INDEX attendance_events_employee_idx ON attendance_events (organization_id, employee_id, occurred_at);
CREATE INDEX attendance_events_pending_idx  ON attendance_events (organization_id, validation_status) WHERE validation_status IN ('pending', 'unmatched');
SELECT doc('attendance_events', 'Événements de pointage BRUTS, conservés intégralement (RG006). Trois sources : terminaux (via Edge ou direct), saisie manuelle autorisée, import de fichiers.', '{
  "id": "Identifiant généré à la source (Edge, terminal ou application) : clé d''idempotence.",
  "edge_node_id": "Serveur Edge qui a collecté l''événement.",
  "sync_batch_id": "Lot de synchronisation de transmission.",
  "employee_id": "Agent identifié (NULL tant que l''identifiant externe n''est pas rapproché).",
  "external_user_ref": "Identifiant brut transmis par le terminal.",
  "event_type": "Entrée, sortie, pause, sortie autorisée...",
  "capture_method": "Méthode : biométrie (fingerprint/face), badge (rfid/nfc), pin, web, manual, import.",
  "occurred_at": "Heure réelle du pointage (horloge source).",
  "received_at": "Heure de réception par le Cloud (distincte de occurred_at).",
  "device_sequence_number": "Numéro de séquence local du terminal (détection des trous et doublons).",
  "entered_by": "Auteur d''une saisie manuelle.",
  "justification": "Motif obligatoire d''une saisie manuelle.",
  "payload": "Données brutes reçues, conservées pour preuve.",
  "validation_status": "pending, valid, duplicate (doublon de pointage), unmatched (agent non identifié), rejected."}');

-- Les colonnes factuelles d'un pointage brut sont immuables ; seuls le rapprochement
-- avec l'agent et le statut de traitement peuvent évoluer. Suppression interdite.
CREATE OR REPLACE FUNCTION attendance_events_immutable() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP = 'DELETE' THEN
        RAISE EXCEPTION 'Un pointage brut ne peut pas être supprimé (RG006)' USING ERRCODE = 'insufficient_privilege';
    END IF;
    IF (NEW.id, NEW.organization_id, NEW.site_id, NEW.edge_node_id, NEW.attendance_device_id, NEW.sync_batch_id,
        NEW.external_user_ref, NEW.event_type, NEW.capture_method, NEW.occurred_at, NEW.received_at,
        NEW.device_sequence_number, NEW.entered_by, NEW.justification, NEW.import_reference, NEW.payload)
       IS DISTINCT FROM
       (OLD.id, OLD.organization_id, OLD.site_id, OLD.edge_node_id, OLD.attendance_device_id, OLD.sync_batch_id,
        OLD.external_user_ref, OLD.event_type, OLD.capture_method, OLD.occurred_at, OLD.received_at,
        OLD.device_sequence_number, OLD.entered_by, OLD.justification, OLD.import_reference, OLD.payload)
    THEN
        RAISE EXCEPTION 'Un pointage brut ne peut pas être modifié : enregistrer une correction (attendance_adjustments)'
            USING ERRCODE = 'insufficient_privilege';
    END IF;
    IF OLD.employee_id IS NOT NULL AND NEW.employee_id IS DISTINCT FROM OLD.employee_id THEN
        RAISE EXCEPTION 'Le rapprochement agent d''un pointage ne peut pas être changé après coup';
    END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER attendance_events_immutable BEFORE UPDATE OR DELETE ON attendance_events
    FOR EACH ROW EXECUTE FUNCTION attendance_events_immutable();

CREATE TABLE attendance_adjustments (
    id                      uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id         uuid NOT NULL REFERENCES organizations (id),
    employee_id             uuid NOT NULL,
    attendance_event_id     uuid,
    work_date               date        NOT NULL,
    adjustment_type         varchar(20) NOT NULL
        CHECK (adjustment_type IN ('add_event', 'void_event', 'change_time', 'change_type', 'excuse')),
    corrected_occurred_at   timestamptz,
    corrected_event_type    varchar(20),
    reason                  text        NOT NULL CHECK (reason <> ''),
    supporting_document_id  uuid,
    status                  varchar(20) NOT NULL DEFAULT 'requested'
        CHECK (status IN ('requested', 'approved', 'rejected', 'cancelled')),
    requested_by            uuid NOT NULL REFERENCES users (id),
    requested_at            timestamptz NOT NULL DEFAULT now(),
    decided_by              uuid REFERENCES users (id),
    decided_at              timestamptz,
    UNIQUE (organization_id, id),
    FOREIGN KEY (organization_id, employee_id)            REFERENCES employees (organization_id, id),
    FOREIGN KEY (organization_id, attendance_event_id)    REFERENCES attendance_events (organization_id, id),
    FOREIGN KEY (organization_id, supporting_document_id) REFERENCES documents (organization_id, id),
    CHECK (adjustment_type IN ('add_event', 'excuse') OR attendance_event_id IS NOT NULL),
    CHECK (adjustment_type NOT IN ('add_event', 'change_time') OR corrected_occurred_at IS NOT NULL),
    CHECK (status NOT IN ('approved', 'rejected') OR (decided_by IS NOT NULL AND decided_at IS NOT NULL)),
    -- séparation demandeur / valideur (RG007)
    CHECK (decided_by IS NULL OR decided_by <> requested_by)
);
SELECT doc('attendance_adjustments', 'Corrections de présence : ajout d''un pointage oublié, annulation, changement d''heure, excuse. Toujours justifiées et autorisées par une autre personne que le demandeur (RG007).', '{
  "attendance_event_id": "Pointage brut corrigé (NULL pour un ajout).",
  "work_date": "Journée concernée.",
  "corrected_occurred_at": "Heure retenue après correction.",
  "reason": "Justification obligatoire.",
  "decided_by": "Valideur (différent du demandeur)."}');

CREATE TABLE attendance_summaries (
    id                      uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id         uuid NOT NULL REFERENCES organizations (id),
    employee_id             uuid NOT NULL,
    work_date               date        NOT NULL,
    shift_assignment_id     uuid,
    first_in_at             timestamptz,
    last_out_at             timestamptz,
    scheduled_minutes       integer     NOT NULL DEFAULT 0 CHECK (scheduled_minutes >= 0),
    worked_minutes          integer     NOT NULL DEFAULT 0 CHECK (worked_minutes >= 0),
    late_minutes            integer     NOT NULL DEFAULT 0 CHECK (late_minutes >= 0),
    early_leave_minutes     integer     NOT NULL DEFAULT 0 CHECK (early_leave_minutes >= 0),
    overtime_minutes        integer     NOT NULL DEFAULT 0 CHECK (overtime_minutes >= 0),
    day_status              varchar(20) NOT NULL
        CHECK (day_status IN ('present', 'late', 'absent', 'on_leave', 'on_mission', 'holiday',
                              'rest_day', 'incomplete', 'excused')),
    computed_at             timestamptz NOT NULL DEFAULT now(),
    validated_by            uuid REFERENCES users (id),
    validated_at            timestamptz,
    locked_by_payroll_period_id uuid,
    UNIQUE (organization_id, id),
    UNIQUE (organization_id, employee_id, work_date),
    FOREIGN KEY (organization_id, employee_id)         REFERENCES employees (organization_id, id),
    FOREIGN KEY (organization_id, shift_assignment_id) REFERENCES shift_assignments (organization_id, id)
);
SELECT doc('attendance_summaries', 'Synthèse journalière calculée par le moteur de temps à partir des pointages, corrections, plannings, congés et missions. Un seul statut par agent et par jour (RG007).', '{
  "scheduled_minutes": "Temps théorique selon le planning.",
  "worked_minutes": "Temps effectivement travaillé retenu.",
  "day_status": "Statut unique de la journée : un agent ne peut pas être à la fois présent et absent.",
  "validated_by": "Validation RH de la synthèse.",
  "locked_by_payroll_period_id": "Période de paie qui a consommé cette synthèse (plus modifiable)."}');

CREATE TABLE absence_records (
    id                  uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id     uuid NOT NULL REFERENCES organizations (id),
    employee_id         uuid NOT NULL,
    absence_reason_id   uuid,
    start_at            timestamptz NOT NULL,
    end_at              timestamptz NOT NULL,
    is_justified        boolean     NOT NULL DEFAULT false,
    is_paid             boolean,
    supporting_document_id uuid,
    leave_request_id    uuid,        -- FK ajoutée en 05
    comment             text,
    recorded_by         uuid REFERENCES users (id),
    created_at          timestamptz NOT NULL DEFAULT now(),
    updated_at          timestamptz NOT NULL DEFAULT now(),
    UNIQUE (organization_id, id),
    FOREIGN KEY (organization_id, employee_id)            REFERENCES employees (organization_id, id),
    FOREIGN KEY (organization_id, absence_reason_id)      REFERENCES reference_values (organization_id, id),
    FOREIGN KEY (organization_id, supporting_document_id) REFERENCES documents (organization_id, id),
    CHECK (end_at > start_at)
);
SELECT doc('absence_records', 'Absences constatées ou autorisées (sorties autorisées, absences injustifiées, maladie...).', '{
  "absence_reason_id": "Motif (reference_values, domaine absence_reason).",
  "is_paid": "Absence rémunérée ; NULL = selon règle du motif."}');

CREATE TABLE overtime_records (
    id                  uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id     uuid NOT NULL REFERENCES organizations (id),
    employee_id         uuid NOT NULL,
    work_date           date        NOT NULL,
    minutes             integer     NOT NULL CHECK (minutes > 0),
    overtime_type_id    uuid,
    source              varchar(20) NOT NULL DEFAULT 'computed' CHECK (source IN ('computed', 'declared')),
    status              varchar(20) NOT NULL DEFAULT 'pending'
        CHECK (status IN ('pending', 'approved', 'rejected', 'paid')),
    approved_by         uuid REFERENCES users (id),
    approved_at         timestamptz,
    payroll_period_id   uuid,        -- FK ajoutée en 06
    created_at          timestamptz NOT NULL DEFAULT now(),
    UNIQUE (organization_id, id),
    FOREIGN KEY (organization_id, employee_id)      REFERENCES employees (organization_id, id),
    FOREIGN KEY (organization_id, overtime_type_id) REFERENCES reference_values (organization_id, id),
    CHECK (status NOT IN ('approved', 'paid') OR approved_by IS NOT NULL)
);
SELECT doc('overtime_records', 'Heures supplémentaires et heures de garde à valider avant transmission à la paie. Les règles de calcul sont définies par l''institution.', '{
  "overtime_type_id": "Nature (nuit, jour férié, garde...) - reference_values, domaine overtime_type.",
  "payroll_period_id": "Période de paie où elles ont été payées."}');
