import type { ModuleDef } from "../types";

export const CYCLE_STATUSES = ["planned", "objectives_setting", "in_progress", "review", "closed"] as const;
export const OBJECTIVE_STATUSES = ["draft", "agreed", "in_progress", "achieved", "partially_achieved", "not_achieved", "cancelled"] as const;
export const REVIEW_STATUSES = ["draft", "submitted", "acknowledged", "contested", "final"] as const;
export const CASE_TYPES = ["warning", "observation", "procedure"] as const;
export const CASE_STATUSES = ["open", "hearing", "deliberation", "decided", "appealed", "closed", "dismissed"] as const;

/** Lot L11 : évaluations des performances (M12), discipline et distinctions (M14). */
export const performanceModules: ModuleDef[] = [
  {
    key: "performance",
    view: "performance.view",
    resources: [
      {
        key: "reviews", api: "/performance-reviews", label: "label", view: "performance.view", manage: "performance.manage",
        fields: [
          { name: "performance_cycle_id", type: "reference", source: "performance-cycles", required: true, createOnly: true },
          { name: "employee_id", type: "reference", source: "employees", required: true, createOnly: true },
          { name: "review_type", type: "select", options: "review_type", values: ["supervisor", "calibration"], required: true, createOnly: true, defaultValue: "supervisor" },
          { name: "reviewer_employee_id", type: "reference", source: "employees", help: true },
        ],
        columns: [
          { key: "employee", kind: "employee" }, { key: "cycle", kind: "ref", label: "performance_cycle_id" }, { key: "review_type", kind: "badge", options: "review_type" },
          { key: "reviewer", kind: "employee", label: "reviewer_employee_id" }, { key: "overall_score", kind: "number" }, { key: "overall_rating" },
          { key: "status", kind: "badge", options: "status" },
        ],
        filters: [
          { name: "performance_cycle_id", type: "reference", source: "performance-cycles" },
          { name: "employee_id", type: "reference", source: "employees" },
          { name: "status", type: "select", options: "status", values: REVIEW_STATUSES },
        ],
        actions: [
          { key: "submit", path: "submit", permission: "performance.manage", when: ["draft"], confirm: true },
          { key: "finalize", path: "finalize", permission: "performance.manage", when: ["submitted", "acknowledged", "contested"], confirm: true },
        ],
      },
      {
        key: "objectives", api: "/performance-objectives", label: "title", view: "performance.view", manage: "performance.manage",
        fields: [
          { name: "performance_cycle_id", type: "reference", source: "performance-cycles", required: true, createOnly: true },
          { name: "employee_id", type: "reference", source: "employees", createOnly: true, help: true },
          { name: "department_id", type: "reference", source: "departments", createOnly: true },
          { name: "title", type: "text", required: true, max: 255 },
          { name: "description", type: "textarea" },
          { name: "indicator", type: "text", max: 255 },
          { name: "target_value", type: "text", max: 100 },
          { name: "weight", type: "number", min: 0, step: 0.5 },
        ],
        columns: [
          { key: "title" }, { key: "employee", kind: "employee" }, { key: "department", kind: "ref", label: "department_id" }, { key: "indicator" },
          { key: "target_value" }, { key: "achieved_value" }, { key: "achievement_rate", kind: "number" }, { key: "weight", kind: "number" },
          { key: "status", kind: "badge", options: "status" },
        ],
        filters: [
          { name: "performance_cycle_id", type: "reference", source: "performance-cycles" },
          { name: "employee_id", type: "reference", source: "employees" },
          { name: "status", type: "select", options: "status", values: OBJECTIVE_STATUSES },
        ],
        actions: [
          { key: "agree", path: "agree", permission: "performance.manage", when: ["draft"] },
          { key: "assess", path: "assess", permission: "performance.manage", when: ["agreed", "in_progress", "achieved", "partially_achieved", "not_achieved"],
            fields: [
              { name: "achieved_value", type: "text", max: 100 },
              { name: "achievement_rate", type: "number", min: 0, max: 999, step: 1, required: true },
              { name: "status", type: "select", options: "status", values: ["achieved", "partially_achieved", "not_achieved"], required: true },
            ] },
          { key: "cancel", path: "cancel", permission: "performance.manage", when: ["draft", "agreed", "in_progress"], danger: true, confirm: true },
        ],
      },
      {
        key: "cycles", api: "/performance-cycles", label: "name", view: "performance.view", manage: "performance.manage",
        fields: [
          { name: "code", type: "text", required: true, max: 30 },
          { name: "name", type: "i18n", required: true },
          { name: "period_start", type: "date", required: true },
          { name: "period_end", type: "date", required: true },
          { name: "rating_scale_max", type: "number", min: 1, step: 1, help: true },
          { name: "rating_bands", type: "textarea", help: true },
        ],
        columns: [
          { key: "code" }, { key: "name", kind: "i18n" }, { key: "period_start", kind: "date" }, { key: "period_end", kind: "date" },
          { key: "rating_scale_max", kind: "number" }, { key: "rating_bands_label" }, { key: "reviews_count", kind: "number" }, { key: "status", kind: "badge", options: "status" },
        ],
        actions: [
          { key: "set_objectives", path: "objectives", permission: "performance.manage", when: ["planned"] },
          { key: "start", path: "start", permission: "performance.manage", when: ["planned", "objectives_setting"] },
          { key: "open_review", path: "review", permission: "performance.manage", when: ["in_progress"] },
          { key: "close", path: "close", permission: "performance.manage", when: ["review"], confirm: true },
        ],
      },
      {
        key: "criteria", api: "/performance-criteria", label: "name", view: "performance.view", manage: "performance.manage",
        fields: [
          { name: "code", type: "text", required: true, max: 30 },
          { name: "name", type: "i18n", required: true },
          { name: "description", type: "i18n_textarea" },
          { name: "default_weight", type: "number", min: 0, step: 0.5 },
          { name: "is_active", type: "checkbox", defaultValue: true },
        ],
        columns: [{ key: "code" }, { key: "name", kind: "i18n" }, { key: "default_weight", kind: "number" }, { key: "is_active", kind: "bool" }],
      },
    ],
  },
  {
    key: "discipline",
    view: "discipline.view",
    resources: [
      {
        key: "cases", api: "/disciplinary-cases", label: "case_number", view: "discipline.view", manage: "discipline.manage", deletable: false,
        fields: [
          { name: "employee_id", type: "reference", source: "employees", required: true, createOnly: true },
          { name: "case_type", type: "select", options: "case_type", values: CASE_TYPES, required: true, help: true },
          { name: "facts", type: "textarea", required: true },
          { name: "facts_date", type: "date" },
          { name: "opened_at", type: "date" },
          { name: "employee_defense", type: "textarea" },
        ],
        columns: [
          { key: "case_number" }, { key: "employee", kind: "employee" }, { key: "case_type", kind: "badge", options: "case_type" },
          { key: "opened_at", kind: "date" }, { key: "hearing_date", kind: "date" }, { key: "sanction" }, { key: "status", kind: "badge", options: "status" },
        ],
        filters: [
          { name: "employee_id", type: "reference", source: "employees" },
          { name: "case_type", type: "select", options: "case_type", values: CASE_TYPES },
          { name: "status", type: "select", options: "status", values: CASE_STATUSES },
        ],
        actions: [
          { key: "schedule_hearing", path: "hearing", permission: "discipline.manage", when: ["open", "hearing"], fields: [{ name: "hearing_date", type: "date", required: true }] },
          { key: "deliberate", path: "deliberate", permission: "discipline.manage", when: ["hearing"], fields: [{ name: "employee_defense", type: "textarea" }] },
          { key: "decide", path: "decisions", permission: "discipline.manage", when: ["open", "hearing", "deliberation", "appealed"],
            fields: [
              { name: "sanction_type_id", type: "reference", source: "ref:sanction_type", required: true },
              { name: "decision_reference", type: "text", required: true, max: 100 },
              { name: "decision_date", type: "date", required: true },
              { name: "authority", type: "text", required: true, max: 150 },
              { name: "effective_from", type: "date" },
              { name: "effective_to", type: "date" },
              { name: "payroll_impact", type: "checkbox", defaultValue: false, help: true },
            ] },
          { key: "appeal", path: "appeal", permission: "discipline.manage", when: ["decided"] },
          { key: "close", path: "close", permission: "discipline.manage", when: ["decided", "appealed"], confirm: true },
          { key: "dismiss", path: "dismiss", permission: "discipline.manage", when: ["open", "hearing", "deliberation"], danger: true, confirm: true },
        ],
      },
      {
        key: "awards", api: "/awards", label: "label", view: "discipline.view", manage: "discipline.manage",
        fields: [
          { name: "employee_id", type: "reference", source: "employees", required: true, createOnly: true },
          { name: "award_type_id", type: "reference", source: "ref:award_type", required: true },
          { name: "award_date", type: "date", required: true },
          { name: "authority", type: "text", max: 150 },
          { name: "reason", type: "textarea" },
        ],
        columns: [
          { key: "employee", kind: "employee" }, { key: "award_type", kind: "ref", label: "award_type_id" }, { key: "award_date", kind: "date" }, { key: "authority" },
        ],
        filters: [{ name: "employee_id", type: "reference", source: "employees" }],
      },
    ],
  },
];
