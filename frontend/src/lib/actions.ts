"use server";

import { cookies } from "next/headers";
import { redirect } from "next/navigation";
import { revalidatePath } from "next/cache";
import { api, ApiError } from "./api";
import { cookieOptions, MFA_COOKIE, ORG_COOKIE, SEEN_COOKIE, TOKEN_COOKIE } from "./cookies";
import { mutate, text } from "./mutate";
import type { FormState, OrganizationSummary, User } from "./types";

export type LoginState = {
  code?: string;
  message?: string;
  errors?: Record<string, string[]>;
  email?: string;
  /** "mfa" : le mot de passe est correct, le code de vérification est attendu. */
  step?: "password" | "mfa";
};

type SessionData = { token: string; expires_at: string | null; user: User; organizations: OrganizationSummary[] };
type LoginResponse = { data: SessionData | { mfa_required: true; challenge_token: string; expires_at: string } };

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
  if ("mfa_required" in result.data) {
    // Jeton d'étape chiffré par l'API, gardé côté serveur (cookie httpOnly) pendant 5 minutes.
    jar.set(MFA_COOKIE, result.data.challenge_token, { ...cookieOptions, expires: new Date(result.data.expires_at) });
    return { step: "mfa", email: String(form.get("email") ?? "") };
  }
  return startSession(locale, result.data);
}

/** Point d'entrée unique du formulaire de connexion (étape « mot de passe » ou « code »). */
export async function authenticate(locale: string, prev: LoginState, form: FormData): Promise<LoginState> {
  return form.get("step") === "mfa" ? verifyMfa(locale, prev, form) : login(locale, prev, form);
}

/** Seconde étape : code de l'application d'authentification ou code de secours. */
export async function verifyMfa(locale: string, _prev: LoginState, form: FormData): Promise<LoginState> {
  const jar = await cookies();
  const challenge = jar.get(MFA_COOKIE)?.value;
  if (!challenge) return { step: "password", code: "mfa_challenge_expired" };
  let result: { data: SessionData };
  try {
    result = await api<{ data: SessionData }>("/auth/mfa/verify", {
      method: "POST",
      locale,
      token: null,
      withOrganization: false,
      body: { challenge_token: challenge, code: String(form.get("code") ?? "") },
    });
  } catch (e) {
    if (!(e instanceof ApiError)) throw e;
    if (e.code === "mfa_invalid_code" || e.code === "validation_failed") return { step: "mfa", code: e.code, message: e.message };
    jar.delete(MFA_COOKIE);
    return { step: "password", code: e.code, message: e.message };
  }
  jar.delete(MFA_COOKIE);
  return startSession(locale, result.data);
}

async function startSession(locale: string, data: SessionData): Promise<never> {
  const jar = await cookies();
  const expires = data.expires_at ? new Date(data.expires_at) : undefined;
  jar.set(TOKEN_COOKIE, data.token, { ...cookieOptions, expires });
  jar.set(SEEN_COOKIE, String(Date.now()), cookieOptions);
  const defaultOrg = data.organizations.find((o) => o.is_default) ?? data.organizations[0];
  if (defaultOrg) jar.set(ORG_COOKIE, defaultOrg.id, cookieOptions);
  else jar.delete(ORG_COOKIE);

  // Interface dans la langue préférée du compte.
  redirect(`/${data.user.locale ?? locale}`);
}

/** Mot de passe oublié : message identique, que le compte existe ou non. */
export async function forgotPassword(locale: string, _prev: FormState, form: FormData): Promise<FormState> {
  try {
    const res = await api<{ data: { message: string } }>("/auth/password/forgot", {
      method: "POST", locale, token: null, withOrganization: false, body: { email: text(form, "email") },
    });
    return { ok: true, message: res.data.message };
  } catch (e) {
    if (e instanceof ApiError) return { ok: false, code: e.code, message: e.message, errors: e.errors };
    throw e;
  }
}

/** Nouveau mot de passe à partir du lien reçu par e-mail (oubli ou invitation). */
export async function resetPassword(locale: string, _prev: FormState, form: FormData): Promise<FormState> {
  try {
    await api("/auth/password/reset", {
      method: "POST", locale, token: null, withOrganization: false,
      body: {
        email: text(form, "email"), token: text(form, "token"),
        password: String(form.get("password") ?? ""), password_confirmation: String(form.get("password_confirmation") ?? ""),
      },
    });
  } catch (e) {
    if (e instanceof ApiError) return { ok: false, code: e.code, message: e.message, errors: e.errors };
    throw e;
  }
  redirect(`/${locale}/login?reason=password_reset`);
}

/** Changement de mot de passe par le titulaire connecté. */
export async function changePassword(locale: string, _prev: FormState, form: FormData): Promise<FormState> {
  const res = await mutate<{ data: { message: string } }>(locale, "PUT", "/me/password", {
    current_password: String(form.get("current_password") ?? ""),
    password: String(form.get("password") ?? ""),
    password_confirmation: String(form.get("password_confirmation") ?? ""),
  });
  return res.ok ? { ok: true, message: res.data.data.message } : res.state;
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
