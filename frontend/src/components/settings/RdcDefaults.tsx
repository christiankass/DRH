import { getTranslations } from "next-intl/server";
import { ActionForm } from "@/components/forms/ActionForm";
import { formatDate } from "@/lib/format";
import { applyRdcDefaults } from "@/lib/settings-actions";

type I18n = { fr: string; en: string };
type Row = { source: string; articles: string; status: "confirmed" | "to_verify"; note?: string };
export type RdcCatalog = {
  checked_on: string;
  sources: Record<string, { title: string; date: string; urls: string[] }>;
  settings: (Row & { key: string; value: unknown })[];
  leave_types: (Row & { code: string; name: I18n; entitlement_days?: number; is_active: boolean })[];
  payroll: (Row & { code: string; name: I18n; method: string; parameters: Record<string, unknown> })[];
  public_holidays: { source: string; years: number[]; days: { date: string; name: I18n }[] };
};

/** Règles officielles de la RDC : ce qui sera chargé, avec la source et le statut de chaque valeur. */
export async function RdcDefaults({ locale, catalog }: { locale: string; catalog: RdcCatalog }) {
  const t = await getTranslations();
  const name = (n: I18n) => (locale === "en" ? n.en : n.fr) || n.fr;
  const status = (s: Row["status"]) => (
    <span className={`badge ${s === "confirmed" ? "ok" : "warn"}`}>{t(`settings.rdc.${s}`)}</span>
  );
  const source = (r: { source: string; articles?: string }) => {
    const s = catalog.sources[r.source];
    const url = s?.urls[0];
    const title = s?.title ?? r.source;
    return (
      <>
        {url ? <a href={url} target="_blank" rel="noreferrer">{title}</a> : title}
        {r.articles ? <span className="muted"> — {r.articles}</span> : null}
      </>
    );
  };
  const expression = (p: RdcCatalog["payroll"][number]) => {
    if (p.method === "percentage") return `${p.parameters.rate} %`;
    const e = String(p.parameters.expression ?? "");
    return e.length > 60 ? `${e.slice(0, 60)}…` : e;
  };
  const holidays = catalog.public_holidays;

  return (
    <section className="card stack">
      <h2>{t("settings.rdc.title")}</h2>
      <p className="muted">{t("settings.rdc.intro")} {t("settings.rdc.checked_on", { date: formatDate(catalog.checked_on, locale) })}</p>
      <ActionForm action={applyRdcDefaults.bind(null, locale)} submitLabel={t("settings.rdc.apply")} confirm={t("settings.rdc.confirm")} />
      <details>
        <summary>
          {t("settings.rdc.groups.settings")}, {t("settings.rdc.groups.leave_types")}, {t("settings.rdc.groups.payroll")}, {t("settings.rdc.groups.public_holidays")}
        </summary>
        <div className="table-wrap"><table className="data">
          <thead><tr><th scope="col">{t("settings.rdc.col_item")}</th><th scope="col">{t("settings.rdc.col_value")}</th>
            <th scope="col">{t("settings.rdc.col_source")}</th><th scope="col">{t("settings.rdc.col_status")}</th></tr></thead>
          <tbody>
            {catalog.settings.map((s) => (
              <tr key={s.key}><td>{t(`settings.keys.${s.key.replace(/\./g, "_")}.label`)}</td><td>{String(s.value)}</td><td>{source(s)}</td><td>{status(s.status)}</td></tr>
            ))}
            {catalog.leave_types.map((l) => (
              <tr key={l.code}>
                <td>{name(l.name)}{l.is_active ? null : <span className="muted"> ({t("settings.rdc.inactive")})</span>}</td>
                <td>{l.entitlement_days != null ? t("settings.rdc.days", { n: l.entitlement_days }) : "—"}</td>
                <td>{source(l)}</td><td>{status(l.status)}</td>
              </tr>
            ))}
            {catalog.payroll.map((p) => (
              <tr key={p.code}>
                <td>{name(p.name)} <span className="muted">{p.code}</span></td>
                <td><code style={{ whiteSpace: "normal" }}>{expression(p)}</code></td>
                <td>{source(p)}</td><td>{status(p.status)}</td>
              </tr>
            ))}
            <tr>
              <td>{t("settings.rdc.groups.public_holidays")}</td>
              <td>{t("settings.rdc.holidays_note", { count: holidays.days.length, from: holidays.years[0], to: holidays.years[holidays.years.length - 1] })}</td>
              <td>{source({ source: holidays.source })}</td><td>{status("confirmed")}</td>
            </tr>
          </tbody>
        </table></div>
      </details>
    </section>
  );
}
