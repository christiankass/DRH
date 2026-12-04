import { notFound } from "next/navigation";
import { getTranslations, setRequestLocale } from "next-intl/server";
import { forbidden } from "@/components/Forbidden";
import { ActionForm } from "@/components/forms/ActionForm";
import { CheckboxField } from "@/components/forms/Fields";
import { tryApi } from "@/lib/data";
import { formatDateTime, formatMoney } from "@/lib/format";
import { postTo } from "@/lib/resource-actions";
import type { FieldDef } from "@/lib/resources/types";
import { can, getSession } from "@/lib/session";
import type { Batch } from "../page";

type Detail = Batch & { records: { id: string; employee: { full_name: string; employee_number: string } | null; amount: number; currency: string;
  status: string; external_reference: string | null; failure_reason: string | null; paid_at: string | null }[] };

const NONE: FieldDef[] = [];
const CONFIRM: FieldDef[] = [{ name: "all_paid", type: "checkbox" }];

/** Lot de paiement : validation par une autre personne, fichier pour la banque, retour des paiements. */
export default async function BatchPage({ params }: { params: Promise<{ locale: string; id: string }> }) {
  const { locale, id } = await params;
  setRequestLocale(locale);
  const session = await getSession(locale);
  if (session.status !== "ok") return null;
  if (!can(session.me, "payroll.view")) return forbidden(locale);
  const t = await getTranslations();
  const res = await tryApi<{ data: Detail }>(`/payment-batches/${encodeURIComponent(id)}`, locale);
  if (!res) notFound();
  const b = res.data;
  const close = can(session.me, "payroll.close");
  const revalidate = `/${locale}/payroll`;
  const path = `/payment-batches/${id}`;

  return (
    <div className="stack">
      <p><a href={`/${locale}/payroll/batches`}>← {t("res.tabs.payroll.batches")}</a></p>
      <h1>{b.batch_number}</h1>
      <dl className="props card">
        <dt>{t("res.fields.status")}</dt><dd><span className={`badge status-${b.status}`}>{t(`res.options.status.${b.status}`)}</span></dd>
        <dt>{t("res.fields.method")}</dt><dd>{t(`res.options.payment_method.${b.method}`)}{b.provider_name ? ` · ${b.provider_name}` : ""}</dd>
        <dt>{t("payroll.cols.amount")}</dt><dd>{formatMoney(b.total_amount, b.currency, locale)} ({b.record_count})</dd>
        {b.file_checksum && <><dt>{t("payroll.checksum")}</dt><dd><code>{b.file_checksum.slice(0, 16)}…</code></dd></>}
        <dt>{t("payroll.cols.sent_at")}</dt><dd>{formatDateTime(b.sent_at, locale)}</dd>
      </dl>
      {close && (
        <section className="row2">
          {b.status === "prepared" && (
            <div className="card">
              <h2>{t("payroll.batch_approve_title")}</h2>
              <p className="muted">{t("payroll.batch_approve_intro")}</p>
              <ActionForm action={postTo.bind(null, locale, "POST", `${path}/approve`, JSON.stringify(NONE), revalidate)} submitLabel={t("res.actions.approve")} />
            </div>
          )}
          {["approved", "sent"].includes(b.status) && (
            <div className="card">
              <h2>{t("payroll.export_title")}</h2>
              <p className="muted">{t("payroll.export_intro")}</p>
              <p><a className="button" href={`/api/payroll/batches/${b.id}?locale=${locale}`}>{t("payroll.download_file")}</a></p>
            </div>
          )}
          {["sent", "partially_failed"].includes(b.status) && (
            <div className="card">
              <h2>{t("payroll.confirm_title")}</h2>
              <ActionForm action={postTo.bind(null, locale, "POST", `${path}/confirm`, JSON.stringify(CONFIRM), revalidate)} submitLabel={t("payroll.confirm_submit")}>
                <CheckboxField name="all_paid" id="c-all" label={t("payroll.all_paid")} defaultChecked />
              </ActionForm>
            </div>
          )}
          {["prepared", "approved"].includes(b.status) && (
            <div className="card">
              <h2>{t("payroll.batch_cancel_title")}</h2>
              <ActionForm action={postTo.bind(null, locale, "POST", `${path}/cancel`, JSON.stringify(NONE), revalidate)} submitLabel={t("res.actions.cancel")} danger confirm={t("payroll.batch_cancel_confirm")} />
            </div>
          )}
        </section>
      )}
      <div className="table-wrap">
        <table className="data">
          <thead><tr>
            <th scope="col">{t("res.fields.employee")}</th><th scope="col" className="num">{t("payroll.cols.amount")}</th>
            <th scope="col">{t("res.fields.status")}</th><th scope="col">{t("payroll.cols.reference")}</th><th scope="col">{t("payroll.cols.paid_at")}</th>
          </tr></thead>
          <tbody>
            {b.records.map((r) => (
              <tr key={r.id}>
                <td>{r.employee ? `${r.employee.full_name} (${r.employee.employee_number})` : "—"}</td>
                <td className="num">{formatMoney(r.amount, r.currency, locale)}</td>
                <td><span className={`badge status-${r.status}`}>{t(`res.options.status.${r.status}`)}</span>{r.failure_reason ? ` — ${r.failure_reason}` : ""}</td>
                <td>{r.external_reference ?? "—"}</td><td>{formatDateTime(r.paid_at, locale)}</td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
    </div>
  );
}
