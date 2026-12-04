import "server-only";
import { api, ApiError } from "../api";
import type { FieldDef, FilterDef, Option, OptionSource, RefOptions } from "./types";

type Row = Record<string, unknown> & { id: string };

/** Point d'API de chaque liste de choix. */
const SOURCES: Record<string, string> = {
  departments: "/departments?per_page=500",
  sites: "/sites?per_page=500",
  positions: "/positions?per_page=500",
  "job-grades": "/job-grades?per_page=500",
  "job-categories": "/job-categories?per_page=500",
  "unit-types": "/org-unit-types?per_page=500",
  provinces: "/provinces",
  employees: "/employees/lookup",
  "document-types": "/document-types?per_page=500",
  "contract-types": "/contract-types?per_page=500",
  "work-schedules": "/work-schedules?per_page=500",
  "work-shifts": "/work-shifts?per_page=500",
  teams: "/teams?per_page=500",
  "leave-types": "/leave-types?per_page=500",
  "salary-grids": "/salary-grids?per_page=500",
  "payroll-components": "/payroll-components?per_page=500",
  "payroll-periods": "/payroll-periods?per_page=500",
  "benefit-plans": "/benefit-plans?per_page=500",
  "recruitment-offers": "/recruitment-offers?per_page=500",
  "recruitment-plans": "/recruitment-plans?per_page=500",
  "recruitment-needs": "/recruitment-needs?per_page=500&status=validated",
  candidates: "/candidates?per_page=500",
  applications: "/applications?per_page=500",
  competencies: "/competencies?per_page=500",
  "training-programs": "/training-programs?per_page=500",
  "training-sessions": "/training-sessions?per_page=500",
  "performance-cycles": "/performance-cycles?per_page=500",
  missions: "/missions?per_page=500",
  "mission-participants": "/mission-participants?per_page=500",
  "attendance-devices": "/attendance-devices?per_page=500",
  "edge-nodes": "/edge-nodes?per_page=500",
  roles: "/roles",
  "workflow-definitions": "/workflow-definitions?per_page=500",
  currencies: "/currencies",
};

function labelOf(source: OptionSource, r: Row): string {
  if (source === "employees") return `${r.employee_number} · ${r.full_name}`;
  if (source === "recruitment-offers") return `${r.reference_number} · ${r.title_display}`;
  if (source === "provinces" || source === "currencies") return String(r.name_display ?? r.code);
  if (source === "work-shifts") {
    const schedule = r.work_schedule as { code?: string } | null;
    return `${schedule?.code ?? ""} · ${r.code} (${r.start_time}–${r.end_time})`;
  }
  const name = r.name_display ?? r.title_display ?? r.label_display ?? r.label ?? r.title ?? r.reference ?? r.code;
  return r.code && r.code !== name ? `${r.code} · ${name}` : String(name);
}

/** Options d'une liste de choix ; vide si le compte n'a pas le droit de la consulter. */
export async function loadOptions(source: OptionSource, locale: string): Promise<Option[]> {
  // « code:<domaine> » : liste de valeurs dont le code (et non l'identifiant) est envoyé.
  const byCode = source.startsWith("code:");
  const path = source.startsWith("ref:") || byCode
    ? `/reference-values?per_page=500&active_only=1&domain=${encodeURIComponent(source.slice(byCode ? 5 : 4))}`
    : SOURCES[source];
  if (!path) return [];
  try {
    const res = await api<{ data: Row[] }>(path, { locale });
    return res.data.map((r) => ({ value: byCode ? String(r.code) : (r.id ?? String(r.code)), label: labelOf(source, r) }));
  } catch (e) {
    if (e instanceof ApiError && [403, 404].includes(e.status)) return [];
    throw e;
  }
}

/** Toutes les listes de choix utilisées par des champs et des filtres. */
export async function loadRefOptions(fields: (FieldDef | FilterDef)[], locale: string): Promise<RefOptions> {
  const sources = [...new Set(fields.flatMap((f) => (f.type === "reference" ? [f.source] : [])))];
  const lists = await Promise.all(sources.map((s) => loadOptions(s, locale)));
  return Object.fromEntries(sources.map((s, i) => [s, lists[i]]));
}
