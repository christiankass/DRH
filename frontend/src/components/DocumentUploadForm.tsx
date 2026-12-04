import { getTranslations } from "next-intl/server";
import { ActionForm } from "@/components/forms/ActionForm";
import { CheckboxField, SelectField, TextField } from "@/components/forms/Fields";
import { uploadTo } from "@/lib/resource-actions";
import type { Option } from "@/lib/resources/types";

/** Dépôt d'un document (sur un dossier agent ou dans la bibliothèque). */
export async function DocumentUploadForm({ locale, types, employees, employeeId, revalidate }: {
  locale: string; types: Option[]; employees?: Option[]; employeeId?: string; revalidate: string;
}) {
  const t = await getTranslations();
  return (
    <ActionForm action={uploadTo.bind(null, locale, "/documents", revalidate)} submitLabel={t("documents.upload")} successMessage={t("documents.uploaded")} resetOnSuccess>
      {employeeId && <input type="hidden" name="employee_id" value={employeeId} />}
      <div className="row2">
        <div className="field">
          <label htmlFor="doc-file">{t("documents.file")} <span aria-hidden="true">*</span></label>
          <input id="doc-file" name="file" type="file" required />
        </div>
        <SelectField name="document_type_id" label={t("documents.type")} required options={types} emptyLabel={t("forms.choose")} />
        {!employeeId && employees && <SelectField name="employee_id" label={t("documents.employee")} options={employees} emptyLabel={t("forms.none")} />}
        <TextField name="title" label={t("documents.title_col")} maxLength={255} />
        <TextField name="issued_on" type="date" label={t("documents.issued_on")} />
        <TextField name="expires_on" type="date" label={t("documents.expires_on")} />
        <SelectField name="confidentiality" label={t("documents.confidentiality_label")} emptyLabel={t("documents.type_default")}
          options={["public", "internal", "confidential", "restricted"].map((c) => ({ value: c, label: t(`documents.confidentiality.${c}`) }))} />
        <SelectField name="language" label={t("documents.language")} emptyLabel={t("forms.none")} options={["fr", "en"].map((l) => ({ value: l, label: t(`locales.${l}`) }))} />
        <div className="field"><CheckboxField name="is_visible_to_employee" label={t("documents.visible_to_employee")} /></div>
      </div>
    </ActionForm>
  );
}
