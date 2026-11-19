/**
 * Référentiels de structure (M02, lot L02) décrits une seule fois : champs des formulaires,
 * colonnes des listes et corps envoyés à l'API. Les libellés sont des clés de traduction
 * (structure.fields.<name>, structure.options.<option>.<value>).
 */
export type FieldDef =
  | { name: string; type: "text" | "date" | "textarea"; required?: boolean; max?: number }
  | { name: string; type: "number"; required?: boolean; min?: number; max?: number; defaultValue?: number }
  | { name: string; type: "i18n" | "i18n_textarea"; required?: boolean }
  | { name: string; type: "checkbox"; defaultValue?: boolean }
  /** Liste fixe : valeurs traduites par structure.options.<options>.<valeur>. */
  | { name: string; type: "select"; options: string; values: readonly string[]; required?: boolean; defaultValue?: string }
  /** Liste issue d'un autre référentiel de l'institution, ou du référentiel national des provinces. */
  | { name: string; type: "reference"; resource: ResourceKey | "provinces"; required?: boolean; exclude?: "self" };

export type ColumnDef = { key: string; kind?: "text" | "i18n" | "badge" | "bool" | "number" | "ref" | "date"; options?: string };

export type ResourceDef = {
  key: ResourceKey;
  api: string;
  /** Champ portant le libellé affiché. */
  label: "name" | "title";
  fields: FieldDef[];
  columns: ColumnDef[];
};

export type ResourceKey = "sites" | "unit-types" | "departments" | "job-categories" | "job-grades" | "positions";

export const SITE_TYPES = ["head_office", "provincial_office", "office", "laboratory", "hospital", "emergency_center", "warehouse", "other"] as const;
export const POSITION_STATUSES = ["planned", "active", "frozen", "closed"] as const;

export const resources: Record<ResourceKey, ResourceDef> = {
  sites: {
    key: "sites", api: "/sites", label: "name",
    fields: [
      { name: "code", type: "text", required: true, max: 30 },
      { name: "name", type: "i18n", required: true },
      { name: "site_type", type: "select", options: "site_type", values: SITE_TYPES, defaultValue: "office" },
      { name: "province_id", type: "reference", resource: "provinces" },
      { name: "city", type: "text", max: 100 },
      { name: "address", type: "textarea" },
      { name: "timezone", type: "text", max: 50 },
      { name: "is_active", type: "checkbox", defaultValue: true },
    ],
    columns: [{ key: "code" }, { key: "name", kind: "i18n" }, { key: "site_type", kind: "badge", options: "site_type" }, { key: "province_id", kind: "ref" }, { key: "city" }, { key: "is_active", kind: "bool" }],
  },
  "unit-types": {
    key: "unit-types", api: "/org-unit-types", label: "name",
    fields: [
      { name: "code", type: "text", required: true, max: 30 },
      { name: "name", type: "i18n", required: true },
      { name: "hierarchy_level", type: "number", required: true, min: 1, max: 10, defaultValue: 1 },
    ],
    columns: [{ key: "hierarchy_level", kind: "number" }, { key: "code" }, { key: "name", kind: "i18n" }, { key: "units_count", kind: "number" }],
  },
  departments: {
    key: "departments", api: "/departments", label: "name",
    fields: [
      { name: "code", type: "text", required: true, max: 30 },
      { name: "name", type: "i18n", required: true },
      { name: "short_name", type: "text", max: 50 },
      { name: "org_unit_type_id", type: "reference", resource: "unit-types", required: true },
      { name: "parent_id", type: "reference", resource: "departments", exclude: "self" },
      { name: "site_id", type: "reference", resource: "sites" },
      { name: "valid_from", type: "date" },
    ],
    columns: [{ key: "code" }, { key: "name", kind: "i18n" }, { key: "org_unit_type", kind: "ref" }, { key: "parent_id", kind: "ref" }, { key: "positions_count", kind: "number" }, { key: "valid_from", kind: "date" }],
  },
  "job-categories": {
    key: "job-categories", api: "/job-categories", label: "name",
    fields: [
      { name: "code", type: "text", required: true, max: 30 },
      { name: "name", type: "i18n", required: true },
      { name: "sort_order", type: "number", min: 0, defaultValue: 0 },
    ],
    columns: [{ key: "sort_order", kind: "number" }, { key: "code" }, { key: "name", kind: "i18n" }, { key: "grades_count", kind: "number" }],
  },
  "job-grades": {
    key: "job-grades", api: "/job-grades", label: "name",
    fields: [
      { name: "code", type: "text", required: true, max: 30 },
      { name: "name", type: "i18n", required: true },
      { name: "job_category_id", type: "reference", resource: "job-categories" },
      { name: "rank_order", type: "number", min: 0, defaultValue: 0 },
      { name: "is_active", type: "checkbox", defaultValue: true },
    ],
    columns: [{ key: "rank_order", kind: "number" }, { key: "code" }, { key: "name", kind: "i18n" }, { key: "job_category_id", kind: "ref" }, { key: "is_active", kind: "bool" }],
  },
  positions: {
    key: "positions", api: "/positions", label: "title",
    fields: [
      { name: "code", type: "text", required: true, max: 30 },
      { name: "title", type: "i18n", required: true },
      { name: "department_id", type: "reference", resource: "departments", required: true },
      { name: "job_grade_id", type: "reference", resource: "job-grades" },
      { name: "budgeted_headcount", type: "number", min: 0, defaultValue: 1 },
      { name: "status", type: "select", options: "position_status", values: POSITION_STATUSES, defaultValue: "active" },
      { name: "is_unit_head", type: "checkbox", defaultValue: false },
      { name: "description", type: "i18n_textarea" },
    ],
    columns: [{ key: "code" }, { key: "title", kind: "i18n" }, { key: "department", kind: "ref" }, { key: "job_grade", kind: "ref" }, { key: "budgeted_headcount", kind: "number" }, { key: "occupied", kind: "number" }, { key: "vacancies", kind: "number" }, { key: "status", kind: "badge", options: "position_status" }],
  },
};

export const resourceKeys = Object.keys(resources) as ResourceKey[];

export function isResourceKey(v: string): v is ResourceKey {
  return (resourceKeys as string[]).includes(v);
}

/** Corps JSON envoyé à l'API à partir des champs du formulaire. */
export function bodyFrom(def: ResourceDef, form: FormData): Record<string, unknown> {
  const out: Record<string, unknown> = {};
  const str = (n: string) => {
    const v = form.get(n);
    return typeof v === "string" && v.trim() !== "" ? v.trim() : null;
  };
  for (const f of def.fields) {
    switch (f.type) {
      case "i18n":
      case "i18n_textarea": {
        const fr = str(`${f.name}.fr`);
        const en = str(`${f.name}.en`);
        out[f.name] = fr || en ? { ...(fr ? { fr } : {}), ...(en ? { en } : {}) } : null;
        break;
      }
      case "checkbox":
        out[f.name] = form.get(f.name) === "1";
        break;
      case "number": {
        const v = str(f.name);
        if (v !== null) out[f.name] = Number(v);
        break;
      }
      case "date": {
        const v = str(f.name);
        if (v !== null) out[f.name] = v;
        break;
      }
      default:
        out[f.name] = str(f.name);
    }
  }
  // Un libellé facultatif vide est envoyé comme null ; un libellé obligatoire vide est laissé à la validation.
  return out;
}
