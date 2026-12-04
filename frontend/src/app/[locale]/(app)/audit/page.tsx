import { getTranslations, setRequestLocale } from "next-intl/server";
import { forbidden } from "@/components/Forbidden";
import { Pagination } from "@/components/resource/Pagination";
import { api } from "@/lib/api";
import { formatDateTime } from "@/lib/format";
import { AUDIT_ACTIONS, AUDIT_SOURCES } from "@/lib/resources/modules/audit";
import { can, getSession } from "@/lib/session";

type Row = { id: number; action: string; entity_type: string; entity_id: string | null; old_values: unknown; new_values: unknown; is_sensitive: boolean;
  justification: string | null; ip_address: string | null; source: string; occurred_at: string; user: { id: string; email: string | null } | null };
type Meta = { current_page: number; last_page: number; total: number };

const FILTERS = ["action", "entity_type", "entity_id", "source", "from", "to", "sensitive_only", "page"] as const;

/** Journal d'audit de l'institution (lecture seule, ajout seul) : chaque consultation est elle-même tracée. */
export default async function AuditLogPage({ params, searchParams }: { params: Promise<{ locale: string }>; searchParams: Promise<Record<string, string | undefined>> }) {
  const { locale } = await params;
  setRequestLocale(locale);
  const session = await getSession(locale);
  if (session.status !== "ok") return null;
  if (!can(session.me, "audit.view")) return forbidden(locale);
  const t = await getTranslations();
  const raw = await searchParams;
  const query: Record<string, string | undefined> = Object.fromEntries(FILTERS.map((k) => [k, raw[k] || undefined]));
  const qs = new URLSearchParams(Object.entries(query).filter(([, v]) => v) as [string, string][]).toString();
  const res = await api<{ data: Row[]; meta: Meta }>(`/audit-logs${qs ? `?${qs}` : ""}`, { locale });
  const label = (group: string, v: string) => (t.has(`audit.${group}.${v}`) ? t(`audit.${group}.${v}`) : v);
  return (
    <>
      <p className="muted">{t("audit.log_intro")}</p>
      <form className="toolbar" method="get">
        <label>{t("audit.action")} <select name="action" defaultValue={query.action ?? ""}>
          <option value="">{t("res.all")}</option>
          {AUDIT_ACTIONS.map((a) => <option key={a} value={a}>{label("actions", a)}</option>)}
        </select></label>
        <label>{t("audit.entity_type")} <input name="entity_type" defaultValue={query.entity_type ?? ""} size={14} /></label>
        <label>{t("audit.source")} <select name="source" defaultValue={query.source ?? ""}>
          <option value="">{t("res.all")}</option>
          {AUDIT_SOURCES.map((s) => <option key={s} value={s}>{label("sources", s)}</option>)}
        </select></label>
        <label>{t("audit.from")} <input type="date" name="from" defaultValue={query.from ?? ""} /></label>
        <label>{t("audit.to")} <input type="date" name="to" defaultValue={query.to ?? ""} /></label>
        <label><input type="checkbox" name="sensitive_only" value="1" defaultChecked={query.sensitive_only === "1"} /> {t("audit.sensitive_only")}</label>
        <button type="submit" className="button secondary">{t("res.filter")}</button>
      </form>
      <p className="muted">{t("audit.total", { n: res.meta.total })}</p>
      {res.data.length === 0 ? <p className="muted">{t("res.empty")}</p> : (
        <div className="table-wrap"><table className="data">
          <thead><tr><th scope="col">{t("audit.date")}</th><th scope="col">{t("audit.user")}</th><th scope="col">{t("audit.action")}</th>
            <th scope="col">{t("audit.entity_type")}</th><th scope="col">{t("audit.source")}</th><th scope="col">{t("audit.details")}</th></tr></thead>
          <tbody>{res.data.map((r) => (
            <tr key={r.id}>
              <td>{formatDateTime(r.occurred_at, locale)}</td>
              <td>{r.user?.email ?? (r.source === "edge" ? t("audit.edge_server") : "—")}{r.ip_address && <div className="muted">{r.ip_address}</div>}</td>
              <td><span className="badge">{label("actions", r.action)}</span>{r.is_sensitive && <span className="badge status-rejected"> {t("audit.sensitive")}</span>}</td>
              <td>{r.entity_type}{r.entity_id && <div className="muted"><code>{r.entity_id}</code></div>}</td>
              <td>{label("sources", r.source)}</td>
              <td>
                {r.justification && <p style={{ margin: 0 }}>{t("audit.justification")} : {r.justification}</p>}
                {(r.old_values != null || r.new_values != null) && (
                  <details><summary>{t("audit.values")}</summary>
                    {r.old_values != null && <><strong>{t("audit.before")}</strong><pre style={{ whiteSpace: "pre-wrap", maxWidth: "40rem" }}>{JSON.stringify(r.old_values, null, 1)}</pre></>}
                    {r.new_values != null && <><strong>{t("audit.after")}</strong><pre style={{ whiteSpace: "pre-wrap", maxWidth: "40rem" }}>{JSON.stringify(r.new_values, null, 1)}</pre></>}
                  </details>
                )}
              </td>
            </tr>
          ))}</tbody>
        </table></div>
      )}
      <Pagination meta={res.meta} query={query} path={`/${locale}/audit`} />
    </>
  );
}
