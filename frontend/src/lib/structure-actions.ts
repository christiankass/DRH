"use server";

import { revalidatePath } from "next/cache";
import { redirect } from "next/navigation";
import { mutate } from "./mutate";
import { bodyFrom, isResourceKey, resources } from "./structure";
import type { FormState, StructureItem } from "./types";

export async function saveStructureItem(locale: string, resource: string, id: string | null, _prev: FormState, form: FormData): Promise<FormState> {
  if (!isResourceKey(resource)) return { ok: false, code: "not_found" };
  const def = resources[resource];
  const body = bodyFrom(def, form);
  const res = id
    ? await mutate<{ data: StructureItem }>(locale, "PATCH", `${def.api}/${id}`, body)
    : await mutate<{ data: StructureItem }>(locale, "POST", def.api, body);
  if (!res.ok) return res.state;
  revalidatePath(`/${locale}/organization`, "layout");
  if (!id) redirect(`/${locale}/organization/${resource}?created=${res.data.data.id}`);
  return { ok: true };
}

export async function deleteStructureItem(locale: string, resource: string, id: string): Promise<FormState> {
  if (!isResourceKey(resource)) return { ok: false, code: "not_found" };
  const res = await mutate(locale, "DELETE", `${resources[resource].api}/${id}`);
  if (!res.ok) return res.state;
  revalidatePath(`/${locale}/organization`, "layout");
  redirect(`/${locale}/organization/${resource}?deleted=1`);
}

/** Fermeture d'une unité de l'organigramme (et de ses sous-unités) à une date. */
export async function closeDepartment(locale: string, id: string, _prev: FormState, form: FormData): Promise<FormState> {
  const res = await mutate(locale, "POST", `/departments/${id}/close`, { valid_to: form.get("valid_to") || null });
  if (!res.ok) return res.state;
  revalidatePath(`/${locale}/organization`, "layout");
  return { ok: true };
}
