"use server";

import { revalidatePath } from "next/cache";
import { mutate, text } from "./mutate";
import type { FormState } from "./types";

/** Nouvelle valeur d'un paramètre à partir d'une date (l'ancienne reste dans l'historique). */
export async function saveSetting(locale: string, key: string, type: string, _prev: FormState, form: FormData): Promise<FormState> {
  const raw = text(form, "value");
  const value = type === "boolean" ? form.get("value") === "1" : raw === null ? null : type === "integer" ? Number.parseInt(raw, 10) : type === "decimal" ? Number(raw.replace(",", ".")) : raw;
  const res = await mutate(locale, "PUT", `/settings/${key}`, { value, valid_from: text(form, "valid_from") });
  if (!res.ok) return res.state;
  revalidatePath(`/${locale}/settings`);
  return { ok: true };
}
