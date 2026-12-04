import { getTranslations, setRequestLocale } from "next-intl/server";
import { forbidden } from "@/components/Forbidden";
import { api } from "@/lib/api";
import { formatDateTime, formatMoney, formatNumber } from "@/lib/format";
import { can, getSession } from "@/lib/session";

export type Batch = { id: string; batch_number: string; run: { id: string; label: string } | null; method: string; provider_name: string | null;
  currency: string; total_amount: number; record_count: number; status: string; file_checksum: string | null; sent_at: string | null;
  confirmed_at: string | null; can_approve: boolean };

/** Lots de paiement (virements, mobile money...) issus des paies approuvées. */
export default async function BatchesPage({ params, searchParams }: { params: Promise<{ locale: string }>; searchParams: Promise<Record<string, string | undefined>> }) {
  const { locale } = await params;
  const query = await searchParams;
  setRequestLocale(locale);
  const session = await getSession(locale);
  if (session.status !== "ok") return null;
  if (!can(session.me, "payroll.view")) return forbidden(locale);
  const t = await getTranslations();
  const run = query.payroll_run_id && /^[0-9a-f-]{36}$/i.test(query.payroll_run_id) ? query.payroll_run_id : null;
  const batches = await api<{ data: Batch[] }>(`/payment-batches${run ? `?payroll_run_id=${run}` : ""}`, { locale });

  return (
    <div className="stack">
      <h1>{t("res.tabs.payroll.batches")}</h1>
      <p className="muted">{t("payroll.batches_intro")}</p>
      {batches.data.length === 0 ? <p className="card muted">{t("payroll.no_batches")}</p> : (
        <div className="table-wrap">
          <table className="data">
            <thead><tr>
              <th scope="col">{t("payroll.cols.batch")}</th><th scope="col">{t("payroll.cols.run")}</th><th scope="col">{t("res.fields.method")}</th>
              <th scope="col" className="num">{t("payroll.cols.records")}</th><th scope="col" className="num">{t("payroll.cols.amount")}</th>
              <th scope="col">{t("res.fields.status")}</th><th scope="col">{t("payroll.cols.sent_at")}</th>
            </tr></thead>
            <tbody>
              {batches.data.map((b) => (
                <tr key={b.id}>
                  <td><a href={`/${locale}/payroll/batches/${b.id}`}>{b.batch_number}</a></td>
                  <td>{b.run ? <a href={`/${locale}/payroll/runs/${b.run.id}`}>{b.run.label}</a> : "—"}</td>
                  <td>{t(`res.options.payment_method.${b.method}`)}{b.provider_name ? ` · ${b.provider_name}` : ""}</td>
                  <td className="num">{formatNumber(b.record_count, locale)}</td><td className="num">{formatMoney(b.total_amount, b.currency, locale)}</td>
                  <td><span className={`badge status-${b.status}`}>{t(`res.options.status.${b.status}`)}</span></td>
                  <td>{formatDateTime(b.sent_at, locale)}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
    </div>
  );
}
