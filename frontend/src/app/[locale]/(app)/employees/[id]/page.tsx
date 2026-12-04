import { notFound } from "next/navigation";
import { getTranslations, setRequestLocale } from "next-intl/server";
import { DocumentTable, type DocumentRow } from "@/components/DocumentTable";
import { DocumentUploadForm } from "@/components/DocumentUploadForm";
import { EmployeeIdentity } from "@/components/EmployeeIdentity";
import { ActionForm } from "@/components/forms/ActionForm";
import { CheckboxField, SelectField, TextAreaField, TextField } from "@/components/forms/Fields";
import { forbidden } from "@/components/Forbidden";
import { api } from "@/lib/api";
import { tryApi } from "@/lib/data";
import { addContact, changeEmployeeStatus, deleteContact, linkAccount, updateEmployee } from "@/lib/employee-actions";
import type { EmployeeDetail } from "@/lib/employees";
import { formatDate } from "@/lib/format";
import { loadOptions } from "@/lib/resources/options";
import { employeeSections } from "@/lib/employee-sections";
import { can, getSession } from "@/lib/session";
import type { AdminUser, Paginated } from "@/lib/types";

/** Dossier individuel de l'agent (M03) : identité, situation, coordonnées, documents, historique. */
export default async function EmployeePage({ params, searchParams }: { params: Promise<{ locale: string; id: string }>; searchParams: Promise<Record<string, string | undefined>> }) {
  const { locale, id } = await params;
  const query = await searchParams;
  setRequestLocale(locale);
  const session = await getSession(locale);
  if (session.status !== "ok") return null;
  if (!can(session.me, "employees.view")) return forbidden(locale);
  const t = await getTranslations();
  const res = await tryApi<{ data: EmployeeDetail }>(`/employees/${encodeURIComponent(id)}`, locale);
  if (!res) notFound();
  const e = res.data;
  const manage = can(session.me, "employees.manage");
  const canDocs = can(session.me, "documents.view");
  const [docs, types, situations, users] = await Promise.all([
    canDocs ? api<Paginated<DocumentRow>>(`/documents?employee_id=${e.id}&per_page=200`, { locale }) : Promise.resolve(null),
    can(session.me, "documents.manage") ? loadOptions("document-types", locale) : Promise.resolve([]),
    manage ? loadOptions("ref:administrative_situation", locale) : Promise.resolve([]),
    can(session.me, "users.manage") ? tryApi<Paginated<AdminUser>>("/users?per_page=500", locale) : Promise.resolve(null),
  ]);
  const path = `/${locale}/employees/${e.id}`;
  const sections = employeeSections.filter((s) => can(session.me, s.permission));

  return (
    <div className="stack" style={{ maxWidth: 1100 }}>
      <p><a href={`/${locale}/employees`}>← {t("nav.items.employees")}</a></p>
      <div className="page-head">
        <h1>{e.full_name} <span className="muted">({e.employee_number})</span></h1>
        <span className={`badge status-${e.lifecycle_status}`}>{t(`employees.status.${e.lifecycle_status}`)}</span>
      </div>
      {query.created && <p className="alert success" role="status">{t("employees.created")}</p>}
      <nav className="tabs" aria-label={t("employees.sections")}>
        <a href="#identity">{t("employees.section.identity")}</a>
        <a href="#contacts">{t("employees.section.contacts")}</a>
        {canDocs && <a href="#documents">{t("employees.section.documents")}</a>}
        <a href="#history">{t("employees.section.history")}</a>
        {sections.map((s) => <a key={s.key} href={`#${s.key}`}>{t(`employees.section.${s.key}`)}</a>)}
      </nav>

      <EmployeeIdentity e={e} locale={locale} />

      {e.missing_documents.length > 0 && (
        <p className="alert warning" role="status">{t("employees.missing_documents", { list: e.missing_documents.map((m) => m.name_display).join(", ") })}</p>
      )}

      {manage && (
        <details className="panel">
          <summary>{t("employees.edit")}</summary>
          <ActionForm action={updateEmployee.bind(null, locale, e.id)} submitLabel={t("forms.save")} successMessage={t("forms.saved")}>
            <div className="row2">
              <TextField name="last_name" label={t("employees.last_name")} required defaultValue={e.last_name} />
              <TextField name="middle_name" label={t("employees.middle_name")} defaultValue={e.middle_name} />
              <TextField name="first_name" label={t("employees.first_name")} defaultValue={e.first_name} />
              <SelectField name="sex" label={t("employees.sex")} required defaultValue={e.sex} options={[{ value: "F", label: t("employees.sex_F") }, { value: "M", label: t("employees.sex_M") }]} />
              {e.sensitive_visible && (
                <>
                  <TextField name="birth_date" type="date" label={t("employees.birth_date")} defaultValue={e.birth_date} />
                  <TextField name="birth_place" label={t("employees.birth_place")} defaultValue={e.birth_place} />
                  <TextField name="nationality_code" label={t("employees.nationality")} maxLength={2} defaultValue={e.nationality_code} />
                  <TextField name="id_document_number" label={t("employees.id_document_number")} defaultValue={e.id_document_number} />
                </>
              )}
              <TextField name="employee_number" label={t("employees.number")} required defaultValue={e.employee_number} />
              <TextField name="administrative_number" label={t("employees.administrative_number")} defaultValue={e.administrative_number} />
              <TextField name="service_card_number" label={t("employees.service_card_number")} defaultValue={e.service_card_number} />
              <TextField name="hire_date" type="date" label={t("employees.hire_date")} required defaultValue={e.hire_date} />
              <TextField name="seniority_date" type="date" label={t("employees.seniority_date")} defaultValue={e.seniority_date} />
              <SelectField name="preferred_locale" label={t("employees.preferred_locale")} defaultValue={e.preferred_locale} emptyLabel={t("forms.none")}
                options={["fr", "en"].map((l) => ({ value: l, label: t(`locales.${l}`) }))} />
            </div>
          </ActionForm>
        </details>
      )}

      <section id="contacts" aria-labelledby="contacts-title">
        <h2 id="contacts-title">{t("employees.section.contacts")}</h2>
        {e.contacts.length === 0 ? <p className="muted">{t("employees.no_contacts")}</p> : (
          <ul className="card">
            {e.contacts.map((c) => (
              <li key={c.id} style={{ display: "flex", gap: "0.75rem", alignItems: "center", flexWrap: "wrap" }}>
                <span className="badge">{t(`employees.contact_type.${c.contact_type}`)}</span>
                <span>{c.contact_name ? `${c.contact_name}${c.relationship ? ` (${c.relationship})` : ""} : ` : ""}{c.value}</span>
                {c.is_primary && <span className="badge ok">{t("employees.primary")}</span>}
                {manage && <ActionForm action={deleteContact.bind(null, locale, e.id, c.id)} submitLabel={t("forms.delete")} confirm={t("res.delete_confirm")} danger />}
              </li>
            ))}
          </ul>
        )}
        {manage && (
          <details className="panel">
            <summary>{t("employees.add_contact")}</summary>
            <ActionForm action={addContact.bind(null, locale, e.id)} submitLabel={t("forms.add")} resetOnSuccess>
              <div className="row2">
                <SelectField name="contact_type" label={t("employees.contact_type_label")} required
                  options={["phone", "email", "address", "emergency_contact"].map((c) => ({ value: c, label: t(`employees.contact_type.${c}`) }))} />
                <TextField name="value" label={t("employees.contact_value")} required />
                <TextField name="label" label={t("employees.contact_label")} maxLength={60} />
                <TextField name="contact_name" label={t("employees.emergency_name")} maxLength={150} />
                <TextField name="relationship" label={t("employees.relationship")} maxLength={60} />
                <div className="field"><CheckboxField name="is_primary" label={t("employees.primary")} /></div>
              </div>
            </ActionForm>
          </details>
        )}
      </section>

      {canDocs && (
        <section id="documents" aria-labelledby="docs-title">
          <h2 id="docs-title">{t("employees.section.documents")}</h2>
          <DocumentTable docs={docs?.data ?? []} locale={locale} showEmployee={false} />
          {can(session.me, "documents.manage") && (
            <details className="panel">
              <summary>{t("documents.upload")}</summary>
              <DocumentUploadForm locale={locale} types={types} employeeId={e.id} revalidate={path} />
            </details>
          )}
        </section>
      )}

      <section id="history" aria-labelledby="history-title">
        <h2 id="history-title">{t("employees.section.history")}</h2>
        <div className="table-wrap">
          <table className="data">
            <thead><tr><th scope="col">{t("employees.status_label")}</th><th scope="col">{t("res.fields.start_date")}</th><th scope="col">{t("res.fields.end_date")}</th><th scope="col">{t("employees.reason")}</th><th scope="col">{t("employees.decision_reference")}</th></tr></thead>
            <tbody>
              {e.status_history.map((h) => (
                <tr key={h.id}>
                  <td><span className="badge">{t(`employees.status.${h.lifecycle_status}`)}</span></td>
                  <td>{formatDate(h.start_date, locale)}</td><td>{formatDate(h.end_date, locale)}</td>
                  <td>{h.reason ?? "—"}</td><td>{h.decision_reference ?? "—"}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
        {manage && e.lifecycle_status !== "exited" && (
          <details className="panel">
            <summary>{t("employees.change_status")}</summary>
            <ActionForm action={changeEmployeeStatus.bind(null, locale, e.id)} submitLabel={t("employees.change_status")} successMessage={t("forms.saved")}>
              <div className="row2">
                <SelectField name="lifecycle_status" label={t("employees.status_label")} required defaultValue={e.lifecycle_status}
                  options={["pre_hire", "active", "suspended"].map((s) => ({ value: s, label: t(`employees.status.${s}`) }))} />
                <TextField name="effective_date" type="date" label={t("employees.effective_date")} required />
                <SelectField name="administrative_situation_id" label={t("employees.situation")} options={situations} emptyLabel={t("forms.none")} />
                <TextField name="decision_reference" label={t("employees.decision_reference")} maxLength={100} />
              </div>
              <TextAreaField name="reason" label={t("employees.reason")} />
            </ActionForm>
          </details>
        )}
      </section>

      {users && (
        <section aria-labelledby="account-title">
          <h2 id="account-title">{t("employees.account")}</h2>
          <p className="muted">{e.account ? t("employees.account_linked", { email: e.account.email }) : t("employees.account_none")}</p>
          <ActionForm action={linkAccount.bind(null, locale, e.id)} submitLabel={t("forms.save")} successMessage={t("forms.saved")}>
            <SelectField name="user_id" label={t("employees.account_user")} defaultValue={e.account?.id} emptyLabel={t("forms.none")}
              options={users.data.map((u) => ({ value: u.id, label: `${u.display_name} <${u.email}>` }))} />
          </ActionForm>
        </section>
      )}

      {await Promise.all(sections.map(async (s) => <section key={s.key} id={s.key}>{await s.render({ employee: e, locale, me: session.me })}</section>))}
    </div>
  );
}
