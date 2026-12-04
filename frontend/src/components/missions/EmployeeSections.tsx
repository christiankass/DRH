import { getTranslations } from "next-intl/server";
import { api } from "@/lib/api";
import { formatDate, formatNumber } from "@/lib/format";

type MissionRow = { id: string; reference_number: string; destination_text: string; departure_date: string; return_date: string; status: string };
type ExitRow = { id: string; exit_type: string; effective_date: string; status: string; is_effective: boolean; service_years: number | null };

/** Dossier agent : missions auxquelles l'agent a participé. */
export async function MissionsSection({ employeeId, locale }: { employeeId: string; locale: string }) {
  const t = await getTranslations();
  const rows = await api<{ data: MissionRow[] }>(`/missions?employee_id=${employeeId}&per_page=100`, { locale });
  return (
    <div className="stack">
      <h2>{t("nav.items.missions")}</h2>
      {rows.data.length === 0 ? <p className="muted">{t("res.empty")}</p> : (
        <ul className="card">{rows.data.map((m) => (
          <li key={m.id}><a href={`/${locale}/missions/orders/${m.id}`}>{m.reference_number}</a> · {m.destination_text} · {formatDate(m.departure_date, locale)} → {formatDate(m.return_date, locale)}
            {" "}· <span className={`badge status-${m.status}`}>{t(`res.options.status.${m.status}`)}</span></li>
        ))}</ul>
      )}
    </div>
  );
}

/** Dossier agent : départ (en cours ou effectif). */
export async function ExitSection({ employeeId, locale }: { employeeId: string; locale: string }) {
  const t = await getTranslations();
  const rows = await api<{ data: ExitRow[] }>(`/employee-exits?employee_id=${employeeId}&per_page=20`, { locale });
  if (rows.data.length === 0) return null;
  return (
    <div className="stack">
      <h2>{t("nav.items.exits")}</h2>
      <ul className="card">{rows.data.map((x) => (
        <li key={x.id}><a href={`/${locale}/exits/records/${x.id}`}>{t(`res.options.exit_type.${x.exit_type}`)}</a> · {formatDate(x.effective_date, locale)}
          {x.service_years !== null ? ` · ${t("exits.years_of_service", { years: formatNumber(x.service_years, locale) })}` : ""}
          {" "}· <span className={`badge status-${x.status}`}>{t(`res.options.status.${x.status}`)}</span></li>
      ))}</ul>
    </div>
  );
}
