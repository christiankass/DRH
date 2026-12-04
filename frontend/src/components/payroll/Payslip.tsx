import { getTranslations } from "next-intl/server";
import { formatDate, formatMoney, formatNumber } from "@/lib/format";

export type PayslipData = {
  id: string; payslip_number: string | null; language: string;
  organization: { code: string; name: string };
  period: { code: string; period_start: string; period_end: string; payment_date: string | null };
  run: { id: string; run_number: number; run_type: string; status: string };
  employee: { id: string; employee_number: string; full_name: string; department: string | null; position: string | null; grade: string | null; step: number | null; hire_date: string | null };
  lines: { component_code: string; component_type: string; section: string; label: string; base_amount: number | null; rate: number | null;
    quantity: number | null; amount: number; original_amount: number | null; original_currency: string | null; rule_version: number | null }[];
  currency: string; worked_days: number | null;
  totals: { gross: number; deductions: number; employee_contributions: number; taxes: number; net: number; employer_contributions: number };
  payment_method: { method: string; provider_name: string | null; account: string | null } | null;
  anomaly_flags: string[]; status: string; previous_net_amount: number | null; can_toggle: boolean;
};

const SECTIONS = ["earnings", "deductions", "employer", "info"] as const;

/** Bulletin de paie (lignes figées du calcul), imprimable ; libellés dans la langue du bulletin. */
export async function Payslip({ slip, locale }: { slip: PayslipData; locale: string }) {
  const t = await getTranslations({ locale: slip.language === "en" ? "en" : locale });
  const money = (v: number) => formatMoney(v, slip.currency, locale);
  const num = (v: number | null) => (v === null || v === undefined ? "" : formatNumber(v, locale));
  return (
    <article className="card payslip" aria-label={t("payroll.payslip_title")}>
      <header className="row2">
        <div>
          <h2>{slip.organization.name}</h2>
          <p className="muted">{t("payroll.payslip_title")} · {slip.payslip_number ?? t("payroll.payslip_draft")}</p>
        </div>
        <dl className="props">
          <dt>{t("res.fields.payroll_period_id")}</dt><dd>{slip.period.code} ({formatDate(slip.period.period_start, locale)} – {formatDate(slip.period.period_end, locale)})</dd>
          {slip.period.payment_date && <><dt>{t("res.fields.payment_date")}</dt><dd>{formatDate(slip.period.payment_date, locale)}</dd></>}
          <dt>{t("res.fields.run_type")}</dt><dd>{t(`res.options.run_type.${slip.run.run_type}`)}</dd>
        </dl>
      </header>
      <dl className="props">
        <dt>{t("res.fields.employee")}</dt><dd>{slip.employee.full_name} ({slip.employee.employee_number})</dd>
        {slip.employee.position && <><dt>{t("res.fields.position_id")}</dt><dd>{slip.employee.position}</dd></>}
        {slip.employee.department && <><dt>{t("res.fields.department_id")}</dt><dd>{slip.employee.department}</dd></>}
        {slip.employee.grade && <><dt>{t("res.fields.job_grade_id")}</dt><dd>{slip.employee.grade}{slip.employee.step ? ` · ${t("res.fields.step")} ${slip.employee.step}` : ""}</dd></>}
        {slip.worked_days !== null && <><dt>{t("payroll.worked_days")}</dt><dd>{num(slip.worked_days)}</dd></>}
      </dl>
      {SECTIONS.map((section) => {
        const lines = slip.lines.filter((l) => l.section === section);
        if (lines.length === 0) return null;
        return (
          <div className="table-wrap" key={section}>
            <table className="data">
              <caption>{t(`res.options.payslip_section.${section}`)}</caption>
              <thead><tr>
                <th scope="col">{t("payroll.cols.component")}</th><th scope="col" className="num">{t("payroll.cols.base")}</th>
                <th scope="col" className="num">{t("payroll.cols.rate")}</th><th scope="col" className="num">{t("payroll.cols.quantity")}</th>
                <th scope="col" className="num">{t("payroll.cols.amount")}</th>
              </tr></thead>
              <tbody>
                {lines.map((l, i) => (
                  <tr key={`${l.component_code}-${i}`}>
                    <td>{l.label} <span className="muted">({l.component_code}{l.rule_version ? ` v${l.rule_version}` : ""})</span>
                      {l.original_currency && <span className="muted"> · {formatMoney(l.original_amount ?? 0, l.original_currency, locale)}</span>}</td>
                    <td className="num">{l.base_amount !== null ? money(l.base_amount) : ""}</td>
                    <td className="num">{num(l.rate)}</td><td className="num">{num(l.quantity)}</td>
                    <td className="num">{money(l.amount)}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        );
      })}
      <dl className="props totals">
        <dt>{t("payroll.totals.gross")}</dt><dd>{money(slip.totals.gross)}</dd>
        <dt>{t("payroll.totals.employee_contributions")}</dt><dd>{money(slip.totals.employee_contributions)}</dd>
        <dt>{t("payroll.totals.taxes")}</dt><dd>{money(slip.totals.taxes)}</dd>
        <dt>{t("payroll.totals.deductions")}</dt><dd>{money(slip.totals.deductions)}</dd>
        <dt><strong>{t("payroll.totals.net")}</strong></dt><dd><strong>{money(slip.totals.net)}</strong></dd>
        <dt>{t("payroll.totals.employer_contributions")}</dt><dd>{money(slip.totals.employer_contributions)}</dd>
      </dl>
      {slip.payment_method && (
        <p className="muted">{t("payroll.paid_by")} {t(`res.options.payment_method.${slip.payment_method.method}`)}
          {slip.payment_method.provider_name ? ` · ${slip.payment_method.provider_name}` : ""}{slip.payment_method.account ? ` · ${slip.payment_method.account}` : ""}</p>
      )}
    </article>
  );
}
