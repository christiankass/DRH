import { getTranslations } from "next-intl/server";
import type { EmployeeDetail } from "@/lib/employees";
import { formatDate } from "@/lib/format";

/** Fiche signalétique et situation administrative (dossier RH et portail agent). */
export async function EmployeeIdentity({ e, locale }: { e: EmployeeDetail; locale: string }) {
  const t = await getTranslations();
  const a = e.current_assignment;
  return (
    <section id="identity" className="row2" aria-label={t("employees.section.identity")}>
      <div className="card">
        <h2 style={{ marginTop: 0 }}>{t("employees.section.identity")}</h2>
        <dl className="props">
          <dt>{t("employees.name")}</dt><dd>{e.full_name}</dd>
          <dt>{t("employees.sex")}</dt><dd>{t(`employees.sex_${e.sex}`)}</dd>
          {e.sensitive_visible ? (
            <>
              <dt>{t("employees.birth_date")}</dt><dd>{formatDate(e.birth_date, locale)}{e.birth_place ? ` · ${e.birth_place}` : ""}</dd>
              <dt>{t("employees.nationality")}</dt><dd>{e.nationality_code ?? "—"}</dd>
              <dt>{t("employees.id_document_type")}</dt><dd>{e.id_document_type_code ? `${e.id_document_type_code} · ${e.id_document_number ?? ""}` : "—"}</dd>
              <dt>{t("employees.marital_status")}</dt><dd>{e.marital_status_code ?? "—"}</dd>
            </>
          ) : (
            <><dt>{t("employees.sensitive")}</dt><dd className="muted">{t("employees.sensitive_hidden")}</dd></>
          )}
        </dl>
      </div>
      <div className="card">
        <h2 style={{ marginTop: 0 }}>{t("employees.section.administration")}</h2>
        <dl className="props">
          <dt>{t("employees.number")}</dt><dd>{e.employee_number}</dd>
          <dt>{t("employees.administrative_number")}</dt><dd>{e.administrative_number ?? "—"}</dd>
          <dt>{t("employees.service_card_number")}</dt><dd>{e.service_card_number ?? "—"}</dd>
          <dt>{t("employees.hire_date")}</dt><dd>{formatDate(e.hire_date, locale)}</dd>
          <dt>{t("employees.situation")}</dt><dd>{e.administrative_situation?.name_display ?? "—"}</dd>
          <dt>{t("employees.contract")}</dt><dd>{e.current_contract ? `${e.current_contract.type.name_display} · ${e.current_contract.reference_number}` : "—"}</dd>
          <dt>{t("res.fields.job_grade_id")}</dt><dd>{e.current_grade ? `${e.current_grade.name_display}${e.current_grade.step ? ` · ${t("employees.step", { step: e.current_grade.step })}` : ""}${e.current_grade.category ? ` (${e.current_grade.category.name_display})` : ""}` : "—"}</dd>
          <dt>{t("res.fields.department_id")}</dt><dd>{a?.department?.name_display ?? "—"}</dd>
          <dt>{t("res.fields.position_id")}</dt><dd>{a?.position?.name_display ?? a?.function_title ?? "—"}</dd>
          <dt>{t("res.fields.site_id")}</dt><dd>{a?.site?.name_display ?? "—"}</dd>
          <dt>{t("employees.supervisor")}</dt><dd>{a?.supervisor ? a.supervisor.full_name : "—"}</dd>
        </dl>
      </div>
    </section>
  );
}
