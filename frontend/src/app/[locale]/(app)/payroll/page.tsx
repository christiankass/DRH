import { getTranslations, setRequestLocale } from "next-intl/server";
import { forbidden } from "@/components/Forbidden";
import { ActionForm } from "@/components/forms/ActionForm";
import { SelectField, TextAreaField } from "@/components/forms/Fields";
import { api } from "@/lib/api";
import { formatDateTime, formatMoney, formatNumber } from "@/lib/format";
import { postAndOpen } from "@/lib/resource-actions";
import { RUN_TYPES } from "@/lib/resources/modules/payroll";
import { loadOptions } from "@/lib/resources/options";
import type { FieldDef } from "@/lib/resources/types";
import { can, getSession } from "@/lib/session";

export type RunRow = {
  id: string; label: string; run_number: number; run_type: string; status: string; currency: string;
  period: { id: string; code: string; period_start: string; period_end: string; status: string };
  employee_count: number | null; total_gross: number | null; total_net: number | null; total_employer_cost: number | null; calculated_at: string | null;
};

const CREATE: FieldDef[] = [{ name: "payroll_period_id", type: "text", required: true }, { name: "run_type", type: "text", required: true },
  { name: "department_id", type: "text" }, { name: "employee_id", type: "text" }, { name: "notes", type: "textarea" }];

/** Paie (M09) : exécutions de paie par période et lancement d'un nouveau calcul. */
export default async function PayrollRunsPage({ params, searchParams }: {
  params: Promise<{ locale: string }>; searchParams: Promise<Record<string, string | undefined>>;
}) {
  const { locale } = await params;
  const query = await searchParams;
  setRequestLocale(locale);
  const session = await getSession(locale);
  if (session.status !== "ok") return null;
  if (!can(session.me, "payroll.view")) return forbidden(locale);
  const t = await getTranslations();
  const prepare = can(session.me, "payroll.prepare");
  const qs = new URLSearchParams(Object.fromEntries(Object.entries({ payroll_period_id: query.payroll_period_id, status: query.status }).filter(([, v]) => v)) as Record<string, string>);
  const [runs, periods, departments, employees] = await Promise.all([
    api<{ data: RunRow[] }>(`/payroll-runs?${qs}`, { locale }),
    loadOptions("payroll-periods", locale),
    prepare ? loadOptions("departments", locale) : Promise.resolve([]),
    prepare ? loadOptions("employees", locale) : Promise.resolve([]),
  ]);
  const money = (v: number | null, c: string) => (v === null ? "—" : formatMoney(v, c, locale));

  return (
    <div className="stack">
      <h1>{t("nav.items.payroll")}</h1>
      <p className="muted">{t("payroll.intro")}</p>
      <form className="toolbar" method="get">
        <SelectField name="payroll_period_id" id="f-period" label={t("res.fields.payroll_period_id")} options={periods} defaultValue={query.payroll_period_id ?? null} emptyLabel={t("res.all")} />
        <button className="button secondary" type="submit">{t("res.filter")}</button>
      </form>
      {runs.data.length === 0 ? <p className="card muted">{t("payroll.no_runs")}</p> : (
        <div className="table-wrap">
          <table className="data">
            <thead><tr>
              <th scope="col">{t("payroll.cols.run")}</th><th scope="col">{t("res.fields.run_type")}</th><th scope="col">{t("res.fields.status")}</th>
              <th scope="col" className="num">{t("payroll.cols.employees")}</th><th scope="col" className="num">{t("payroll.totals.gross")}</th>
              <th scope="col" className="num">{t("payroll.totals.net")}</th><th scope="col">{t("payroll.cols.calculated_at")}</th>
            </tr></thead>
            <tbody>
              {runs.data.map((r) => (
                <tr key={r.id}>
                  <td><a href={`/${locale}/payroll/runs/${r.id}`}>{r.label}</a></td>
                  <td>{t(`res.options.run_type.${r.run_type}`)}</td>
                  <td><span className={`badge status-${r.status}`}>{t(`res.options.status.${r.status}`)}</span></td>
                  <td className="num">{r.employee_count === null ? "—" : formatNumber(r.employee_count, locale)}</td>
                  <td className="num">{money(r.total_gross, r.currency)}</td><td className="num">{money(r.total_net, r.currency)}</td>
                  <td>{formatDateTime(r.calculated_at, locale)}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
      {prepare && (
        <section className="card">
          <h2>{t("payroll.new_run")}</h2>
          <p className="muted">{t("payroll.new_run_intro")}</p>
          <ActionForm action={postAndOpen.bind(null, locale, "/payroll-runs", JSON.stringify(CREATE), `/${locale}/payroll/runs`)} submitLabel={t("payroll.create_run")}>
            <SelectField name="payroll_period_id" id="r-period" label={t("res.fields.payroll_period_id")} options={periods} required emptyLabel={t("forms.choose")} />
            <SelectField name="run_type" id="r-type" label={t("res.fields.run_type")} required defaultValue="regular"
              options={RUN_TYPES.map((v) => ({ value: v, label: t(`res.options.run_type.${v}`) }))} />
            <SelectField name="department_id" id="r-dept" label={t("res.fields.department_id")} options={departments} emptyLabel={t("res.all")} />
            <SelectField name="employee_id" id="r-emp" label={t("res.fields.employee_id")} options={employees} emptyLabel={t("res.all")} help={t("payroll.employee_scope_help")} />
            <TextAreaField name="notes" id="r-notes" label={t("res.fields.notes")} />
          </ActionForm>
        </section>
      )}
    </div>
  );
}
