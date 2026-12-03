import type { ModuleDef } from "../types";

export const CONTRACT_STATUSES = ["draft", "pending_approval", "active", "suspended", "ended", "terminated", "cancelled"] as const;
export const CAREER_EVENT_TYPES = ["nomination", "promotion", "step_advancement", "grade_change", "function_change", "assignment", "transfer",
  "secondment", "suspension", "reinstatement", "contract_renewal", "other"] as const;
export const CAREER_STATUSES = ["draft", "pending_approval", "approved", "rejected", "applied", "cancelled"] as const;

/** Lot L04 : contrats et statuts (M05), carrières (M06). */
export const careerModules: ModuleDef[] = [
  {
    key: "contracts",
    view: "contracts.view",
    resources: [
      {
        key: "list", api: "/contracts", label: "reference_number", view: "contracts.view", manage: "contracts.manage",
        fields: [
          { name: "employee_id", type: "reference", source: "employees", required: true, createOnly: true },
          { name: "contract_type_id", type: "reference", source: "contract-types", required: true },
          { name: "reference_number", type: "text", required: true, max: 100 },
          { name: "start_date", type: "date", required: true },
          { name: "end_date", type: "date" },
          { name: "probation_end_date", type: "date" },
          { name: "position_id", type: "reference", source: "positions" },
          { name: "job_grade_id", type: "reference", source: "job-grades" },
          { name: "weekly_hours", type: "number", min: 1, max: 168, step: 0.5 },
        ],
        columns: [
          { key: "reference_number" }, { key: "employee", kind: "employee" }, { key: "contract_type", kind: "ref", label: "contract_type_id" },
          { key: "start_date", kind: "date" }, { key: "end_date", kind: "date" }, { key: "status", kind: "badge", options: "status" },
        ],
        filters: [
          { name: "status", type: "select", options: "status", values: CONTRACT_STATUSES },
          { name: "contract_type_id", type: "reference", source: "contract-types" },
          { name: "employee_id", type: "reference", source: "employees" },
          { name: "expiring", type: "checkbox" },
        ],
        actions: [
          { key: "submit", path: "submit", permission: "contracts.manage", when: ["draft"] },
          { key: "approve", path: "approve", permission: "careers.approve", when: ["draft", "pending_approval"] },
          { key: "renew", path: "renew", permission: "contracts.manage", when: ["active", "suspended", "ended"],
            fields: [{ name: "reference_number", type: "text", required: true }, { name: "start_date", type: "date" }, { name: "end_date", type: "date" }] },
          { key: "suspend", path: "suspend", permission: "contracts.manage", when: ["active"] },
          { key: "resume", path: "resume", permission: "contracts.manage", when: ["suspended"] },
          { key: "end", path: "end", permission: "contracts.manage", when: ["active", "suspended"], fields: [{ name: "end_date", type: "date", required: true }] },
          { key: "terminate", path: "terminate", permission: "contracts.manage", when: ["active", "suspended"], danger: true, confirm: true,
            fields: [{ name: "end_date", type: "date", required: true }, { name: "termination_reason", type: "textarea", required: true }] },
          { key: "cancel", path: "cancel", permission: "contracts.manage", when: ["draft", "pending_approval"], danger: true, confirm: true },
        ],
      },
      {
        key: "types", api: "/contract-types", label: "name", view: "contracts.view", manage: "contracts.manage", perPage: 500,
        fields: [
          { name: "code", type: "text", required: true, max: 30 },
          { name: "name", type: "i18n", required: true },
          { name: "has_end_date", type: "checkbox", defaultValue: false },
          { name: "is_statutory", type: "checkbox", defaultValue: false, help: true },
        ],
        columns: [{ key: "code" }, { key: "name", kind: "i18n" }, { key: "has_end_date", kind: "bool" }, { key: "is_statutory", kind: "bool" }],
      },
    ],
  },
  {
    key: "careers",
    view: "careers.view",
    resources: [
      {
        key: "events", api: "/career-events", label: "event_type", view: "careers.view", manage: "careers.manage",
        fields: [
          { name: "employee_id", type: "reference", source: "employees", required: true, createOnly: true },
          { name: "event_type", type: "select", options: "career_event_type", values: CAREER_EVENT_TYPES, required: true },
          { name: "effective_date", type: "date", required: true },
          { name: "to_department_id", type: "reference", source: "departments", help: true },
          { name: "to_position_id", type: "reference", source: "positions" },
          { name: "to_site_id", type: "reference", source: "sites" },
          { name: "to_supervisor_employee_id", type: "reference", source: "employees" },
          { name: "to_job_grade_id", type: "reference", source: "job-grades", help: true },
          { name: "to_step", type: "number", min: 1, max: 99 },
          { name: "decision_reference", type: "text", max: 100 },
          { name: "decision_date", type: "date" },
          { name: "decision_authority", type: "text", max: 150 },
          { name: "comment", type: "textarea" },
        ],
        columns: [
          { key: "event_type", kind: "badge", options: "career_event_type" }, { key: "employee", kind: "employee" },
          { key: "effective_date", kind: "date" }, { key: "to_department", kind: "ref", label: "to_department_id" },
          { key: "to_job_grade", kind: "ref", label: "to_job_grade_id" }, { key: "decision_reference" }, { key: "status", kind: "badge", options: "status" },
        ],
        filters: [
          { name: "event_type", type: "select", options: "career_event_type", values: CAREER_EVENT_TYPES },
          { name: "status", type: "select", options: "status", values: CAREER_STATUSES },
          { name: "employee_id", type: "reference", source: "employees" },
        ],
        actions: [
          { key: "submit", path: "submit", permission: "careers.manage", when: ["draft"] },
          { key: "approve_apply", path: "approve", permission: "careers.approve", when: ["draft", "pending_approval"], confirm: true },
          { key: "reject", path: "reject", permission: "careers.approve", when: ["draft", "pending_approval"], danger: true, fields: [{ name: "comment", type: "textarea" }] },
          { key: "cancel", path: "cancel", permission: "careers.manage", when: ["draft", "pending_approval"], danger: true, confirm: true },
        ],
      },
    ],
  },
];
