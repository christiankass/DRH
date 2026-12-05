import "server-only";
import { cookies } from "next/headers";
import { ORG_COOKIE, TOKEN_COOKIE } from "./cookies";

const API_URL = process.env.SIGRH_API_URL ?? "http://localhost:8000/api/v1";

/** Erreur normalisée renvoyée par l'API Laravel (voir docs/architecture/03-specification-api.md §4). */
export class ApiError extends Error {
  constructor(
    public readonly status: number,
    public readonly code: string,
    message: string,
    public readonly errors: Record<string, string[]> = {},
    public readonly requestId?: string,
  ) {
    super(message);
  }
}

/**
 * Portail agent (/me/...) : l'API répond 404 quand aucun dossier agent n'est rattaché au compte,
 * 403 quand le compte n'a pas d'institution active (ex. administrateur national sans rattachement).
 * La page affiche alors un message au lieu de planter.
 */
export function isNoEmployeeFile(e: unknown): boolean {
  return e instanceof ApiError && (e.status === 404 || e.status === 403);
}

type ApiOptions = {
  method?: "GET" | "POST" | "PUT" | "PATCH" | "DELETE";
  body?: unknown;
  locale: string;
  /** Jeton explicite (connexion) ; sinon lu dans le cookie. */
  token?: string | null;
  /** false : ne pas envoyer l'institution active. */
  withOrganization?: boolean;
};

/** Appel de l'API depuis le serveur Next.js : le jeton ne quitte jamais le serveur. */
export async function api<T>(path: string, opts: ApiOptions): Promise<T> {
  const jar = await cookies();
  const token = opts.token === undefined ? jar.get(TOKEN_COOKIE)?.value : opts.token;
  const org = opts.withOrganization === false ? undefined : jar.get(ORG_COOKIE)?.value;

  const headers: Record<string, string> = {
    Accept: "application/json",
    "Accept-Language": opts.locale,
    "X-Request-Id": crypto.randomUUID(),
  };
  if (opts.body !== undefined) headers["Content-Type"] = "application/json";
  if (token) headers.Authorization = `Bearer ${token}`;
  if (org) headers["X-Organization-Id"] = org;

  let res: Response;
  try {
    res = await fetch(`${API_URL}${path}`, {
      method: opts.method ?? "GET",
      headers,
      body: opts.body === undefined ? undefined : JSON.stringify(opts.body),
      cache: "no-store",
    });
  } catch {
    throw new ApiError(503, "api_unreachable", "API unreachable");
  }

  if (res.status === 204) return undefined as T;
  const json = await res.json().catch(() => ({}));
  if (!res.ok) {
    const e = json?.error ?? {};
    throw new ApiError(res.status, e.code ?? "server_error", e.message ?? res.statusText, e.errors ?? {}, e.request_id);
  }
  return json as T;
}

/** Envoi multipart (dépôt de fichier) depuis le serveur Next.js. */
export async function apiMultipart<T>(path: string, form: FormData, locale: string): Promise<T> {
  const jar = await cookies();
  const headers: Record<string, string> = {
    Accept: "application/json",
    "Accept-Language": locale,
    "X-Request-Id": crypto.randomUUID(),
  };
  const token = jar.get(TOKEN_COOKIE)?.value;
  const org = jar.get(ORG_COOKIE)?.value;
  if (token) headers.Authorization = `Bearer ${token}`;
  if (org) headers["X-Organization-Id"] = org;
  let res: Response;
  try {
    res = await fetch(`${API_URL}${path}`, { method: "POST", headers, body: form, cache: "no-store" });
  } catch {
    throw new ApiError(503, "api_unreachable", "API unreachable");
  }
  const json = await res.json().catch(() => ({}));
  if (!res.ok) {
    const e = json?.error ?? {};
    throw new ApiError(res.status, e.code ?? "server_error", e.message ?? res.statusText, e.errors ?? {}, e.request_id);
  }
  return json as T;
}

/** Téléchargement d'un fichier de l'API (flux transmis tel quel au navigateur). */
export async function apiDownload(path: string, locale: string): Promise<Response> {
  const jar = await cookies();
  const headers: Record<string, string> = { "Accept-Language": locale, "X-Request-Id": crypto.randomUUID() };
  const token = jar.get(TOKEN_COOKIE)?.value;
  const org = jar.get(ORG_COOKIE)?.value;
  if (token) headers.Authorization = `Bearer ${token}`;
  if (org) headers["X-Organization-Id"] = org;
  return fetch(`${API_URL}${path}`, { headers, cache: "no-store" });
}
