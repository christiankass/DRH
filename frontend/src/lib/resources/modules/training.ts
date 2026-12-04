import type { ModuleDef } from "../types";

export const SESSION_STATUSES = ["planned", "open", "in_progress", "completed", "cancelled"] as const;
export const DELIVERY_MODES = ["onsite", "online", "hybrid"] as const;
export const TRAINING_STATUSES = ["nominated", "registered", "attended", "completed", "failed", "absent", "cancelled"] as const;
export const TRAINING_NEED_STATUSES = ["identified", "planned", "addressed", "dismissed"] as const;
export const TRAINING_NEED_SOURCES = ["evaluation", "supervisor", "self", "strategic_plan"] as const;
export const COMPETENCY_SOURCES = ["self", "supervisor", "certification", "evaluation"] as const;
const LEVELS = ["1", "2", "3", "4", "5"] as const;

/** Lot L10 : formations et compétences (M11). La cartographie a sa propre page (/training). */
export const trainingModules: ModuleDef[] = [
  {
    key: "training",
    view: "training.view",
    pages: [{ key: "matrix", href: "" }],
    resources: [
      {
        key: "sessions", api: "/training-sessions", label: "name", view: "training.view", manage: "training.manage",
        fields: [
          { name: "training_program_id", type: "reference", source: "training-programs", required: true, createOnly: true },
          { name: "code", type: "text", required: true, max: 30 },
          { name: "start_date", type: "date", required: true },
          { name: "end_date", type: "date", required: true },
          { name: "delivery_mode", type: "select", options: "delivery_mode", values: DELIVERY_MODES, defaultValue: "onsite" },
          { name: "location", type: "text", max: 200 },
          { name: "site_id", type: "reference", source: "sites" },
          { name: "provider_name", type: "text", max: 200 },
          { name: "trainer_names", type: "text", max: 1000 },
          { name: "trainer_employee_id", type: "reference", source: "employees" },
          { name: "capacity", type: "number", min: 1, max: 9999 },
          { name: "language", type: "select", options: "language", values: ["fr", "en"] },
          { name: "cost_amount", type: "number", min: 0, step: 0.01 },
          { name: "cost_currency", type: "reference", source: "currencies" },
          { name: "funding_source", type: "text", max: 150 },
        ],
        columns: [
          { key: "code" }, { key: "program", kind: "ref", label: "training_program_id" }, { key: "start_date", kind: "date" }, { key: "end_date", kind: "date" },
          { key: "delivery_mode", kind: "badge", options: "delivery_mode" }, { key: "capacity", kind: "number" }, { key: "participants_count", kind: "number" },
          { key: "cost_amount", kind: "money" }, { key: "status", kind: "badge", options: "status" },
        ],
        filters: [
          { name: "status", type: "select", options: "status", values: SESSION_STATUSES },
          { name: "training_program_id", type: "reference", source: "training-programs" },
        ],
        actions: [
          { key: "open_registrations", path: "open", permission: "training.manage", when: ["planned"] },
          { key: "start", path: "start", permission: "training.manage", when: ["planned", "open"] },
          { key: "complete", path: "complete", permission: "training.manage", when: ["in_progress"], confirm: true },
          { key: "cancel", path: "cancel", permission: "training.manage", when: ["planned", "open", "in_progress"], danger: true, confirm: true },
        ],
      },
      {
        key: "participants", api: "/employee-trainings", label: "title", view: "training.view", manage: "training.manage",
        fields: [
          { name: "employee_id", type: "reference", source: "employees", required: true, createOnly: true },
          { name: "training_session_id", type: "reference", source: "training-sessions", createOnly: true, help: true },
          { name: "external_title", type: "text", max: 255 },
          { name: "external_provider", type: "text", max: 200 },
          { name: "start_date", type: "date" },
          { name: "end_date", type: "date" },
        ],
        columns: [
          { key: "employee", kind: "employee" }, { key: "title" }, { key: "provider" }, { key: "start_date", kind: "date" }, { key: "end_date", kind: "date" },
          { key: "score", kind: "number" }, { key: "status", kind: "badge", options: "status" },
        ],
        filters: [
          { name: "training_session_id", type: "reference", source: "training-sessions" },
          { name: "employee_id", type: "reference", source: "employees" },
          { name: "status", type: "select", options: "status", values: TRAINING_STATUSES },
        ],
        actions: [
          { key: "record_result", path: "result", permission: "training.manage", when: ["nominated", "registered", "attended"],
            fields: [
              { name: "status", type: "select", options: "status", values: ["attended", "completed", "failed", "absent"], required: true },
              { name: "score", type: "number", min: 0, step: 0.25 },
              { name: "evaluation_rating", type: "select", options: "rating", values: LEVELS, help: true },
              { name: "evaluation_comment", type: "textarea" },
            ] },
          { key: "cancel", path: "cancel", permission: "training.manage", when: ["nominated", "registered"], danger: true, confirm: true },
        ],
      },
      {
        key: "programs", api: "/training-programs", label: "title", view: "training.view", manage: "training.manage",
        fields: [
          { name: "code", type: "text", required: true, max: 30 },
          { name: "title", type: "i18n", required: true },
          { name: "description", type: "i18n_textarea" },
          { name: "domain_code", type: "reference", source: "code:training_domain" },
          { name: "duration_hours", type: "number", min: 0.5, step: 0.5 },
          { name: "is_certifying", type: "checkbox", defaultValue: false, help: true },
          { name: "competency_id", type: "reference", source: "competencies", help: true },
          { name: "target_level", type: "select", options: "level", values: LEVELS },
        ],
        columns: [
          { key: "code" }, { key: "title", kind: "i18n" }, { key: "domain_code" }, { key: "duration_hours", kind: "number" },
          { key: "is_certifying", kind: "bool" }, { key: "competencies_label" }, { key: "sessions_count", kind: "number" },
        ],
      },
      {
        key: "certifications", api: "/employee-certifications", label: "name", view: "training.view", manage: "training.manage",
        fields: [
          { name: "employee_id", type: "reference", source: "employees", required: true, createOnly: true },
          { name: "name", type: "text", required: true, max: 255 },
          { name: "issuer", type: "text", max: 200 },
          { name: "certificate_number", type: "text", max: 100 },
          { name: "issued_on", type: "date" },
          { name: "expires_on", type: "date" },
        ],
        columns: [
          { key: "employee", kind: "employee" }, { key: "name" }, { key: "issuer" }, { key: "issued_on", kind: "date" }, { key: "expires_on", kind: "date" },
          { key: "status", kind: "badge", options: "status" },
        ],
        filters: [{ name: "employee_id", type: "reference", source: "employees" }, { name: "expiring", type: "checkbox" }],
      },
      {
        key: "assessments", api: "/employee-competencies", label: "level", view: "training.view", manage: "training.manage", editable: false, deletable: false,
        fields: [
          { name: "employee_id", type: "reference", source: "employees", required: true },
          { name: "competency_id", type: "reference", source: "competencies", required: true },
          { name: "level", type: "select", options: "level", values: LEVELS, required: true, help: true },
          { name: "source", type: "select", options: "competency_source", values: COMPETENCY_SOURCES, required: true },
          { name: "assessed_at", type: "date" },
        ],
        columns: [
          { key: "employee", kind: "employee" }, { key: "competency", kind: "ref", label: "competency_id" }, { key: "level", kind: "badge", options: "level" },
          { key: "source", kind: "badge", options: "competency_source" }, { key: "assessed_at", kind: "date" },
        ],
        filters: [{ name: "employee_id", type: "reference", source: "employees" }, { name: "competency_id", type: "reference", source: "competencies" }],
      },
      {
        key: "needs", api: "/training-needs", label: "label", view: "training.view", manage: "training.manage",
        fields: [
          { name: "employee_id", type: "reference", source: "employees" },
          { name: "department_id", type: "reference", source: "departments", help: true },
          { name: "competency_id", type: "reference", source: "competencies" },
          { name: "description", type: "textarea", required: true },
          { name: "priority", type: "select", options: "priority", values: ["low", "medium", "high", "critical"], defaultValue: "medium" },
          { name: "source", type: "select", options: "need_source", values: TRAINING_NEED_SOURCES, required: true },
        ],
        columns: [
          { key: "label", label: "description" }, { key: "employee", kind: "employee" }, { key: "department", kind: "ref", label: "department_id" },
          { key: "competency", kind: "ref", label: "competency_id" }, { key: "priority", kind: "badge", options: "priority" },
          { key: "source", kind: "badge", options: "need_source" }, { key: "status", kind: "badge", options: "status" },
        ],
        filters: [
          { name: "status", type: "select", options: "status", values: TRAINING_NEED_STATUSES },
          { name: "department_id", type: "reference", source: "departments" },
          { name: "competency_id", type: "reference", source: "competencies" },
        ],
        actions: [
          { key: "plan", path: "plan", permission: "training.manage", when: ["identified"] },
          { key: "address", path: "address", permission: "training.manage", when: ["identified", "planned"] },
          { key: "dismiss", path: "dismiss", permission: "training.manage", when: ["identified", "planned"], danger: true, confirm: true },
        ],
      },
      {
        key: "competencies", api: "/competencies", label: "name", view: "training.view", manage: "training.manage", perPage: 500,
        fields: [
          { name: "code", type: "text", required: true, max: 50 },
          { name: "name", type: "i18n", required: true },
          { name: "domain_code", type: "reference", source: "code:training_domain" },
          { name: "description", type: "i18n_textarea" },
        ],
        columns: [{ key: "code" }, { key: "name", kind: "i18n" }, { key: "domain_code" }, { key: "is_national", kind: "bool" }],
      },
    ],
  },
];
