import { notFound } from "next/navigation";
import { getTranslations, setRequestLocale } from "next-intl/server";
import { forbidden } from "@/components/Forbidden";
import { ActionForm } from "@/components/forms/ActionForm";
import { TextAreaField } from "@/components/forms/Fields";
import { Payslip, type PayslipData } from "@/components/payroll/Payslip";
import { PrintButton } from "@/components/payroll/PrintButton";
import { tryApi } from "@/lib/data";
import { postTo } from "@/lib/resource-actions";
import { can, getSession } from "@/lib/session";

/** Détail d'une ligne de paie : bulletin, anomalies, retrait ou réintégration avant soumission. */
export default async function PayrollItemPage({ params }: { params: Promise<{ locale: string; id: string }> }) {
  const { locale, id } = await params;
  setRequestLocale(locale);
  const session = await getSession(locale);
  if (session.status !== "ok") return null;
  if (!can(session.me, "payroll.view")) return forbidden(locale);
  const t = await getTranslations();
  const res = await tryApi<{ data: PayslipData }>(`/payroll-run-items/${encodeURIComponent(id)}`, locale);
  if (!res) notFound();
  const slip = res.data;
  const revalidate = `/${locale}/payroll`;
  const excluded = slip.status === "excluded";

  return (
    <div className="stack">
      <p className="no-print"><a href={`/${locale}/payroll/runs/${slip.run.id}`}>← {t("payroll.back_to_run")}</a></p>
      {slip.anomaly_flags.length > 0 && (
        <p className="alert warning no-print" role="status">{t("payroll.anomalies")} : {slip.anomaly_flags.map((f) => t(`payroll.anomaly.${f.split(":")[0]}`)).join(" · ")}</p>
      )}
      {excluded && <p className="alert warning no-print">{t("payroll.excluded_notice")}</p>}
      <PrintButton label={t("payroll.print")} />
      <Payslip slip={slip} locale={locale} />
      {slip.can_toggle && can(session.me, "payroll.prepare") && (
        <section className="card no-print">
          <h2>{excluded ? t("payroll.include_title") : t("payroll.exclude_title")}</h2>
          <ActionForm action={postTo.bind(null, locale, "POST", `/payroll-run-items/${id}/${excluded ? "include" : "exclude"}`,
            JSON.stringify([{ name: "comment", type: "textarea", required: !excluded }]), revalidate)}
            submitLabel={excluded ? t("payroll.include") : t("payroll.exclude")} danger={!excluded}>
            <TextAreaField name="comment" id="x-comment" label={t("res.fields.comment")} required={!excluded} />
          </ActionForm>
        </section>
      )}
    </div>
  );
}
