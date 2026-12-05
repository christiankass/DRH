import { getTranslations, setRequestLocale } from "next-intl/server";
import { forbidden } from "@/components/Forbidden";
import { Bars } from "@/components/reports/Bars";
import { api } from "@/lib/api";
import { formatNumber } from "@/lib/format";
import { reportSession } from "../guard";

type Data = { age_limit: number | null; max_service_years: number | null; forecast: Record<string, number>; exits: { year: number; exit_type: string; count: number }[] };

/** Départs prévus (retraite : âge limite ou durée de carrière paramétrés) et départs constatés par type et par année. */
export default async function RetirementsReportPage({ params }: { params: Promise<{ locale: string }> }) {
  const { locale } = await params;
  setRequestLocale(locale);
  const s = await reportSession(locale);
  if (!s.me) return null;
  if (!s.ok) return forbidden(locale);
  const t = await getTranslations();
  const d = (await api<{ data: Data }>("/reports/retirements", { locale })).data;
  const years = [...new Set(d.exits.map((e) => e.year))].sort();
  const types = [...new Set(d.exits.map((e) => e.exit_type))];
  return (
    <>
      <section className="card">
        <h2>{t("reports.forecast_title")}</h2>
        {d.age_limit === null && d.max_service_years === null ? <p>{t("exits.no_age_limit")}</p> : Object.keys(d.forecast).length === 0 ? <p className="muted">{t("res.empty")}</p> : (
          <Bars locale={locale} caption={[d.age_limit !== null ? t("exits.age_limit", { age: d.age_limit }) : null,
            d.max_service_years !== null ? t("exits.max_service", { years: d.max_service_years }) : null].filter(Boolean).join(" · ")}
            rows={Object.entries(d.forecast).map(([year, n]) => ({ label: year, value: n }))} />
        )}
      </section>
      <section className="card">
        <h2>{t("reports.exits_title")}</h2>
        {years.length === 0 ? <p className="muted">{t("res.empty")}</p> : (
          <div className="table-wrap"><table className="data">
            <thead><tr><th scope="col">{t("res.fields.exit_type")}</th>{years.map((y) => <th key={y} scope="col">{y}</th>)}</tr></thead>
            <tbody>{types.map((ty) => (
              <tr key={ty}><th scope="row" style={{ fontWeight: "normal" }}>{t(`res.options.exit_type.${ty}`)}</th>
                {years.map((y) => <td key={y}>{formatNumber(d.exits.find((e) => e.year === y && e.exit_type === ty)?.count ?? 0, locale)}</td>)}</tr>
            ))}</tbody>
          </table></div>
        )}
      </section>
    </>
  );
}
