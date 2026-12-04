import { getTranslations, setRequestLocale } from "next-intl/server";
import { AttendanceImportForm } from "@/components/AttendanceImportForm";
import { forbidden } from "@/components/Forbidden";
import { ActionForm } from "@/components/forms/ActionForm";
import { SelectField, TextField } from "@/components/forms/Fields";
import { api } from "@/lib/api";
import { formatNumber } from "@/lib/format";
import { postTo, uploadTo } from "@/lib/resource-actions";
import { loadOptions } from "@/lib/resources/options";
import type { FieldDef } from "@/lib/resources/types";
import { can, getSession } from "@/lib/session";

type MonthlyRow = {
  employee: { id: string; employee_number: string; full_name: string };
  days_expected: number; days_present: number; days_late: number; days_absent: number;
  late_minutes: number; overtime_minutes: number; absenteeism_rate: number | null; punctuality_rate: number | null;
};

const CONSOLIDATE_FIELDS: FieldDef[] = [
  { name: "from", type: "date", required: true }, { name: "to", type: "date", required: true },
  { name: "department_id", type: "reference", source: "departments" }, { name: "employee_id", type: "reference", source: "employees" },
];

/** Présences (M07) : calcul des journées, import de pointages, synthèse mensuelle. */
export default async function AttendanceOverviewPage({ params, searchParams }: {
  params: Promise<{ locale: string }>; searchParams: Promise<Record<string, string | undefined>>;
}) {
  const { locale } = await params;
  const query = await searchParams;
  setRequestLocale(locale);
  const session = await getSession(locale);
  if (session.status !== "ok") return null;
  if (!can(session.me, "attendance.view")) return forbidden(locale);
  const t = await getTranslations();
  const adjust = can(session.me, "attendance.adjust");
  const now = new Date();
  const month = /^\d{4}-\d{2}$/.test(query.month ?? "") ? query.month! : `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, "0")}`;
  const department = query.department_id ?? "";
  const [monthly, departments, employees] = await Promise.all([
    api<{ data: MonthlyRow[] }>(`/attendance-summaries/monthly?month=${month}${department ? `&department_id=${encodeURIComponent(department)}` : ""}`, { locale }),
    loadOptions("departments", locale),
    adjust ? loadOptions("employees", locale) : Promise.resolve([]),
  ]);
  const firstDay = `${month}-01`;
  const today = now.toISOString().slice(0, 10);
  const [y, m] = month.split("-").map(Number);
  const lastDay = new Date(Date.UTC(y, m, 0)).toISOString().slice(0, 10);
  const rate = (v: number | null) => (v === null ? "—" : `${formatNumber(v, locale)} %`);

  return (
    <div className="stack">
      <h1>{t("nav.items.attendance")}</h1>
      <p className="muted">{t("attendance.intro")}</p>

      {adjust && (
        <div className="row2">
          <section className="card">
            <h2>{t("attendance.consolidate_title")}</h2>
            <p className="muted">{t("attendance.consolidate_intro")}</p>
            <ActionForm action={postTo.bind(null, locale, "POST", "/attendance-summaries/consolidate", JSON.stringify(CONSOLIDATE_FIELDS), `/${locale}/attendance`)}
              submitLabel={t("attendance.consolidate_submit")} successMessage={t("attendance.consolidated")}>
              <div className="row2">
                <TextField name="from" type="date" label={t("res.fields.from")} required defaultValue={firstDay} />
                <TextField name="to" type="date" label={t("res.fields.to")} required defaultValue={today < lastDay ? today : lastDay} />
                <SelectField name="department_id" label={t("res.fields.department_id")} options={departments} emptyLabel={t("res.all")} />
                <SelectField name="employee_id" label={t("res.fields.employee_id")} options={employees} emptyLabel={t("res.all")} />
              </div>
            </ActionForm>
          </section>
          <section className="card">
            <h2>{t("attendance.import_title")}</h2>
            <AttendanceImportForm action={uploadTo.bind(null, locale, "/attendance-events/import", `/${locale}/attendance`)} />
          </section>
        </div>
      )}

      <section>
        <h2>{t("attendance.monthly_title")}</h2>
        <form className="toolbar" method="get">
          <TextField name="month" id="m-month" type="month" label={t("attendance.month")} defaultValue={month} />
          <SelectField name="department_id" id="m-department_id" label={t("res.fields.department_id")} options={departments} defaultValue={department || null} emptyLabel={t("res.all")} />
          <button className="button secondary" type="submit">{t("res.filter")}</button>
        </form>
        {monthly.data.length === 0 ? <p className="card muted">{t("attendance.monthly_empty")}</p> : (
          <div className="table-wrap">
            <table className="data">
              <thead>
                <tr>
                  <th scope="col">{t("res.fields.employee")}</th>
                  {["days_expected", "days_present", "days_late", "days_absent", "late_minutes", "overtime_minutes", "absenteeism_rate", "punctuality_rate"].map((k) => (
                    <th key={k} scope="col" className="num">{t(`attendance.cols.${k}`)}</th>
                  ))}
                </tr>
              </thead>
              <tbody>
                {monthly.data.map((r) => (
                  <tr key={r.employee.id}>
                    <td><a href={`/${locale}/attendance/days?employee_id=${r.employee.id}&from=${firstDay}`}>{r.employee.full_name}</a> <span className="muted">({r.employee.employee_number})</span></td>
                    {[r.days_expected, r.days_present, r.days_late, r.days_absent, r.late_minutes, r.overtime_minutes].map((v, i) => (
                      <td key={i} className="num">{formatNumber(v, locale)}</td>
                    ))}
                    <td className="num">{rate(r.absenteeism_rate)}</td>
                    <td className="num">{rate(r.punctuality_rate)}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </section>
    </div>
  );
}
