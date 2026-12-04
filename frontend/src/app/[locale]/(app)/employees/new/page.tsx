import { getTranslations, setRequestLocale } from "next-intl/server";
import { ActionForm } from "@/components/forms/ActionForm";
import { SelectField, TextAreaField, TextField } from "@/components/forms/Fields";
import { forbidden } from "@/components/Forbidden";
import { hireEmployee } from "@/lib/employee-actions";
import { loadOptions } from "@/lib/resources/options";
import { can, getSession } from "@/lib/session";

/** Engagement d'un agent : identité, dossier, coordonnées, affectation et grade initiaux. */
export default async function NewEmployeePage({ params }: { params: Promise<{ locale: string }> }) {
  const { locale } = await params;
  setRequestLocale(locale);
  const session = await getSession(locale);
  if (session.status !== "ok") return null;
  if (!can(session.me, "employees.manage")) return forbidden(locale);
  const t = await getTranslations();
  const sensitive = can(session.me, "employees.view_sensitive");
  const [departments, positions, sites, grades, employees, situations, idTypes, marital] = await Promise.all([
    loadOptions("departments", locale), loadOptions("positions", locale), loadOptions("sites", locale), loadOptions("job-grades", locale),
    loadOptions("employees", locale), loadOptions("ref:administrative_situation", locale), loadOptions("ref:id_document_type", locale),
    loadOptions("ref:marital_status", locale),
  ]);
  const codeOptions = (opts: { value: string; label: string }[]) => opts.map((o) => ({ value: o.label.split(" · ")[0], label: o.label }));

  return (
    <div className="stack" style={{ maxWidth: 1000 }}>
      <p><a href={`/${locale}/employees`}>← {t("nav.items.employees")}</a></p>
      <h1>{t("employees.hire")}</h1>
      <p className="muted">{t("employees.hire_intro")}</p>
      <ActionForm action={hireEmployee.bind(null, locale)} submitLabel={t("employees.hire_submit")}>
        <fieldset>
          <legend>{t("employees.section.identity")}</legend>
          <div className="row2">
            <TextField name="last_name" label={t("employees.last_name")} required maxLength={100} />
            <TextField name="middle_name" label={t("employees.middle_name")} maxLength={100} />
            <TextField name="first_name" label={t("employees.first_name")} maxLength={100} />
            <SelectField name="sex" label={t("employees.sex")} required options={[{ value: "F", label: t("employees.sex_F") }, { value: "M", label: t("employees.sex_M") }]} emptyLabel={t("forms.choose")} />
            {sensitive && (
              <>
                <TextField name="birth_date" type="date" label={t("employees.birth_date")} />
                <TextField name="birth_place" label={t("employees.birth_place")} maxLength={150} />
                <TextField name="nationality_code" label={t("employees.nationality")} maxLength={2} help={t("employees.nationality_help")} />
                <SelectField name="marital_status_code" label={t("employees.marital_status")} options={codeOptions(marital)} emptyLabel={t("forms.none")} />
              </>
            )}
            <SelectField name="id_document_type_code" label={t("employees.id_document_type")} options={codeOptions(idTypes)} emptyLabel={t("forms.none")} />
            <TextField name="id_document_number" label={t("employees.id_document_number")} maxLength={60} help={t("employees.id_document_help")} />
          </div>
        </fieldset>
        <fieldset>
          <legend>{t("employees.section.administration")}</legend>
          <div className="row2">
            <TextField name="employee_number" label={t("employees.number")} maxLength={50} help={t("employees.number_help")} />
            <TextField name="administrative_number" label={t("employees.administrative_number")} maxLength={50} />
            <TextField name="service_card_number" label={t("employees.service_card_number")} maxLength={50} />
            <TextField name="hire_date" type="date" label={t("employees.hire_date")} required />
            <TextField name="seniority_date" type="date" label={t("employees.seniority_date")} />
            <SelectField name="administrative_situation_id" label={t("employees.situation")} options={situations} emptyLabel={t("forms.none")} />
            <SelectField name="preferred_locale" label={t("employees.preferred_locale")} options={["fr", "en"].map((l) => ({ value: l, label: t(`locales.${l}`) }))} emptyLabel={t("forms.none")} />
            <TextField name="decision_reference" label={t("employees.decision_reference")} maxLength={100} />
          </div>
        </fieldset>
        <fieldset>
          <legend>{t("employees.section.assignment")}</legend>
          <div className="row2">
            <SelectField name="department_id" label={t("res.fields.department_id")} options={departments} emptyLabel={t("forms.none")} />
            <SelectField name="position_id" label={t("res.fields.position_id")} options={positions} emptyLabel={t("forms.none")} />
            <SelectField name="site_id" label={t("res.fields.site_id")} options={sites} emptyLabel={t("forms.none")} />
            <SelectField name="supervisor_employee_id" label={t("employees.supervisor")} options={employees} emptyLabel={t("forms.none")} />
            <SelectField name="job_grade_id" label={t("res.fields.job_grade_id")} options={grades} emptyLabel={t("forms.none")} />
            <TextField name="grade_step" type="number" min={1} max={99} label={t("employees.grade_step")} />
          </div>
        </fieldset>
        <fieldset>
          <legend>{t("employees.section.contacts")}</legend>
          <div className="row2">
            <TextField name="phone" label={t("employees.contact_type.phone")} maxLength={50} />
            <TextField name="email" type="email" label={t("employees.contact_type.email")} />
            <TextField name="emergency_contact_name" label={t("employees.emergency_name")} maxLength={150} />
            <TextField name="emergency_contact_phone" label={t("employees.emergency_phone")} maxLength={50} />
            <TextField name="emergency_contact_relationship" label={t("employees.relationship")} maxLength={60} />
          </div>
          <TextAreaField name="address" label={t("employees.contact_type.address")} />
        </fieldset>
      </ActionForm>
    </div>
  );
}
