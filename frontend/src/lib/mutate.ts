import "server-only";
import { api, ApiError } from "./api";
import type { FormState } from "./types";

type Method = "POST" | "PUT" | "PATCH" | "DELETE";

/**
 * Appel d'écriture depuis une action de formulaire : renvoie la réponse, ou un FormState
 * d'erreur (message traduit par l'API, erreurs par champ) au lieu de lever une exception.
 */
export async function mutate<T = unknown>(
  locale: string,
  method: Method,
  path: string,
  body?: unknown,
): Promise<{ ok: true; data: T } | { ok: false; state: FormState }> {
  try {
    return { ok: true, data: await api<T>(path, { method, locale, body }) };
  } catch (e) {
    if (e instanceof ApiError) {
      return { ok: false, state: { ok: false, code: e.code, message: e.message, errors: e.errors } };
    }
    throw e;
  }
}

/** Champ texte d'un formulaire (chaîne vide => null). */
export function text(form: FormData, name: string): string | null {
  const v = form.get(name);
  if (typeof v !== "string") return null;
  const t = v.trim();
  return t === "" ? null : t;
}

/** Libellé bilingue saisi dans les champs <name>.fr et <name>.en. */
export function i18n(form: FormData, name: string): { fr?: string; en?: string } | null {
  const fr = text(form, `${name}.fr`);
  const en = text(form, `${name}.en`);
  if (!fr && !en) return null;
  return { ...(fr ? { fr } : {}), ...(en ? { en } : {}) };
}
