"use server";

import { revalidatePath } from "next/cache";
import { redirect } from "next/navigation";
import { apiMultipart, ApiError } from "./api";
import { mutate } from "./mutate";
import { bodyFrom, bodyFromFields } from "./resources/body";
import { findResource } from "./resources/registry";
import type { FormState } from "./types";

const base = (locale: string, module: string, resource: string) => `/${locale}/${module}/${resource}`;

/** Création ou modification d'une ressource générique. */
export async function saveResource(locale: string, module: string, resource: string, id: string | null, _prev: FormState, form: FormData): Promise<FormState> {
  const def = findResource(module, resource);
  if (!def) return { ok: false, code: "not_found" };
  let createdId: string | null = null;
  if (def.multipart && !id) {
    const body = new FormData();
    for (const [k, v] of Object.entries(bodyFrom(def, form, true))) {
      if (v === null || v === undefined) continue;
      body.append(k, typeof v === "boolean" ? (v ? "1" : "0") : typeof v === "object" ? JSON.stringify(v) : String(v));
    }
    for (const f of def.fields.filter((x) => x.type === "file")) {
      const file = form.get(f.name);
      if (file instanceof File && file.size > 0) body.append(f.name, file);
    }
    try {
      createdId = (await apiMultipart<{ data: { id: string } }>(def.api, body, locale)).data.id;
    } catch (e) {
      if (e instanceof ApiError) return { ok: false, code: e.code, message: e.message, errors: e.errors };
      throw e;
    }
  } else {
    const body = bodyFrom(def, form, !id);
    const res = id
      ? await mutate<{ data: { id: string } }>(locale, "PATCH", `${def.api}/${id}`, body)
      : await mutate<{ data: { id: string } }>(locale, "POST", def.api, body);
    if (!res.ok) return res.state;
    createdId = res.data.data.id;
  }
  revalidatePath(`/${locale}/${module}`, "layout");
  if (!id) redirect(`${base(locale, module, resource)}/${createdId}?created=1`);
  return { ok: true };
}

export async function deleteResource(locale: string, module: string, resource: string, id: string): Promise<FormState> {
  const def = findResource(module, resource);
  if (!def) return { ok: false, code: "not_found" };
  const res = await mutate(locale, "DELETE", `${def.api}/${id}`);
  if (!res.ok) return res.state;
  revalidatePath(`/${locale}/${module}`, "layout");
  redirect(`${base(locale, module, resource)}?deleted=1`);
}

/** Action métier sur une fiche (validation, clôture, calcul...). */
export async function runItemAction(locale: string, module: string, resource: string, id: string, actionKey: string, _prev: FormState, form: FormData): Promise<FormState> {
  const def = findResource(module, resource);
  const action = def?.actions?.find((a) => a.key === actionKey);
  if (!def || !action) return { ok: false, code: "not_found" };
  const res = await mutate(locale, "POST", `${def.api}/${id}/${action.path}`, bodyFromFields(action.fields ?? [], form, true));
  if (!res.ok) return res.state;
  revalidatePath(`/${locale}/${module}`, "layout");
  return { ok: true };
}

/** Appel générique d'écriture depuis un écran spécifique (chemin d'API explicite). */
export async function postTo(locale: string, method: "POST" | "PUT" | "PATCH" | "DELETE", path: string, fieldsJson: string, revalidate: string, _prev: FormState, form: FormData): Promise<FormState> {
  const fields = JSON.parse(fieldsJson);
  const res = await mutate(locale, method, path, bodyFromFields(fields, form, true));
  if (!res.ok) return res.state;
  revalidatePath(revalidate, "layout");
  return { ok: true };
}

/** Variante multipart de postTo (dépôt de fichier depuis un écran spécifique). */
export async function uploadTo(locale: string, path: string, revalidate: string, _prev: FormState, form: FormData): Promise<FormState> {
  const body = new FormData();
  for (const [k, v] of form.entries()) {
    if (v instanceof File) {
      if (v.size > 0) body.append(k, v);
    } else if (v.trim() !== "" && !k.startsWith("$ACTION")) {
      body.append(k, v.trim());
    }
  }
  let res: { data?: Record<string, unknown> } | null;
  try {
    res = await apiMultipart<{ data?: Record<string, unknown> } | null>(path, body, locale);
  } catch (e) {
    if (e instanceof ApiError) return { ok: false, code: e.code, message: e.message, errors: e.errors };
    throw e;
  }
  revalidatePath(revalidate, "layout");
  return { ok: true, data: res?.data };
}

/** Création puis ouverture de la fiche créée (ex. une exécution de paie). */
export async function postAndOpen(locale: string, path: string, fieldsJson: string, openPrefix: string, _prev: FormState, form: FormData): Promise<FormState> {
  const fields = JSON.parse(fieldsJson);
  const res = await mutate<{ data: { id: string } }>(locale, "POST", path, bodyFromFields(fields, form, true));
  if (!res.ok) return res.state;
  revalidatePath(openPrefix, "layout");
  redirect(`${openPrefix}/${res.data.data.id}`);
}
