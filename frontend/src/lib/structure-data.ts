import "server-only";
import { api } from "./api";
import { resources, type ResourceDef, type ResourceKey } from "./structure";
import type { Paginated, StructureItem } from "./types";
import type { RefOptions } from "@/components/StructureForm";

export async function listItems(key: ResourceKey, locale: string, query = ""): Promise<Paginated<StructureItem>> {
  const sep = resources[key].api.includes("?") ? "&" : "?";
  return api<Paginated<StructureItem>>(`${resources[key].api}${sep}per_page=500${query ? `&${query}` : ""}`, { locale });
}

const display = (item: StructureItem) => String(item.name_display ?? item.title_display ?? item.code);

/** Options des listes de référence utilisées par un formulaire (unités, sites, grades...). */
export async function referenceOptions(def: ResourceDef, locale: string): Promise<RefOptions> {
  const keys = [...new Set(def.fields.flatMap((f) => (f.type === "reference" ? [f.resource] : [])))];
  const lists = await Promise.all(keys.map((k) => (k === "provinces" ? provinceOptions(locale) : listItems(k, locale).then((list) =>
    list.data.map((item) => ({ value: item.id, label: `${item.code} · ${display(item)}` }))))));
  return Object.fromEntries(keys.map((k, i) => [k, lists[i]]));
}

/** Les 26 provinces de la RDC (référentiel national), triées dans la langue de l'interface. */
async function provinceOptions(locale: string) {
  const res = await api<{ data: { id: string; code: string; name_display: string }[] }>("/provinces", { locale });
  return res.data.map((p) => ({ value: p.id, label: p.name_display }));
}
