import { getTranslations, setRequestLocale } from "next-intl/server";
import { forbidden } from "@/components/Forbidden";
import { api } from "@/lib/api";
import { formatNumber } from "@/lib/format";
import { reportSession } from "../guard";

type Row = { department_id: string | null; department: string | null; employees: number; days_present: number; days_late: number; days_absent: number;
  days_expected: number; late_minutes: number; overtime_minutes: number; absenteeism_rate: number | null };

/** Présences d'un mois par unité : jours présents, retards, absences, taux d'absentéisme, heures supplémentaires. */
export default async function AttendanceReportPage({ params, searchParams }: { params: Promise<{ locale: string }>; searchParams: Promise<{ month?: string }> }) {
  const { locale } = await params;
  setRequestLocale(locale);
  const s = await reportSession(locale);
  if (!s.me) return null;
  if (!s.ok) return forbidden(locale);
  const t = await getTranslations();
  const q = (await searchParams).month;
  const month = q && /^\d{4}-\d{2}$/.test(q) ? q : null;
  const res = await api<{ data: Row[]; meta: { month: string } }>(`/reports/attendance${month ? `?month=${month}` : ""}`, { locale });
  return (
    <>
      <p className="muted">{t("reports.attendance_intro")}</p>
      <form className="toolbar" method="get">
        <label>{t("reports.month")} <input type="month" name="month" defaultValue={res.meta.month} /></label>
        <button type="submit" className="button secondary">{t("res.filter")}</button>
      </form>
      {res.data.length === 0 ? <p className="muted">{t("reports.no_attendance")}</p> : (
        <div className="table-wrap"><table className="data">
          <thead><tr><th scope="col">{t("reports.department")}</th><th scope="col">{t("reports.employees")}</th><th scope="col">{t("reports.days_present")}</th>
            <th scope="col">{t("reports.days_late")}</th><th scope="col">{t("reports.days_absent")}</th><th scope="col">{t("reports.absenteeism")}</th>
            <th scope="col">{t("reports.overtime_hours")}</th></tr></thead>
          <tbody>{res.data.map((r) => (
            <tr key={r.department_id ?? "none"}><td>{r.department ?? t("reports.unassigned")}</td><td>{formatNumber(r.employees, locale)}</td>
              <td>{formatNumber(r.days_present, locale)}</td><td>{formatNumber(r.days_late, locale)}</td><td>{formatNumber(r.days_absent, locale)}</td>
              <td>{r.absenteeism_rate === null ? "—" : `${formatNumber(r.absenteeism_rate, locale)} %`}</td>
              <td>{formatNumber(Math.round(r.overtime_minutes / 6) / 10, locale)}</td></tr>
          ))}</tbody>
        </table></div>
      )}
    </>
  );
}
