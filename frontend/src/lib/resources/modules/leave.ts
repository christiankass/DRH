import type { ModuleDef, ResourceDef } from "../types";

export const LEAVE_STATUSES = ["draft", "submitted", "in_review", "approved", "rejected", "cancelled", "interrupted"] as const;
export const LEAVE_CATEGORIES = ["annual", "circumstantial", "maternity", "paternity", "sick", "exceptional_permission", "authorized_absence", "unpaid", "other"] as const;

/** Lot L06 : congés et permissions (M08). */
export const leaveModules: ModuleDef[] = [
  {
    key: "leave",
    view: "leave.view",
    pages: [{ key: "balances", href: "" }],
    resources: [
      {
        key: "requests", api: "/leave-requests", label: "label", view: "leave.view", manage: "leave.manage",
        fields: [
          { name: "employee_id", type: "reference", source: "employees", required: true, createOnly: true },
          { name: "leave_type_id", type: "reference", source: "leave-types", required: true },
          { name: "start_date", type: "date", required: true },
          { name: "end_date", type: "date", required: true },
          { name: "start_half_day", type: "checkbox", defaultValue: false },
          { name: "end_half_day", type: "checkbox", defaultValue: false },
          { name: "interim_employee_id", type: "reference", source: "employees" },
          { name: "reason", type: "textarea" },
        ],
        columns: [
          { key: "reference_number" }, { key: "employee", kind: "employee" }, { key: "leave_type", kind: "ref", label: "leave_type_id" },
          { key: "start_date", kind: "date" }, { key: "end_date", kind: "date" }, { key: "days_requested", kind: "number" },
          { key: "status", kind: "badge", options: "status" },
        ],
        filters: [
          { name: "employee_id", type: "reference", source: "employees" }, { name: "leave_type_id", type: "reference", source: "leave-types" },
          { name: "department_id", type: "reference", source: "departments" },
          { name: "status", type: "select", options: "status", values: LEAVE_STATUSES }, { name: "from", type: "date" }, { name: "to", type: "date" },
        ],
        actions: [
          { key: "submit", path: "submit", permission: "leave.manage", when: ["draft"] },
          { key: "approve", path: "approve", permission: "leave.approve", when: ["submitted", "in_review"], fields: [{ name: "comment", type: "textarea" }] },
          { key: "return", path: "return", permission: "leave.approve", when: ["submitted", "in_review"], fields: [{ name: "comment", type: "textarea", required: true }] },
          { key: "reject", path: "reject", permission: "leave.approve", when: ["submitted", "in_review"], danger: true, fields: [{ name: "comment", type: "textarea", required: true }] },
          { key: "interrupt", path: "interrupt", permission: "leave.manage", when: ["approved"], fields: [{ name: "actual_return_date", type: "date", required: true }, { name: "comment", type: "textarea" }] },
          { key: "cancel", path: "cancel", permission: "leave.manage", when: ["draft", "submitted", "in_review", "approved"], danger: true, confirm: true },
        ],
      },
      {
        key: "types", api: "/leave-types", label: "name", view: "leave.view", manage: "leave.manage", perPage: 500,
        fields: [
          { name: "code", type: "text", required: true, max: 30 },
          { name: "name", type: "i18n", required: true },
          { name: "category", type: "select", options: "leave_category", values: LEAVE_CATEGORIES, required: true },
          { name: "accrual_method", type: "select", options: "accrual_method", values: ["none", "annual_grant", "monthly_accrual", "per_event", "manual"], defaultValue: "manual", help: true },
          { name: "entitlement_days", type: "number", min: 0, max: 366, step: 0.5, help: true },
          { name: "day_count_method", type: "select", options: "day_count_method", values: ["working_days", "calendar_days"], defaultValue: "working_days" },
          { name: "max_consecutive_days", type: "number", min: 0.5, max: 366, step: 0.5 },
          { name: "max_carry_over_days", type: "number", min: 0, max: 366, step: 0.5, help: true },
          { name: "min_service_months", type: "number", min: 0, max: 600 },
          { name: "eligible_sex", type: "select", options: "sex", values: ["M", "F"] },
          { name: "workflow_definition_id", type: "reference", source: "workflow-definitions", help: true },
          { name: "is_paid", type: "checkbox", defaultValue: true },
          { name: "tracks_balance", type: "checkbox", defaultValue: true },
          { name: "requires_document", type: "checkbox", defaultValue: false },
          { name: "allows_half_day", type: "checkbox", defaultValue: true },
          { name: "is_active", type: "checkbox", defaultValue: true },
        ],
        columns: [
          { key: "code" }, { key: "name", kind: "i18n" }, { key: "category", kind: "badge", options: "leave_category" },
          { key: "entitlement_days", kind: "number" }, { key: "day_count_method", kind: "badge", options: "day_count_method" },
          { key: "tracks_balance", kind: "bool" }, { key: "workflow_definition", kind: "ref", label: "workflow_definition_id" }, { key: "is_active", kind: "bool" },
        ],
      },
    ],
  },
];

/** Circuits de validation, rangés dans les paramètres (M01). */
export const workflowResources: ResourceDef[] = [
  {
    key: "workflows", api: "/workflow-definitions", label: "name", view: "settings.manage", manage: "settings.manage", perPage: 500,
    fields: [
      { name: "code", type: "text", required: true, max: 60 },
      { name: "name", type: "i18n", required: true },
      { name: "subject_type", type: "select", options: "subject_type", values: ["leave_request", "mission", "career_event", "attendance_adjustment", "application"], required: true, createOnly: true },
      { name: "condition_leave_type_id", type: "reference", source: "leave-types", help: true },
      { name: "condition_min_days", type: "number", min: 0, step: 0.5 },
      { name: "condition_max_days", type: "number", min: 0, step: 0.5 },
      { name: "is_active", type: "checkbox", defaultValue: true },
    ],
    columns: [
      { key: "code" }, { key: "name", kind: "i18n" }, { key: "subject_type", kind: "badge", options: "subject_type" },
      { key: "steps_count", kind: "number" }, { key: "is_active", kind: "bool" },
    ],
  },
  {
    key: "workflow-steps", api: "/workflow-steps", label: "name", view: "settings.manage", manage: "settings.manage", perPage: 500,
    fields: [
      { name: "workflow_definition_id", type: "reference", source: "workflow-definitions", required: true, createOnly: true },
      { name: "step_order", type: "number", required: true, min: 1, max: 20 },
      { name: "name", type: "i18n", required: true },
      { name: "approver_type", type: "select", options: "approver_type", values: ["supervisor", "unit_head", "role", "user"], required: true, help: true },
      { name: "approver_role_id", type: "reference", source: "roles" },
      { name: "action_kind", type: "select", options: "action_kind", values: ["opinion", "control", "decision"], defaultValue: "decision" },
      { name: "sla_hours", type: "number", min: 1, max: 8760 },
    ],
    columns: [
      { key: "workflow_definition", kind: "ref", label: "workflow_definition_id" }, { key: "step_order", kind: "number" }, { key: "name", kind: "i18n" },
      { key: "approver_type", kind: "badge", options: "approver_type" }, { key: "action_kind", kind: "badge", options: "action_kind" },
    ],
    filters: [{ name: "workflow_definition_id", type: "reference", source: "workflow-definitions" }],
  },
];
