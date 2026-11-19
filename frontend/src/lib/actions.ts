"use server";

import { cookies } from "next/headers";
import { redirect } from "next/navigation";
import { revalidatePath } from "next/cache";
import { api, ApiError } from "./api";
import { cookieOptions, ORG_COOKIE, SEEN_COOKIE, TOKEN_COOKIE } from "./cookies";
import type { OrganizationSummary, User } from "./types";

export type LoginState = { code?: string; message?: string; errors?: Record<string, string[]>; email?: string };

type LoginResponse = {
  data: { token: string; expires_at: string | null; user: User; organizations: OrganizationSummary[] };
};

/** Connexion : le jeton est gardé dans un cookie httpOnly, jamais exposé au navigateur. */
export async function login(locale: string, _prev: LoginState, form: FormData): Promise<LoginState> {
  let result: LoginResponse;
  try {
    result = await api<LoginResponse>("/auth/login", {
      method: "POST",
      locale,
      token: null,
      withOrganization: false,
      body: { email: form.get("email"), password: form.get("password"), device_name: "web" },
    });
  } catch (e) {
    // React réinitialise le formulaire après l'action : on renvoie l'e-mail saisi pour le réafficher.
    if (e instanceof ApiError) return { code: e.code, message: e.message, errors: e.errors, email: String(form.get("email") ?? "") };
    throw e;
  }

  const jar = await cookies();
  const expires = result.data.expires_at ? new Date(result.data.expires_at) : undefined;
  jar.set(TOKEN_COOKIE, result.data.token, { ...cookieOptions, expires });
  jar.set(SEEN_COOKIE, String(Date.now()), cookieOptions);
  const defaultOrg = result.data.organizations.find((o) => o.is_default) ?? result.data.organizations[0];
  if (defaultOrg) jar.set(ORG_COOKIE, defaultOrg.id, cookieOptions);
  else jar.delete(ORG_COOKIE);

  // Interface dans la langue préférée du compte.
  redirect(`/${result.data.user.locale ?? locale}`);
}

export async function logout(locale: string): Promise<void> {
  try {
    await api("/auth/logout", { method: "POST", locale });
  } catch {
    // jeton déjà expiré : on efface quand même la session locale
  }
  const jar = await cookies();
  [TOKEN_COOKIE, ORG_COOKIE, SEEN_COOKIE].forEach((c) => jar.delete(c));
  redirect(`/${locale}/login?reason=logged_out`);
}

export async function switchOrganization(locale: string, form: FormData): Promise<void> {
  const id = String(form.get("organization_id") ?? "");
  const jar = await cookies();
  jar.set(ORG_COOKIE, id, cookieOptions);
  revalidatePath(`/${locale}`, "layout");
  redirect(`/${locale}`);
}

/** Change la langue préférée du compte, puis l'URL. */
export async function updateLocale(form: FormData): Promise<void> {
  const target = String(form.get("locale") ?? "fr");
  const path = String(form.get("path") ?? "/");
  try {
    await api("/me/locale", { method: "PUT", locale: target, body: { locale: target } });
  } catch {
    // préférence non enregistrée (session expirée) : on change seulement l'URL
  }
  redirect(`/${target}${path === "/" ? "" : path}`);
}
