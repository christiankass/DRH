import type { ModuleDef } from "../types";

export const MISSION_TYPES = ["domestic", "international", "emergency_deployment"] as const;
export const MISSION_STATUSES = ["draft", "submitted", "approved", "rejected", "in_progress", "completed", "closed", "cancelled"] as const;
export const SETTLEMENT_STATUSES = ["pending", "justified", "settled", "refund_due"] as const;
export const EXPENSE_CATEGORIES = ["transport", "accommodation", "meals", "per_diem", "communication", "other"] as const;
export const EXPENSE_STATUSES = ["submitted", "accepted", "rejected"] as const;
export const EXIT_TYPES = ["resignation", "end_of_contract", "dismissal", "retirement", "death", "permanent_transfer", "other"] as const;
export const EXIT_STATUSES = ["initiated", "validated", "settled", "archived", "cancelled"] as const;
export const RETIREMENT_BASES = ["age", "length_of_service", "invalidity", "early", "other"] as const;

/** Lot L12 : missions (M13), départs et retraites (M15). */
export const missionModules: ModuleDef[] = [
  {
    key: "missions",
    view: "missions.view",
    resources: [
      {
        key: "orders", api: "/missions", label: "label", view: "missions.view", manage: "missions.manage",
        fields: [
          { name: "purpose", type: "textarea", required: true },
          { name: "mission_type", type: "select", options: "mission_type", values: MISSION_TYPES, required: true, defaultValue: "domestic" },
          { name: "destination_text", type: "text", required: true, max: 255 },
          { name: "destination_province_id", type: "reference", source: "provinces" },
          { name: "departure_date", type: "date", required: true },
          { name: "return_date", type: "date", required: true },
          { name: "transport_mode", type: "text", max: 30 },
          { name: "funding_source", type: "text", max: 150 },
          { name: "budget_line", type: "text", max: 60 },
          { name: "requesting_department_id", type: "reference", source: "departments" },
        ],
        columns: [
          { key: "reference_number" }, { key: "destination_text" }, { key: "participant_names", label: "participants" },
          { key: "departure_date", kind: "date" }, { key: "return_date", kind: "date" }, { key: "mission_type", kind: "badge", options: "mission_type" },
          { key: "status", kind: "badge", options: "status" },
        ],
        filters: [
          { name: "employee_id", type: "reference", source: "employees" },
          { name: "mission_type", type: "select", options: "mission_type", values: MISSION_TYPES },
          { name: "status", type: "select", options: "status", values: MISSION_STATUSES },
        ],
        actions: [
          { key: "submit", path: "submit", permission: "missions.manage", when: ["draft"], confirm: true },
          { key: "approve", path: "approve", permission: "missions.approve", when: ["submitted"], fields: [{ name: "comment", type: "textarea" }] },
          { key: "return", path: "send-back", permission: "missions.approve", when: ["submitted"], fields: [{ name: "comment", type: "textarea", required: true }] },
          { key: "reject", path: "reject", permission: "missions.approve", when: ["submitted"], danger: true, fields: [{ name: "comment", type: "textarea", required: true }] },
          { key: "start", path: "start", permission: "missions.manage", when: ["approved"] },
          { key: "complete", path: "complete", permission: "missions.manage", when: ["in_progress"] },
          { key: "close", path: "close", permission: "missions.manage", when: ["completed"], confirm: true },
          { key: "cancel", path: "cancel", permission: "missions.manage", when: ["draft", "submitted", "approved"], danger: true, confirm: true },
        ],
      },
      {
        key: "participants", api: "/mission-participants", label: "label", view: "missions.view", manage: "missions.manage",
        fields: [
          { name: "mission_id", type: "reference", source: "missions", required: true, createOnly: true },
          { name: "employee_id", type: "reference", source: "employees", required: true, createOnly: true },
          { name: "role", type: "text", max: 60 },
          { name: "daily_allowance", type: "number", min: 0, step: 0.01, help: true },
          { name: "allowance_days", type: "number", min: 0, step: 0.5 },
          { name: "currency", type: "reference", source: "currencies", help: true },
          { name: "advance_amount", type: "number", min: 0, step: 0.01 },
          { name: "advance_paid_at", type: "date" },
          { name: "settlement_status", type: "select", options: "settlement_status", values: SETTLEMENT_STATUSES },
        ],
        columns: [
          { key: "employee", kind: "employee" }, { key: "mission", kind: "ref", label: "mission_id" }, { key: "role" },
          { key: "allowance_total", kind: "number" }, { key: "advance_amount", kind: "number" }, { key: "currency" },
          { key: "settlement_status", kind: "badge", options: "settlement_status" },
        ],
        filters: [
          { name: "mission_id", type: "reference", source: "missions" },
          { name: "employee_id", type: "reference", source: "employees" },
          { name: "settlement_status", type: "select", options: "settlement_status", values: SETTLEMENT_STATUSES },
        ],
      },
      {
        key: "expenses", api: "/mission-expenses", label: "label", view: "missions.view", manage: "missions.manage",
        fields: [
          { name: "mission_participant_id", type: "reference", source: "mission-participants", required: true, createOnly: true },
          { name: "expense_category", type: "select", options: "expense_category", values: EXPENSE_CATEGORIES, required: true },
          { name: "expense_date", type: "date" },
          { name: "amount", type: "number", min: 0.01, step: 0.01, required: true },
          { name: "currency", type: "reference", source: "currencies", required: true },
          { name: "description", type: "textarea" },
        ],
        columns: [
          { key: "mission", kind: "ref", label: "mission_id" }, { key: "employee", kind: "employee" }, { key: "expense_category", kind: "badge", options: "expense_category" },
          { key: "expense_date", kind: "date" }, { key: "amount", kind: "number" }, { key: "currency" }, { key: "status", kind: "badge", options: "status" },
        ],
        filters: [
          { name: "mission_id", type: "reference", source: "missions" },
          { name: "status", type: "select", options: "status", values: EXPENSE_STATUSES },
        ],
        actions: [
          { key: "accept", path: "accept", permission: "missions.manage", when: ["submitted"] },
          { key: "reject", path: "reject", permission: "missions.manage", when: ["submitted"], danger: true, confirm: true },
        ],
      },
      {
        key: "reports", api: "/mission-reports", label: "label", view: "missions.view", manage: "missions.manage",
        fields: [
          { name: "mission_id", type: "reference", source: "missions", required: true, createOnly: true },
          { name: "submitted_by_employee_id", type: "reference", source: "employees", required: true, createOnly: true },
          { name: "summary", type: "textarea", required: true },
        ],
        columns: [
          { key: "mission", kind: "ref", label: "mission_id" }, { key: "author", kind: "employee", label: "submitted_by_employee_id" },
          { key: "submitted_at", kind: "datetime" }, { key: "accepted_at", kind: "datetime" }, { key: "status", kind: "badge", options: "status" },
        ],
        filters: [{ name: "mission_id", type: "reference", source: "missions" }],
        actions: [{ key: "accept", path: "accept", permission: "missions.manage", when: ["submitted"] }],
      },
    ],
  },
  {
    key: "exits",
    view: "exits.view",
    pages: [{ key: "forecast", href: "" }],
    resources: [
      {
        key: "records", api: "/employee-exits", label: "label", view: "exits.view", manage: "exits.manage", deletable: false,
        fields: [
          { name: "employee_id", type: "reference", source: "employees", required: true, createOnly: true },
          { name: "exit_type", type: "select", options: "exit_type", values: EXIT_TYPES, required: true },
          { name: "notice_date", type: "date" },
          { name: "effective_date", type: "date", required: true, help: true },
          { name: "reason", type: "textarea" },
          { name: "decision_reference", type: "text", max: 100 },
          { name: "retirement_basis", type: "select", options: "retirement_basis", values: RETIREMENT_BASES, help: true },
          { name: "pension_body", type: "text", max: 150 },
          { name: "pension_file_reference", type: "text", max: 100 },
          { name: "retirement_notes", type: "textarea" },
        ],
        columns: [
          { key: "employee", kind: "employee" }, { key: "exit_type", kind: "badge", options: "exit_type" }, { key: "effective_date", kind: "date" },
          { key: "decision_reference" }, { key: "service_years", kind: "number" }, { key: "is_effective", kind: "bool" },
          { key: "status", kind: "badge", options: "status" },
        ],
        filters: [
          { name: "employee_id", type: "reference", source: "employees" },
          { name: "exit_type", type: "select", options: "exit_type", values: EXIT_TYPES },
          { name: "status", type: "select", options: "status", values: EXIT_STATUSES },
        ],
        actions: [
          { key: "validate", path: "validate", permission: "exits.manage", when: ["initiated"], confirm: true },
          { key: "settle", path: "settle", permission: "exits.manage", when: ["validated"] },
          { key: "archive", path: "archive", permission: "exits.manage", when: ["validated", "settled"], confirm: true },
          { key: "cancel", path: "cancel", permission: "exits.manage", when: ["initiated", "validated"], danger: true, confirm: true },
        ],
      },
    ],
  },
];
