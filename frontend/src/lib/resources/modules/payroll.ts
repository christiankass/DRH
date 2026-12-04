import type { ModuleDef } from "../types";

export const COMPONENT_TYPES = ["base_salary", "bonus", "allowance", "benefit_in_kind", "deduction", "employee_contribution", "employer_contribution", "tax", "advance_recovery", "informational"] as const;
export const CALCULATION_METHODS = ["fixed_amount", "percentage", "grid_lookup", "bracket_scale", "per_unit", "formula", "manual_input"] as const;
export const RUN_TYPES = ["regular", "supplementary", "regularization", "final_settlement", "simulation"] as const;
export const PAYMENT_METHODS = ["bank_transfer", "mobile_money", "cash", "cheque"] as const;
const COMMENT_REQUIRED = [{ name: "comment", type: "textarea" as const, required: true }];

/** Lot L07 : paie intégrée (M09) et avantages (M10). Aucune règle officielle n'est pré-remplie. */
export const payrollModules: ModuleDef[] = [
  {
    key: "payroll",
    view: "payroll.view",
    pages: [{ key: "runs", href: "" }, { key: "batches", href: "/batches" }],
    resources: [
      {
        key: "periods", api: "/payroll-periods", label: "code", view: "payroll.view", manage: "payroll.prepare",
        fields: [
          { name: "code", type: "text", required: true, max: 20 },
          { name: "frequency", type: "select", options: "payroll_frequency", values: ["monthly", "off_cycle"], defaultValue: "monthly" },
          { name: "period_start", type: "date", required: true },
          { name: "period_end", type: "date", required: true },
          { name: "payment_date", type: "date" },
          { name: "attendance_cutoff_date", type: "date" },
        ],
        columns: [
          { key: "code" }, { key: "period_start", kind: "date" }, { key: "period_end", kind: "date" }, { key: "payment_date", kind: "date" },
          { key: "status", kind: "badge", options: "status" },
        ],
        filters: [{ name: "status", type: "select", options: "status", values: ["open", "locked", "closed"] }],
        actions: [
          { key: "lock", path: "lock", permission: "payroll.prepare", when: ["open"] },
          { key: "unlock", path: "unlock", permission: "payroll.prepare", when: ["locked"] },
        ],
      },
      {
        key: "adjustments", api: "/payroll-adjustments", label: "label", view: "payroll.view", manage: "payroll.prepare",
        fields: [
          { name: "employee_id", type: "reference", source: "employees", required: true, createOnly: true },
          { name: "payroll_component_id", type: "reference", source: "payroll-components", required: true },
          { name: "target_period_id", type: "reference", source: "payroll-periods", required: true, help: true },
          { name: "adjustment_type", type: "select", options: "adjustment_type", values: ["arrears", "correction", "recovery", "exceptional_bonus", "advance"], required: true },
          { name: "amount", type: "number", required: true, step: 0.01, help: true },
          { name: "currency", type: "reference", source: "currencies" },
          { name: "reason", type: "textarea", required: true },
        ],
        columns: [
          { key: "employee", kind: "employee" }, { key: "payroll_component", kind: "ref", label: "payroll_component_id" },
          { key: "adjustment_type", kind: "badge", options: "adjustment_type" }, { key: "amount", kind: "money" },
          { key: "target_period", kind: "ref", label: "target_period_id" }, { key: "status", kind: "badge", options: "status" },
        ],
        filters: [
          { name: "employee_id", type: "reference", source: "employees" }, { name: "target_period_id", type: "reference", source: "payroll-periods" },
          { name: "status", type: "select", options: "status", values: ["requested", "approved", "rejected", "applied", "cancelled"] },
        ],
        actions: [
          { key: "approve", path: "approve", permission: "payroll.approve", when: ["requested"] },
          { key: "reject", path: "reject", permission: "payroll.approve", when: ["requested"], danger: true, fields: COMMENT_REQUIRED },
          { key: "cancel", path: "cancel", permission: "payroll.prepare", when: ["requested", "approved"], danger: true, confirm: true },
        ],
      },
      {
        key: "components", api: "/payroll-components", label: "name", view: "payroll.view", manage: "payroll.configure", perPage: 500,
        fields: [
          { name: "code", type: "text", required: true, max: 30, help: true },
          { name: "name", type: "i18n", required: true },
          { name: "component_type", type: "select", options: "component_type", values: COMPONENT_TYPES, required: true, help: true },
          { name: "is_taxable", type: "checkbox", defaultValue: false },
          { name: "is_contributory", type: "checkbox", defaultValue: false },
          { name: "is_recurring", type: "checkbox", defaultValue: true },
          { name: "affects_net", type: "checkbox", defaultValue: true },
          { name: "display_order", type: "number", min: 0, max: 9999, defaultValue: 0 },
          { name: "accounting_code", type: "text", max: 30 },
          { name: "is_active", type: "checkbox", defaultValue: true },
        ],
        columns: [
          { key: "code" }, { key: "name", kind: "i18n" }, { key: "component_type", kind: "badge", options: "component_type" },
          { key: "is_taxable", kind: "bool" }, { key: "is_contributory", kind: "bool" }, { key: "payslip_section", kind: "badge", options: "payslip_section" },
          { key: "is_active", kind: "bool" },
        ],
        filters: [{ name: "component_type", type: "select", options: "component_type", values: COMPONENT_TYPES }],
      },
      {
        key: "rules", api: "/payroll-rules", label: "label", view: "payroll.view", manage: "payroll.configure", perPage: 200,
        fields: [
          { name: "payroll_component_id", type: "reference", source: "payroll-components", required: true, createOnly: true },
          { name: "calculation_method", type: "select", options: "calculation_method", values: CALCULATION_METHODS, required: true, help: true },
          { name: "calculation_sequence", type: "number", min: 1, max: 999, defaultValue: 100, help: true },
          { name: "valid_from", type: "date", required: true },
          { name: "valid_to", type: "date" },
          { name: "legal_reference", type: "text", max: 255 },
          { name: "param_amount", type: "number", step: 0.01 },
          { name: "param_rate", type: "number", step: 0.0001, help: true },
          { name: "param_base", type: "text", max: 500, help: true },
          { name: "param_brackets", type: "textarea", help: true },
          { name: "param_mode", type: "select", options: "bracket_mode", values: ["progressive", "flat"] },
          { name: "param_quantity_source", type: "select", options: "quantity_source", values: ["manual", "overtime_hours", "absent_days", "worked_days"] },
          { name: "param_unit_amount", type: "number", step: 0.01 },
          { name: "param_unit_base", type: "text", max: 500, help: true },
          { name: "param_divisor", type: "number", step: 0.01 },
          { name: "param_multiplier", type: "number", step: 0.01 },
          { name: "param_expression", type: "textarea", help: true },
          { name: "param_currency", type: "reference", source: "currencies", help: true },
          { name: "param_min_amount", type: "number", step: 0.01 },
          { name: "param_max_amount", type: "number", step: 0.01 },
          { name: "param_prorate", type: "checkbox", defaultValue: false, help: true },
          { name: "rounding_mode", type: "select", options: "rounding_mode", values: ["half_up", "half_even", "up", "down"], defaultValue: "half_up" },
          { name: "condition_contract_type_id", type: "reference", source: "contract-types", help: true },
          { name: "condition_job_grade_id", type: "reference", source: "job-grades" },
          { name: "condition_job_category_id", type: "reference", source: "job-categories" },
          { name: "condition_department_id", type: "reference", source: "departments" },
          { name: "condition_site_id", type: "reference", source: "sites" },
          { name: "condition_sex", type: "select", options: "sex", values: ["M", "F"] },
          { name: "condition_min_service_years", type: "number", min: 0, max: 60 },
        ],
        columns: [
          { key: "payroll_component", kind: "ref", label: "payroll_component_id" }, { key: "version", kind: "number" },
          { key: "calculation_method", kind: "badge", options: "calculation_method" }, { key: "calculation_sequence", kind: "number" },
          { key: "valid_from", kind: "date" }, { key: "valid_to", kind: "date" }, { key: "status", kind: "badge", options: "status" },
        ],
        filters: [
          { name: "payroll_component_id", type: "reference", source: "payroll-components" },
          { name: "status", type: "select", options: "status", values: ["draft", "active", "retired"] },
        ],
        actions: [
          { key: "approve", path: "approve", permission: "payroll.configure", when: ["draft"] },
          { key: "new_version", path: "new-version", permission: "payroll.configure", when: ["active", "retired"], fields: [{ name: "valid_from", type: "date", required: true }] },
          { key: "retire", path: "retire", permission: "payroll.configure", when: ["active"], danger: true, fields: [{ name: "valid_to", type: "date" }] },
        ],
      },
      {
        key: "grids", api: "/salary-grids", label: "name", view: "payroll.view", manage: "payroll.configure",
        fields: [
          { name: "code", type: "text", required: true, max: 30 },
          { name: "name", type: "i18n", required: true },
          { name: "currency", type: "reference", source: "currencies", required: true },
          { name: "valid_from", type: "date", required: true },
          { name: "valid_to", type: "date" },
          { name: "legal_reference", type: "text", max: 255, help: true },
        ],
        columns: [
          { key: "code" }, { key: "name", kind: "i18n" }, { key: "currency" }, { key: "valid_from", kind: "date" }, { key: "valid_to", kind: "date" },
          { key: "scales_count", kind: "number" }, { key: "status", kind: "badge", options: "status" },
        ],
        actions: [
          { key: "approve", path: "approve", permission: "payroll.configure", when: ["draft"], confirm: true },
          { key: "retire", path: "retire", permission: "payroll.configure", when: ["active"], danger: true, fields: [{ name: "valid_to", type: "date" }] },
        ],
      },
      {
        key: "scales", api: "/salary-scales", label: "label", view: "payroll.view", manage: "payroll.configure", perPage: 500,
        fields: [
          { name: "salary_grid_id", type: "reference", source: "salary-grids", required: true, createOnly: true },
          { name: "job_grade_id", type: "reference", source: "job-grades", required: true },
          { name: "step", type: "number", min: 1, max: 99, defaultValue: 1 },
          { name: "base_amount", type: "number", required: true, min: 0, step: 0.01 },
        ],
        columns: [
          { key: "salary_grid", kind: "ref", label: "salary_grid_id" }, { key: "job_grade", kind: "ref", label: "job_grade_id" },
          { key: "step", kind: "number" }, { key: "base_amount", kind: "money" },
        ],
        filters: [{ name: "salary_grid_id", type: "reference", source: "salary-grids" }, { name: "job_grade_id", type: "reference", source: "job-grades" }],
      },
      {
        key: "rates", api: "/currency-rates", label: "label", view: "payroll.view", manage: "payroll.configure",
        fields: [
          { name: "base_currency", type: "reference", source: "currencies", required: true },
          { name: "quote_currency", type: "reference", source: "currencies", required: true },
          { name: "rate", type: "number", required: true, min: 0, step: 0.000001, help: true },
          { name: "rate_date", type: "date", required: true },
          { name: "source", type: "text", max: 100 },
        ],
        columns: [{ key: "rate_date", kind: "date" }, { key: "base_currency" }, { key: "quote_currency" }, { key: "rate", kind: "number" }, { key: "source" }],
      },
      {
        key: "payment-methods", api: "/employee-payment-methods", label: "label", view: "payroll.view", manage: "payroll.prepare",
        fields: [
          { name: "employee_id", type: "reference", source: "employees", required: true, createOnly: true },
          { name: "method", type: "select", options: "payment_method", values: PAYMENT_METHODS, required: true },
          { name: "provider_name", type: "text", max: 100 },
          { name: "account_holder_name", type: "text", max: 150 },
          { name: "account_number", type: "text", max: 64, help: true },
          { name: "currency", type: "reference", source: "currencies" },
          { name: "valid_from", type: "date" },
        ],
        columns: [
          { key: "employee", kind: "employee" }, { key: "method", kind: "badge", options: "payment_method" }, { key: "provider_name" },
          { key: "account_number_masked" }, { key: "is_default", kind: "bool" }, { key: "verified", kind: "bool" },
        ],
        filters: [{ name: "employee_id", type: "reference", source: "employees" }, { name: "unverified", type: "checkbox" }],
        actions: [{ key: "verify", path: "verify", permission: "payroll.approve" }],
      },
    ],
  },
  {
    key: "benefits",
    view: "benefits.view",
    resources: [
      {
        key: "compensations", api: "/employee-compensations", label: "label", view: "benefits.view", manage: "benefits.manage",
        fields: [
          { name: "employee_id", type: "reference", source: "employees", required: true, createOnly: true },
          { name: "payroll_component_id", type: "reference", source: "payroll-components", required: true, help: true },
          { name: "amount", type: "number", step: 0.01, help: true },
          { name: "rate", type: "number", step: 0.0001 },
          { name: "quantity", type: "number", step: 0.01 },
          { name: "currency", type: "reference", source: "currencies" },
          { name: "start_date", type: "date", required: true },
          { name: "end_date", type: "date" },
          { name: "source", type: "select", options: "compensation_source", values: ["decision", "contract", "grid", "mission", "manual", "import"], defaultValue: "decision" },
          { name: "decision_reference", type: "text", max: 100 },
        ],
        columns: [
          { key: "employee", kind: "employee" }, { key: "payroll_component", kind: "ref", label: "payroll_component_id" },
          { key: "amount", kind: "money" }, { key: "start_date", kind: "date" }, { key: "end_date", kind: "date" },
          { key: "status", kind: "badge", options: "status" },
        ],
        filters: [
          { name: "employee_id", type: "reference", source: "employees" }, { name: "payroll_component_id", type: "reference", source: "payroll-components" },
          { name: "status", type: "select", options: "status", values: ["pending", "active", "ended", "cancelled"] },
        ],
        actions: [
          { key: "approve", path: "approve", permission: "benefits.manage", when: ["pending"] },
          { key: "end", path: "end", permission: "benefits.manage", when: ["active"], fields: [{ name: "end_date", type: "date", required: true }] },
          { key: "cancel", path: "cancel", permission: "benefits.manage", when: ["pending"], danger: true, confirm: true },
        ],
      },
    ],
  },
];
