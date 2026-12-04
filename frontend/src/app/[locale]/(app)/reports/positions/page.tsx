import { getTranslations, setRequestLocale } from "next-intl/server";
import { forbidden } from "@/components/Forbidden";
import { api } from "@/lib/api";
import { formatNumber } from "@/lib/format";
import { reportSession } from "../guard";

type Row = { position_id: string; code: string; title: string | null; department: string | null; budgeted_headcount: number; occupied: number; vacancies: number };
type Meta = { budgeted: number; occupied: number; vacancies: number };

/** Postes budgétisés, occupés et vacants. */
export default async function PositionsPage({ params, searchParams }: { params: Promise<{ locale: string }>; searchParams: Promise<{ vacant?: string }> }) {
  const { locale } = await params;
  setRequestLocale(locale);
  const s = await reportSession(locale);
  if (!s.me) return null;
  if (!s.ok) return forbidden(locale);
  const t = await getTranslations();
  const vacant = (await searchParams).vacant === "1";
  const res = await api<{ data: Row[]; meta: Meta }>(`/reports/positions${vacant ? "?vacant_only=1" : ""}`, { locale });
  const m = res.meta;
  return (
    <>
      <p className="muted">{t("reports.positions_intro", { budgeted: formatNumber(m.budgeted, locale), occupied: formatNumber(m.occupied, locale), vacancies: formatNumber(m.vacancies, locale) })}</p>
      <p><a href={`/${locale}/reports/positions${vacant ? "" : "?vacant=1"}`}>{vacant ? t("reports.show_all") : t("reports.show_vacant")}</a></p>
      {res.data.length === 0 ? <p className="muted">{t("res.empty")}</p> : (
        <div className="table-wrap"><table className="data">
          <thead><tr><th scope="col">{t("res.fields.code")}</th><th scope="col">{t("reports.position")}</th><th scope="col">{t("reports.department")}</th>
            <th scope="col">{t("reports.budgeted")}</th><th scope="col">{t("reports.occupied")}</th><th scope="col">{t("reports.vacant")}</th></tr></thead>
          <tbody>{res.data.map((r) => (
            <tr key={r.position_id}><td>{r.code}</td><td>{r.title}</td><td>{r.department ?? "—"}</td>
              <td>{formatNumber(r.budgeted_headcount, locale)}</td><td>{formatNumber(r.occupied, locale)}</td>
              <td>{r.vacancies > 0 ? <strong>{formatNumber(r.vacancies, locale)}</strong> : "0"}</td></tr>
          ))}</tbody>
        </table></div>
      )}
    </>
  );
}
