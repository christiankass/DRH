"use server";

import { revalidatePath } from "next/cache";
import { redirect } from "next/navigation";
import { i18n, mutate, text } from "./mutate";
import type { AdminUser, FormState, Role } from "./types";

/** Rôles cochés dans un formulaire : role_ids[] + périmètre éventuel scope.<role_id> = "site:<id>". */
function assignmentsFrom(form: FormData) {
  return form.getAll("role_ids").map(String).map((roleId) => {
    const scope = text(form, `scope.${roleId}`);
    if (!scope || scope === "organization") return { role_id: roleId, scope_type: "organization" };
    const [type, id] = scope.split(":");
    return { role_id: roleId, scope_type: type, scope_id: id };
  });
}

export async function inviteUser(locale: string, _prev: FormState, form: FormData): Promise<FormState> {
  const res = await mutate<{ data: AdminUser }>(locale, "POST", "/users", {
    email: text(form, "email"),
    display_name: text(form, "display_name"),
    locale: text(form, "locale"),
    assignments: assignmentsFrom(form),
  });
  if (!res.ok) return res.state;
  redirect(`/${locale}/users/${res.data.data.id}?created=1`);
}

export async function updateUser(locale: string, id: string, _prev: FormState, form: FormData): Promise<FormState> {
  const res = await mutate(locale, "PATCH", `/users/${id}`, { display_name: text(form, "display_name"), locale: text(form, "locale") });
  if (!res.ok) return res.state;
  revalidatePath(`/${locale}/users/${id}`);
  return { ok: true };
}

export async function updateUserRoles(locale: string, id: string, _prev: FormState, form: FormData): Promise<FormState> {
  const res = await mutate(locale, "PUT", `/users/${id}/roles`, { assignments: assignmentsFrom(form) });
  if (!res.ok) return res.state;
  revalidatePath(`/${locale}/users/${id}`);
  return { ok: true };
}

/** Actions ponctuelles sur un compte : déverrouiller, réinitialiser la MFA, suspendre... */
export async function userCommand(
  locale: string,
  id: string,
  command: "unlock" | "reset-mfa" | "invitation" | "suspend" | "reactivate",
): Promise<FormState> {
  const res =
    command === "suspend" || command === "reactivate"
      ? await mutate(locale, "PATCH", `/users/${id}`, { membership_status: command === "suspend" ? "suspended" : "active" })
      : await mutate(locale, "POST", `/users/${id}/${command}`);
  if (!res.ok) return res.state;
  revalidatePath(`/${locale}/users/${id}`);
  return { ok: true };
}

function roleBody(form: FormData) {
  return { name: i18n(form, "name"), permissions: form.getAll("permissions").map(String) };
}

export async function createRole(locale: string, _prev: FormState, form: FormData): Promise<FormState> {
  const copyFrom = text(form, "copy_from");
  const body = copyFrom
    ? { code: text(form, "code"), name: i18n(form, "name"), copy_from: copyFrom }
    : { code: text(form, "code"), ...roleBody(form) };
  const res = await mutate<{ data: Role }>(locale, "POST", "/roles", body);
  if (!res.ok) return res.state;
  redirect(`/${locale}/roles/${res.data.data.id}?created=1`);
}

export async function updateRole(locale: string, id: string, _prev: FormState, form: FormData): Promise<FormState> {
  const res = await mutate(locale, "PATCH", `/roles/${id}`, roleBody(form));
  if (!res.ok) return res.state;
  revalidatePath(`/${locale}/roles/${id}`);
  return { ok: true };
}

export async function deleteRole(locale: string, id: string): Promise<FormState> {
  const res = await mutate(locale, "DELETE", `/roles/${id}`);
  if (!res.ok) return res.state;
  redirect(`/${locale}/roles?deleted=1`);
}
