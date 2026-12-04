"use server";

import { mutate, text } from "./mutate";
import type { FormState } from "./types";

/** Demande d'export : inscrite au registre ; renvoie le lien de téléchargement (usage unique). */
export async function requestExport(locale: string, _prev: FormState, form: FormData): Promise<FormState> {
  const res = await mutate<{ data: { id: string } }>(locale, "POST", "/data-exports", {
    export_type: text(form, "export_type"), month: text(form, "month"), justification: text(form, "justification"),
  });
  if (!res.ok) return res.state;
  return { ok: true, data: { download: `/api/exports/${res.data.data.id}?locale=${locale}` } };
}
