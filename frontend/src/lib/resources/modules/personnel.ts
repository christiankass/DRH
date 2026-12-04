import type { ModuleDef } from "../types";
import { workflowResources } from "./leave";

export const DOCUMENT_CATEGORIES = ["identity", "education", "contract", "decision", "payroll", "mission", "attendance", "discipline", "training", "recruitment", "other"] as const;
export const CONFIDENTIALITY = ["public", "internal", "confidential", "restricted"] as const;
export const REFERENCE_DOMAINS = ["administrative_situation", "id_document_type", "marital_status", "relationship", "sanction_type", "award_type",
  "exit_reason", "mission_expense_type", "training_domain", "benefit_type", "absence_reason", "overtime_type"] as const;

/** Lot L03 : documents (M16) et paramètres (M01). Les dossiers agents ont leurs propres écrans. */
export const personnelModules: ModuleDef[] = [
  {
    key: "documents",
    view: "documents.view",
    pages: [
      { key: "library", href: "" },
      { key: "missing", href: "missing" },
    ],
    resources: [
      {
        key: "types", api: "/document-types", label: "name", view: "documents.view", manage: "documents.manage", perPage: 500,
        fields: [
          { name: "code", type: "text", required: true, max: 50 },
          { name: "name", type: "i18n", required: true },
          { name: "category", type: "select", options: "document_category", values: DOCUMENT_CATEGORIES, required: true, defaultValue: "other" },
          { name: "confidentiality", type: "select", options: "confidentiality", values: CONFIDENTIALITY, required: true, defaultValue: "internal" },
          { name: "retention_years", type: "number", min: 1, max: 200, help: true },
          { name: "is_required_for_employee", type: "checkbox", defaultValue: false, help: true },
          { name: "has_expiry", type: "checkbox", defaultValue: false },
        ],
        columns: [
          { key: "code" }, { key: "name", kind: "i18n" }, { key: "category", kind: "badge", options: "document_category" },
          { key: "confidentiality", kind: "badge", options: "confidentiality" }, { key: "is_required_for_employee", kind: "bool" },
          { key: "has_expiry", kind: "bool" }, { key: "is_national", kind: "bool" },
        ],
        filters: [{ name: "category", type: "select", options: "document_category", values: DOCUMENT_CATEGORIES }],
      },
    ],
  },
  {
    key: "settings",
    view: "settings.manage",
    pages: [{ key: "parameters", href: "" }],
    resources: [
      {
        key: "reference-values", api: "/reference-values", label: "label", view: "settings.manage", manage: "settings.manage", perPage: 500,
        fields: [
          { name: "domain", type: "select", options: "reference_domain", values: REFERENCE_DOMAINS, required: true, createOnly: true },
          { name: "code", type: "text", required: true, max: 50 },
          { name: "label", type: "i18n", required: true },
          { name: "sort_order", type: "number", min: 0, defaultValue: 0 },
          { name: "is_active", type: "checkbox", defaultValue: true },
        ],
        columns: [
          { key: "domain", kind: "badge", options: "reference_domain" }, { key: "code" }, { key: "label", kind: "i18n" },
          { key: "sort_order", kind: "number" }, { key: "is_active", kind: "bool" }, { key: "is_national", kind: "bool" },
        ],
        filters: [{ name: "domain", type: "select", options: "reference_domain", values: REFERENCE_DOMAINS }],
      },
      ...workflowResources,
    ],
  },
];
