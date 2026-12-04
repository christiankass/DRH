import { getTranslations, setRequestLocale } from "next-intl/server";
import { forbidden } from "@/components/Forbidden";
import { Bars } from "@/components/reports/Bars";
import { api } from "@/lib/api";
import { formatNumber } from "@/lib/format";
import { reportSession } from "../guard";

type Row = { key: string | null; label: string | null; headcount: number; women: number; share: number };
type Band = { from: number; to: number; F: number; M: number };

const DIMENSIONS = ["department", "province", "job_category", "contract_type", "sex", "lifecycle_status"] as const;

/** Effectifs par unité, province, catégorie, type de contrat, sexe, statut ; pyramide des âges. */
export default async function WorkforcePage({ params }: { params: Promise<{ locale: string }> }) {
  const { locale } = await params;
  setRequestLocale(locale);
  const s = await reportSession(locale);
  if (!s.me) return null;
  if (!s.ok) return forbidden(locale);
  const t = await getTranslations();
  const data = (await api<{ data: Record<string, Row[]> & { age_bands: Band[] } }>("/reports/workforce", { locale })).data;
  const label = (d: string, r: Row) => {
    if (d === "sex") return r.key ? t(`reports.sex.${r.key}`) : t("reports.unknown");
    if (d === "lifecycle_status") return r.key ? t(`res.options.lifecycle_status.${r.key}`) : t("reports.unknown");
    return r.label ?? t("reports.unassigned");
  };
  const bands = [...data.age_bands].reverse();

  return (
    <>
      <p className="muted">{t("reports.workforce_intro")}</p>
      <div className="grid" style={{ gridTemplateColumns: "repeat(auto-fill, minmax(420px, 1fr))" }}>
        {DIMENSIONS.map((d) => (
          <section key={d} className="card">
            {data[d].length === 0 ? <p className="muted">{t("res.empty")}</p> : (
              <Bars locale={locale} caption={t(`reports.dimension.${d}`)}
                rows={data[d].map((r) => ({ label: label(d, r), value: r.headcount, note: `${formatNumber(r.share, locale)} %` }))} />
            )}
          </section>
        ))}
      </div>
      <section className="card">
        <h2>{t("reports.age_pyramid")}</h2>
        {bands.length === 0 ? <p className="muted">{t("res.empty")}</p> : (
          <table className="data">
            <thead><tr><th scope="col">{t("reports.age_band")}</th><th scope="col">{t("reports.sex.F")}</th><th scope="col">{t("reports.sex.M")}</th></tr></thead>
            <tbody>{bands.map((b) => (
              <tr key={b.from}><th scope="row" style={{ fontWeight: "normal" }}>{t("reports.age_range", { from: b.from, to: b.to })}</th>
                <td>{formatNumber(b.F, locale)}</td><td>{formatNumber(b.M, locale)}</td></tr>
            ))}</tbody>
          </table>
        )}
      </section>
    </>
  );
}
