import { getTranslations, setRequestLocale } from "next-intl/server";
import { forbidden } from "@/components/Forbidden";
import { tryApi } from "@/lib/data";
import { formatDate } from "@/lib/format";
import { can, getSession } from "@/lib/session";

type Row = { employee_id: string; employee: { employee_number: string; full_name: string }; birth_date: string; projected_retirement_date: string;
  retirement_basis: "age" | "length_of_service";
  overdue: boolean; within_notice: boolean; exit_id: string | null };
type Meta = { age_limit: number | null; max_service_years: number | null; notice_months: number | null; months: number; total: number };

/** Prévisions de départs à la retraite : âge limite ou durée de carrière maximale (loi 16/013, art. 80). */
export default async function ForecastPage({ params, searchParams }: { params: Promise<{ locale: string }>; searchParams: Promise<{ months?: string }> }) {
  const { locale } = await params;
  setRequestLocale(locale);
  const session = await getSession(locale);
  if (session.status !== "ok") return null;
  if (!can(session.me, "exits.view")) return forbidden(locale);
  const t = await getTranslations();
  const months = Number((await searchParams).months) || null;
  const res = await tryApi<{ data: Row[]; meta: Meta }>(`/retirement-forecast${months ? `?months=${Math.min(Math.max(months, 1), 240)}` : ""}`, locale);
  if (!res) return <p className="card muted">{t("res.empty")}</p>;
  const { data, meta } = res;
  const manage = can(session.me, "exits.manage");

  return (
    <div className="stack">
      <p className="muted">{t("exits.forecast_intro")}</p>
      {meta.age_limit === null && meta.max_service_years === null ? (
        <p className="card">{t("exits.no_age_limit")} {can(session.me, "settings.manage") && <a href={`/${locale}/settings`}>{t("exits.open_settings")}</a>}</p>
      ) : (
        <>
          <form className="toolbar" method="get">
            <label>{t("exits.horizon")} <input type="number" name="months" min={1} max={240} defaultValue={meta.months} style={{ width: "6rem" }} /></label>
            <button type="submit" className="button secondary">{t("res.filter")}</button>
            <span className="muted">{[meta.age_limit !== null ? t("exits.age_limit", { age: meta.age_limit }) : null,
              meta.max_service_years !== null ? t("exits.max_service", { years: meta.max_service_years }) : null].filter(Boolean).join(" · ")}{meta.notice_months !== null ? ` · ${t("exits.notice", { months: meta.notice_months })}` : ""}</span>
          </form>
          {data.length === 0 ? <p className="muted">{t("exits.none_forecast", { months: meta.months })}</p> : (
            <div className="table-wrap"><table className="data">
              <thead><tr><th scope="col">{t("res.fields.employee")}</th><th scope="col">{t("res.fields.birth_date")}</th>
                <th scope="col">{t("exits.projected_date")}</th><th scope="col">{t("exits.basis")}</th><th scope="col">{t("res.fields.status")}</th></tr></thead>
              <tbody>{data.map((r) => (
                <tr key={r.employee_id}>
                  <td><a href={`/${locale}/employees/${r.employee_id}`}>{r.employee.full_name}</a> <span className="muted">{r.employee.employee_number}</span></td>
                  <td>{formatDate(r.birth_date, locale)}</td>
                  <td>{formatDate(r.projected_retirement_date, locale)}
                    {r.overdue ? <span className="badge status-rejected"> {t("exits.overdue")}</span> : r.within_notice ? <span className="badge status-submitted"> {t("exits.within_notice")}</span> : null}</td>
                  <td>{t(`exits.basis_${r.retirement_basis}`)}</td>
                  <td>{r.exit_id ? <a href={`/${locale}/exits/records/${r.exit_id}`}>{t("exits.exit_opened")}</a>
                    : manage ? <a href={`/${locale}/exits/records?employee_id=${r.employee_id}`}>{t("exits.start_exit")}</a> : "—"}</td>
                </tr>
              ))}</tbody>
            </table></div>
          )}
        </>
      )}
    </div>
  );
}
