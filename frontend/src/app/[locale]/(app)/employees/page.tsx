import { getTranslations, setRequestLocale } from "next-intl/server";
import { forbidden } from "@/components/Forbidden";
import { Pagination } from "@/components/resource/Pagination";
import { api } from "@/lib/api";
import { LIFECYCLE, type EmployeeRow } from "@/lib/employees";
import { formatDate } from "@/lib/format";
import { loadOptions } from "@/lib/resources/options";
import { can, getSession } from "@/lib/session";
import type { Paginated } from "@/lib/types";

export async function generateMetadata({ params }: { params: Promise<{ locale: string }> }) {
  const { locale } = await params;
  return { title: (await getTranslations({ locale, namespace: "nav.items" }))("employees") };
}

/** Annuaire du personnel (M03) : recherche, filtres par unité, site, statut. */
export default async function EmployeesPage({ params, searchParams }: { params: Promise<{ locale: string }>; searchParams: Promise<Record<string, string | undefined>> }) {
  const { locale } = await params;
  const q = await searchParams;
  setRequestLocale(locale);
  const session = await getSession(locale);
  if (session.status !== "ok") return null;
  if (!can(session.me, "employees.view")) return forbidden(locale);
  const t = await getTranslations();
  const filters = { q: q.q, status: q.status, department_id: q.department_id, site_id: q.site_id, sex: q.sex };
  const query = new URLSearchParams({ per_page: "50", page: q.page ?? "1" });
  Object.entries(filters).forEach(([k, v]) => v && query.set(k, v));
  const [list, departments, sites] = await Promise.all([
    api<Paginated<EmployeeRow>>(`/employees?${query}`, { locale }),
    loadOptions("departments", locale),
    loadOptions("sites", locale),
  ]);

  return (
    <div className="stack">
      <div className="page-head">
        <h1>{t("nav.items.employees")}</h1>
        {can(session.me, "employees.manage") && <a className="button" href={`/${locale}/employees/new`}>{t("employees.hire")}</a>}
      </div>
      <form className="toolbar" role="search" method="get">
        <div className="field"><label htmlFor="q">{t("employees.search")}</label><input id="q" name="q" defaultValue={q.q ?? ""} placeholder={t("employees.search_placeholder")} /></div>
        <div className="field">
          <label htmlFor="department_id">{t("res.fields.department_id")}</label>
          <select id="department_id" name="department_id" defaultValue={q.department_id ?? ""}>
            <option value="">{t("res.all")}</option>
            {departments.map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}
          </select>
        </div>
        <div className="field">
          <label htmlFor="site_id">{t("res.fields.site_id")}</label>
          <select id="site_id" name="site_id" defaultValue={q.site_id ?? ""}>
            <option value="">{t("res.all")}</option>
            {sites.map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}
          </select>
        </div>
        <div className="field">
          <label htmlFor="status">{t("employees.status_label")}</label>
          <select id="status" name="status" defaultValue={q.status ?? ""}>
            <option value="">{t("employees.in_service")}</option>
            {LIFECYCLE.map((s) => <option key={s} value={s}>{t(`employees.status.${s}`)}</option>)}
          </select>
        </div>
        <div className="field">
          <label htmlFor="sex">{t("employees.sex")}</label>
          <select id="sex" name="sex" defaultValue={q.sex ?? ""}>
            <option value="">{t("res.all")}</option>
            <option value="F">{t("employees.sex_F")}</option>
            <option value="M">{t("employees.sex_M")}</option>
          </select>
        </div>
        <button className="button secondary" type="submit">{t("res.filter")}</button>
      </form>
      <p className="muted" aria-live="polite">{t("res.count")}: {list.meta.total}</p>
      {list.data.length === 0 ? <p className="card muted">{t("employees.empty")}</p> : (
        <div className="table-wrap">
          <table className="data">
            <caption style={{ position: "absolute", left: -9999 }}>{t("nav.items.employees")}</caption>
            <thead>
              <tr>
                <th scope="col">{t("employees.number")}</th>
                <th scope="col">{t("employees.name")}</th>
                <th scope="col">{t("res.fields.department_id")}</th>
                <th scope="col">{t("res.fields.position_id")}</th>
                <th scope="col">{t("res.fields.job_grade_id")}</th>
                <th scope="col">{t("employees.hire_date")}</th>
                <th scope="col">{t("employees.status_label")}</th>
              </tr>
            </thead>
            <tbody>
              {list.data.map((e) => (
                <tr key={e.id}>
                  <td><a href={`/${locale}/employees/${e.id}`}>{e.employee_number}</a></td>
                  <td><a href={`/${locale}/employees/${e.id}`}><strong>{e.full_name}</strong></a></td>
                  <td>{e.department?.name_display ?? "—"}</td>
                  <td>{e.position?.name_display ?? "—"}</td>
                  <td>{e.job_grade ? `${e.job_grade.code}${e.grade_step ? ` · ${t("employees.step", { step: e.grade_step })}` : ""}` : "—"}</td>
                  <td>{formatDate(e.hire_date, locale)}</td>
                  <td><span className={`badge status-${e.lifecycle_status}`}>{t(`employees.status.${e.lifecycle_status}`)}</span></td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
      <Pagination meta={list.meta} query={filters} path={`/${locale}/employees`} />
    </div>
  );
}
