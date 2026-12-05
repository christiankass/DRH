"use server";

import { revalidatePath } from "next/cache";
import { getTranslations } from "next-intl/server";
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

type RdcReport = { data: Record<"settings" | "leave_types" | "payroll", { created: string[]; kept: string[] }> };

/** Charge le paramétrage officiel RDC (non destructif ; règles de paie en brouillon). */
export async function applyRdcDefaults(locale: string): Promise<FormState> {
  const res = await mutate<RdcReport>(locale, "POST", "/settings/rdc-defaults");
  if (!res.ok) return res.state;
  revalidatePath(`/${locale}/settings`);
  const t = await getTranslations({ locale, namespace: "settings.rdc" });
  const d = res.data.data;
  return { ok: true, message: t("applied", { settings: d.settings.created.length, leave: d.leave_types.created.length, payroll: d.payroll.created.length }) };
}
