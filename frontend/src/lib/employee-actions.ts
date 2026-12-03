"use server";

import { revalidatePath } from "next/cache";
import { redirect } from "next/navigation";
import { mutate, text } from "./mutate";
import type { FormState } from "./types";

const FIELDS = ["last_name", "middle_name", "first_name", "sex", "birth_date", "birth_place", "nationality_code", "marital_status_code",
  "id_document_type_code", "id_document_number", "employee_number", "administrative_number", "service_card_number", "hire_date",
  "seniority_date", "administrative_situation_id", "preferred_locale", "decision_reference", "department_id", "position_id", "site_id",
  "supervisor_employee_id", "job_grade_id", "grade_step", "phone", "email", "address", "emergency_contact_name", "emergency_contact_phone",
  "emergency_contact_relationship"];

function collect(form: FormData, names: string[], dropEmpty: boolean): Record<string, unknown> {
  const body: Record<string, unknown> = {};
  for (const n of names) {
    if (!form.has(n)) continue;
    const v = text(form, n);
    if (v === null && dropEmpty) continue;
    body[n] = n === "grade_step" && v !== null ? Number(v) : n === "nationality_code" && v ? v.toUpperCase() : v;
  }
  return body;
}

export async function hireEmployee(locale: string, _prev: FormState, form: FormData): Promise<FormState> {
  const res = await mutate<{ data: { id: string } }>(locale, "POST", "/employees", collect(form, FIELDS, true));
  if (!res.ok) return res.state;
  revalidatePath(`/${locale}/employees`);
  redirect(`/${locale}/employees/${res.data.data.id}?created=1`);
}

export async function updateEmployee(locale: string, id: string, _prev: FormState, form: FormData): Promise<FormState> {
  const res = await mutate(locale, "PATCH", `/employees/${id}`, collect(form, FIELDS, false));
  if (!res.ok) return res.state;
  revalidatePath(`/${locale}/employees/${id}`);
  return { ok: true };
}

export async function changeEmployeeStatus(locale: string, id: string, _prev: FormState, form: FormData): Promise<FormState> {
  const res = await mutate(locale, "POST", `/employees/${id}/status`, {
    lifecycle_status: text(form, "lifecycle_status"), effective_date: text(form, "effective_date"),
    administrative_situation_id: text(form, "administrative_situation_id"), reason: text(form, "reason"),
    decision_reference: text(form, "decision_reference"),
  });
  if (!res.ok) return res.state;
  revalidatePath(`/${locale}/employees/${id}`);
  return { ok: true };
}

export async function addContact(locale: string, id: string, _prev: FormState, form: FormData): Promise<FormState> {
  const res = await mutate(locale, "POST", `/employees/${id}/contacts`, {
    contact_type: text(form, "contact_type"), value: text(form, "value"), label: text(form, "label"),
    contact_name: text(form, "contact_name"), relationship: text(form, "relationship"), is_primary: form.get("is_primary") === "1",
  });
  if (!res.ok) return res.state;
  revalidatePath(`/${locale}/employees/${id}`);
  return { ok: true };
}

export async function deleteContact(locale: string, id: string, contactId: string): Promise<FormState> {
  const res = await mutate(locale, "DELETE", `/employees/${id}/contacts/${contactId}`);
  if (!res.ok) return res.state;
  revalidatePath(`/${locale}/employees/${id}`);
  return { ok: true };
}

export async function linkAccount(locale: string, id: string, _prev: FormState, form: FormData): Promise<FormState> {
  const res = await mutate(locale, "PUT", `/employees/${id}/account`, { user_id: text(form, "user_id") });
  if (!res.ok) return res.state;
  revalidatePath(`/${locale}/employees/${id}`);
  return { ok: true };
}
