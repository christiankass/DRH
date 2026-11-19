"use server";

import QRCode from "qrcode";
import { revalidatePath } from "next/cache";
import { mutate } from "./mutate";
import type { FormState } from "./types";

/** Activation, étape 1 : clé secrète et QR code (SVG généré côté serveur, rien ne sort). */
export async function startMfaSetup(locale: string): Promise<FormState> {
  const res = await mutate<{ data: { secret: string; otpauth_uri: string } }>(locale, "POST", "/me/mfa/setup");
  if (!res.ok) return res.state;
  const svg = await QRCode.toString(res.data.data.otpauth_uri, { type: "svg", margin: 0, errorCorrectionLevel: "M" });
  return { ok: true, data: { secret: res.data.data.secret, svg } };
}

/** Activation, étape 2 : premier code ; renvoie les codes de secours à conserver. */
export async function confirmMfa(locale: string, _prev: FormState, form: FormData): Promise<FormState> {
  const res = await mutate<{ data: { recovery_codes: string[] } }>(locale, "POST", "/me/mfa/confirm", { code: String(form.get("code") ?? "") });
  if (!res.ok) return res.state;
  revalidatePath(`/${locale}`, "layout");
  return { ok: true, data: { recovery_codes: res.data.data.recovery_codes } };
}

export async function disableMfa(locale: string, _prev: FormState, form: FormData): Promise<FormState> {
  const res = await mutate(locale, "POST", "/me/mfa/disable", {
    password: String(form.get("password") ?? ""),
    code: String(form.get("code") ?? ""),
  });
  if (!res.ok) return res.state;
  revalidatePath(`/${locale}`, "layout");
  return { ok: true };
}

export async function regenerateRecoveryCodes(locale: string, _prev: FormState, form: FormData): Promise<FormState> {
  const res = await mutate<{ data: { recovery_codes: string[] } }>(locale, "POST", "/me/mfa/recovery-codes", {
    password: String(form.get("password") ?? ""),
  });
  if (!res.ok) return res.state;
  return { ok: true, data: { recovery_codes: res.data.data.recovery_codes } };
}
