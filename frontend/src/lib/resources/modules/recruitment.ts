import type { ModuleDef } from "../types";

export const PLAN_STATUSES = ["draft", "submitted", "approved", "closed"] as const;
export const NEED_STATUSES = ["identified", "validated", "rejected", "in_recruitment", "filled", "cancelled"] as const;
export const NEED_PRIORITIES = ["low", "medium", "high", "critical"] as const;
export const OFFER_STATUSES = ["draft", "published", "closed", "selection", "completed", "cancelled"] as const;
export const APPLICATION_STATUSES = ["received", "shortlisted", "rejected", "tested", "interviewed", "ranked", "selected", "hired", "withdrawn"] as const;
export const EVALUATION_TYPES = ["screening", "written_test", "practical_test", "interview"] as const;

/** Lot L09 : recrutement (M04), du besoin en personnel à l'engagement. */
export const recruitmentModules: ModuleDef[] = [
  {
    key: "recruitment",
    view: "recruitment.view",
    resources: [
      {
        key: "offers", api: "/recruitment-offers", label: "title", view: "recruitment.view", manage: "recruitment.manage",
        fields: [
          { name: "recruitment_need_id", type: "reference", source: "recruitment-needs", help: true },
          { name: "title", type: "i18n", required: true },
          { name: "description", type: "i18n_textarea", required: true },
          { name: "requirements", type: "i18n_textarea" },
          { name: "position_id", type: "reference", source: "positions" },
          { name: "contract_type_id", type: "reference", source: "contract-types" },
          { name: "site_id", type: "reference", source: "sites" },
          { name: "openings", type: "number", min: 1, max: 999, help: true },
          { name: "closes_at", type: "datetime" },
        ],
        columns: [
          { key: "reference_number" }, { key: "title", kind: "i18n" }, { key: "position", kind: "ref", label: "position_id" },
          { key: "openings", kind: "number" }, { key: "applications_count", kind: "number" }, { key: "hired", kind: "number" },
          { key: "closes_at", kind: "datetime" }, { key: "status", kind: "badge", options: "status" },
        ],
        filters: [{ name: "status", type: "select", options: "status", values: OFFER_STATUSES }],
        actions: [
          { key: "publish", path: "publish", permission: "recruitment.manage", when: ["draft"] },
          { key: "close_applications", path: "close", permission: "recruitment.manage", when: ["published"] },
          { key: "rank", path: "rank", permission: "recruitment.manage", when: ["published", "closed", "selection"] },
          { key: "complete", path: "complete", permission: "recruitment.manage", when: ["closed", "selection"] },
          { key: "cancel", path: "cancel", permission: "recruitment.manage", when: ["draft", "published", "closed", "selection"], danger: true, confirm: true },
        ],
      },
      {
        key: "applications", api: "/applications", label: "label", view: "recruitment.view", manage: "recruitment.manage",
        fields: [
          { name: "recruitment_offer_id", type: "reference", source: "recruitment-offers", required: true, createOnly: true },
          { name: "candidate_id", type: "reference", source: "candidates", required: true, createOnly: true },
          { name: "submitted_at", type: "datetime" },
        ],
        columns: [
          { key: "offer", kind: "ref", label: "recruitment_offer_id" }, { key: "candidate", kind: "ref", label: "candidate_id" },
          { key: "submitted_at", kind: "datetime" }, { key: "total_score", kind: "number" }, { key: "final_rank", kind: "number" },
          { key: "status", kind: "badge", options: "status" },
        ],
        filters: [
          { name: "recruitment_offer_id", type: "reference", source: "recruitment-offers" },
          { name: "status", type: "select", options: "status", values: APPLICATION_STATUSES },
        ],
        actions: [
          { key: "shortlist", path: "shortlist", permission: "recruitment.manage", when: ["received"] },
          { key: "select_candidate", path: "select", permission: "recruitment.manage", when: ["shortlisted", "tested", "interviewed", "ranked"] },
          { key: "hire", path: "hire", permission: "recruitment.manage", when: ["selected"], confirm: true,
            fields: [
              { name: "hire_date", type: "date", required: true },
              { name: "department_id", type: "reference", source: "departments", help: true },
              { name: "position_id", type: "reference", source: "positions" },
              { name: "site_id", type: "reference", source: "sites" },
              { name: "job_grade_id", type: "reference", source: "job-grades" },
              { name: "create_contract", type: "checkbox", defaultValue: true, help: true },
              { name: "contract_type_id", type: "reference", source: "contract-types" },
              { name: "contract_end_date", type: "date" },
              { name: "probation_end_date", type: "date" },
            ] },
          { key: "reject", path: "reject", permission: "recruitment.manage", when: ["received", "shortlisted", "tested", "interviewed", "ranked"], danger: true,
            fields: [{ name: "comment", type: "textarea", required: true }] },
          { key: "withdraw", path: "withdraw", permission: "recruitment.manage", when: ["received", "shortlisted", "tested", "interviewed", "ranked", "selected"], danger: true, confirm: true },
        ],
      },
      {
        key: "candidates", api: "/candidates", label: "full_name", view: "recruitment.view", manage: "recruitment.manage",
        fields: [
          { name: "last_name", type: "text", required: true, max: 100 },
          { name: "middle_name", type: "text", max: 100 },
          { name: "first_name", type: "text", max: 100 },
          { name: "sex", type: "select", options: "sex", values: ["M", "F"], required: true },
          { name: "birth_date", type: "date" },
          { name: "birth_place", type: "text", max: 150 },
          { name: "id_document_type_code", type: "reference", source: "code:id_document_type", help: true },
          { name: "id_document_number", type: "text", max: 60 },
          { name: "email", type: "email", max: 255 },
          { name: "phone", type: "text", max: 30 },
          { name: "highest_degree", type: "text", max: 150 },
          { name: "years_of_experience", type: "number", min: 0, max: 99, step: 0.5 },
          { name: "consent", type: "checkbox", defaultValue: false, help: true },
        ],
        columns: [
          { key: "full_name" }, { key: "email" }, { key: "phone" }, { key: "highest_degree" },
          { key: "years_of_experience", kind: "number" }, { key: "applications_count", kind: "number" }, { key: "consent_given_at", kind: "datetime" },
        ],
        filters: [{ name: "search", type: "text" }],
      },
      {
        key: "evaluations", api: "/candidate-evaluations", label: "evaluation_type", view: "recruitment.view", manage: "recruitment.manage",
        fields: [
          { name: "application_id", type: "reference", source: "applications", required: true, createOnly: true },
          { name: "evaluation_type", type: "select", options: "evaluation_type", values: EVALUATION_TYPES, required: true },
          { name: "scheduled_at", type: "datetime" },
          { name: "score", type: "number", min: 0, step: 0.25, help: true },
          { name: "max_score", type: "number", min: 0.25, step: 0.25 },
          { name: "comment", type: "textarea" },
        ],
        columns: [
          { key: "offer" }, { key: "candidate" }, { key: "evaluation_type", kind: "badge", options: "evaluation_type" },
          { key: "scheduled_at", kind: "datetime" }, { key: "score", kind: "number" }, { key: "max_score", kind: "number" },
        ],
        filters: [{ name: "recruitment_offer_id", type: "reference", source: "recruitment-offers" }],
      },
      {
        key: "needs", api: "/recruitment-needs", label: "label", view: "recruitment.view", manage: "recruitment.manage",
        fields: [
          { name: "recruitment_plan_id", type: "reference", source: "recruitment-plans" },
          { name: "department_id", type: "reference", source: "departments", required: true },
          { name: "position_id", type: "reference", source: "positions" },
          { name: "province_id", type: "reference", source: "provinces" },
          { name: "headcount", type: "number", min: 1, max: 999, required: true, defaultValue: 1 },
          { name: "priority", type: "select", options: "priority", values: NEED_PRIORITIES, defaultValue: "medium" },
          { name: "justification", type: "textarea", required: true },
        ],
        columns: [
          { key: "department", kind: "ref", label: "department_id" }, { key: "position", kind: "ref", label: "position_id" },
          { key: "headcount", kind: "number" }, { key: "priority", kind: "badge", options: "priority" },
          { key: "recruitment_plan", kind: "ref", label: "recruitment_plan_id" }, { key: "status", kind: "badge", options: "status" },
        ],
        filters: [
          { name: "status", type: "select", options: "status", values: NEED_STATUSES },
          { name: "recruitment_plan_id", type: "reference", source: "recruitment-plans" },
          { name: "department_id", type: "reference", source: "departments" },
        ],
        actions: [
          { key: "validate", path: "validate", permission: "recruitment.manage", when: ["identified"] },
          { key: "reject", path: "reject", permission: "recruitment.manage", when: ["identified"], danger: true, fields: [{ name: "comment", type: "textarea", required: true }] },
          { key: "cancel", path: "cancel", permission: "recruitment.manage", when: ["identified", "validated", "in_recruitment"], danger: true, confirm: true },
        ],
      },
      {
        key: "plans", api: "/recruitment-plans", label: "name", view: "recruitment.view", manage: "recruitment.manage",
        fields: [
          { name: "code", type: "text", required: true, max: 30 },
          { name: "name", type: "i18n", required: true },
          { name: "fiscal_year", type: "number", min: 2000, max: 2100, required: true },
        ],
        columns: [
          { key: "code" }, { key: "name", kind: "i18n" }, { key: "fiscal_year" }, { key: "needs_count", kind: "number" },
          { key: "headcount", kind: "number" }, { key: "status", kind: "badge", options: "status" },
        ],
        actions: [
          { key: "submit", path: "submit", permission: "recruitment.manage", when: ["draft"] },
          { key: "approve", path: "approve", permission: "recruitment.manage", when: ["submitted"] },
          { key: "close", path: "close", permission: "recruitment.manage", when: ["approved"], confirm: true },
        ],
      },
    ],
  },
];
