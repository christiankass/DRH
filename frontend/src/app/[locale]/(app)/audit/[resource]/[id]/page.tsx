import { getTranslations } from "next-intl/server";
import { EdgeKeyForm } from "@/components/audit/EdgeKeyForm";
import { ResourceItemPage } from "@/components/resource/ResourceItemPage";
import { api } from "@/lib/api";
import { issueEdgeKey } from "@/lib/audit-actions";
import { formatDateTime, formatNumber } from "@/lib/format";

type Batch = { id: string; status: string; item_count: number; accepted_count: number; duplicate_count: number; rejected_count: number; received_at: string | null };
type Node = { id: string; status: string; last_seen_at: string | null; devices: number; recent_batches: Batch[] };
type BatchDetail = Batch & { error_details: { index: number; id: string | null; reason: string }[] | null; payload_checksum: string | null };

/** Fiche d'un serveur Edge (clé, état, derniers lots) ou d'un lot de synchronisation (rejets détaillés). */
export default async function Page({ params, searchParams }: { params: Promise<{ locale: string; resource: string; id: string }>; searchParams: Promise<Record<string, string | undefined>> }) {
  const { locale, resource, id } = await params;
  const t = await getTranslations();
  let extra: React.ReactNode = null;
  if (resource === "nodes") {
    const node = await api<{ data: Node }>(`/edge-nodes/${id}`, { locale }).then((r) => r.data).catch(() => null);
    if (node) {
      extra = (
        <>
          <section className="card">
            <h2>{t("audit.sync_key")}</h2>
            {node.status === "retired" ? <p className="muted">{t("audit.retired")}</p> : <EdgeKeyForm action={issueEdgeKey.bind(null, locale, id)} />}
            <p className="muted">{t("audit.endpoint_help")}</p>
          </section>
          <section>
            <h2>{t("audit.recent_batches")}</h2>
            <p className="muted">{t("audit.last_seen", { at: node.last_seen_at ? formatDateTime(node.last_seen_at, locale) : "—", devices: node.devices })}</p>
            {node.recent_batches.length === 0 ? <p className="muted">{t("audit.no_batches")}</p> : <BatchTable rows={node.recent_batches} locale={locale} t={t} />}
          </section>
        </>
      );
    }
  }
  if (resource === "batches") {
    const batch = await api<{ data: BatchDetail }>(`/sync-batches/${id}`, { locale }).then((r) => r.data).catch(() => null);
    if (batch) {
      extra = (
        <section>
          <h2>{t("audit.rejections")}</h2>
          {!batch.error_details?.length ? <p className="muted">{t("audit.no_rejections")}</p> : (
            <div className="table-wrap"><table className="data">
              <thead><tr><th scope="col">{t("audit.position")}</th><th scope="col">{t("audit.event_id")}</th><th scope="col">{t("audit.reason")}</th></tr></thead>
              <tbody>{batch.error_details.map((e) => (
                <tr key={e.index}><td>{e.index + 1}</td><td><code>{e.id ?? "—"}</code></td><td>{t.has(`audit.reasons.${e.reason}`) ? t(`audit.reasons.${e.reason}`) : e.reason}</td></tr>
              ))}</tbody>
            </table></div>
          )}
          {batch.payload_checksum && <p className="muted">{t("audit.checksum")} <code style={{ wordBreak: "break-all" }}>{batch.payload_checksum}</code></p>}
        </section>
      );
    }
  }
  return <ResourceItemPage locale={locale} module="audit" resource={resource} id={id} query={await searchParams}>{extra}</ResourceItemPage>;
}

function BatchTable({ rows, locale, t }: { rows: Batch[]; locale: string; t: Awaited<ReturnType<typeof getTranslations>> }) {
  return (
    <div className="table-wrap"><table className="data">
      <thead><tr><th scope="col">{t("res.fields.received_at")}</th><th scope="col">{t("res.fields.item_count")}</th><th scope="col">{t("res.fields.accepted_count")}</th>
        <th scope="col">{t("res.fields.duplicate_count")}</th><th scope="col">{t("res.fields.rejected_count")}</th><th scope="col">{t("res.fields.status")}</th></tr></thead>
      <tbody>{rows.map((b) => (
        <tr key={b.id}><td><a href={`/${locale}/audit/batches/${b.id}`}>{formatDateTime(b.received_at, locale)}</a></td><td>{formatNumber(b.item_count, locale)}</td>
          <td>{formatNumber(b.accepted_count, locale)}</td><td>{formatNumber(b.duplicate_count, locale)}</td><td>{formatNumber(b.rejected_count, locale)}</td>
          <td><span className={`badge status-${b.status}`}>{t(`res.options.batch_status.${b.status}`)}</span></td></tr>
      ))}</tbody>
    </table></div>
  );
}
