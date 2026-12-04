"use client";

import { useTranslations } from "next-intl";
import { ActionForm } from "@/components/forms/ActionForm";
import type { FormState } from "@/lib/types";

/** Formulaire d'export : type, mois (présences), motif (données personnelles) ; lien de téléchargement ensuite. */
export function ExportForm({ action, types, sensitive }: {
  action: (prev: FormState, form: FormData) => Promise<FormState>;
  types: { value: string; label: string }[];
  sensitive: string[];
}) {
  const t = useTranslations("reports");
  return (
    <ActionForm action={action} submitLabel={t("export_submit")}
      render={(state) => {
        const link = (state.data as { download?: string } | undefined)?.download;
        if (!state.ok || !link) return null;
        return (
          <div className="alert success" role="status">
            <a className="button" href={link} download>{t("export_download")}</a> <span className="muted">{t("export_once")}</span>
          </div>
        );
      }}>
      <div className="field">
        <label htmlFor="exp-type">{t("export_type")} <span aria-hidden="true">*</span></label>
        <select id="exp-type" name="export_type" required defaultValue={types[0]?.value}>
          {types.map((o) => <option key={o.value} value={o.value}>{o.label}{sensitive.includes(o.value) ? ` (${t("personal_data")})` : ""}</option>)}
        </select>
      </div>
      <div className="field">
        <label htmlFor="exp-month">{t("export_month")}</label>
        <input id="exp-month" name="month" type="month" />
        <p className="help">{t("export_month_help")}</p>
      </div>
      <div className="field">
        <label htmlFor="exp-why">{t("justification")}</label>
        <textarea id="exp-why" name="justification" rows={2} />
        <p className="help">{t("justification_help")}</p>
      </div>
    </ActionForm>
  );
}
