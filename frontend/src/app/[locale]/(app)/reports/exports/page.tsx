import { getTranslations, setRequestLocale } from "next-intl/server";
import { forbidden } from "@/components/Forbidden";
import { ExportForm } from "@/components/reports/ExportForm";
import { api } from "@/lib/api";
import { formatDateTime, formatNumber } from "@/lib/format";
import { requestExport } from "@/lib/report-actions";
import { reportSession } from "../guard";

type Row = { id: string; export_type: string; format: string; filters: Record<string, string> | null; row_count: number | null;
  contains_sensitive: boolean; justification: string | null; user: string | null; created_at: string };

const TYPES = ["workforce", "positions", "attendance", "retirements", "directory"];

/** Exports CSV contrôlés et registre des exports de l'institution. */
export default async function ExportsPage({ params }: { params: Promise<{ locale: string }> }) {
  const { locale } = await params;
  setRequestLocale(locale);
  const s = await reportSession(locale, "reports.export");
  if (!s.me) return null;
  if (!s.ok) return forbidden(locale);
  const t = await getTranslations();
  const rows = (await api<{ data: Row[] }>("/data-exports", { locale })).data;
  return (
    <>
      <section className="card">
        <h2>{t("reports.export_title")}</h2>
        <p className="muted">{t("reports.export_intro")}</p>
        <ExportForm action={requestExport.bind(null, locale)} sensitive={["directory"]}
          types={TYPES.map((v) => ({ value: v, label: t(`reports.export_types.${v}`) }))} />
      </section>
      <section>
        <h2>{t("reports.registry")}</h2>
        {rows.length === 0 ? <p className="muted">{t("res.empty")}</p> : (
          <div className="table-wrap"><table className="data">
            <thead><tr><th scope="col">{t("reports.date")}</th><th scope="col">{t("reports.user")}</th><th scope="col">{t("reports.export_type")}</th>
              <th scope="col">{t("reports.rows")}</th><th scope="col">{t("reports.justification")}</th></tr></thead>
            <tbody>{rows.map((r) => (
              <tr key={r.id}><td>{formatDateTime(r.created_at, locale)}</td><td>{r.user ?? "—"}</td>
                <td>{t(`reports.export_types.${r.export_type}`)}{r.filters?.month ? ` (${r.filters.month})` : ""}
                  {r.contains_sensitive && <span className="badge status-rejected"> {t("reports.personal_data")}</span>}</td>
                <td>{r.row_count === null ? t("reports.not_downloaded") : formatNumber(r.row_count, locale)}</td>
                <td>{r.justification ?? "—"}</td></tr>
            ))}</tbody>
          </table></div>
        )}
      </section>
    </>
  );
}
