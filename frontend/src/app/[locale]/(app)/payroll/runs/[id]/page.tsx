import { notFound } from "next/navigation";
import { getTranslations, setRequestLocale } from "next-intl/server";
import { forbidden } from "@/components/Forbidden";
import { ActionForm } from "@/components/forms/ActionForm";
import { CheckboxField, SelectField, TextAreaField, TextField } from "@/components/forms/Fields";
import { api } from "@/lib/api";
import { tryApi } from "@/lib/data";
import { formatDateTime, formatMoney, formatNumber } from "@/lib/format";
import { postTo } from "@/lib/resource-actions";
import type { FieldDef } from "@/lib/resources/types";
import { can, getSession } from "@/lib/session";
import type { RunRow } from "../../page";

type Run = RunRow & {
  prepared_by: string | null; approval_levels: number; approvals_done: number; flagged_count: number; notes: string | null; inputs_checksum: string | null;
  approvals: { approval_level: number; level_name: string; decision: string; comment: string | null; actor: string | null; decided_at: string }[];
  readiness: { unsynced_edge_nodes: { id: string; code: string; last_synced_until: string | null }[]; pending_attendance_adjustments: number; pending_overtime: number;
    waivers: { id: string; code: string; reason: string }[]; ready: boolean } | null;
  can: Record<"calculate" | "submit" | "decide" | "close" | "cancel" | "pay", boolean>;
};
type ItemRow = { id: string; employee: { full_name: string; employee_number: string }; gross_amount: number; total_employee_contributions: number;
  total_taxes: number; total_deductions: number; net_amount: number; previous_net_amount: number | null; anomaly_flags: string[]; status: string; currency: string };

const NONE: FieldDef[] = [];
const COMMENT: FieldDef[] = [{ name: "comment", type: "textarea" }];
const WAIVER: FieldDef[] = [{ name: "edge_node_id", type: "text", required: true }, { name: "reason", type: "textarea", required: true }];

/** Exécution de paie : contrôles, calcul, validations successives, clôture et paiements. */
export default async function PayrollRunPage({ params, searchParams }: {
  params: Promise<{ locale: string; id: string }>; searchParams: Promise<Record<string, string | undefined>>;
}) {
  const { locale, id } = await params;
  const query = await searchParams;
  setRequestLocale(locale);
  const session = await getSession(locale);
  if (session.status !== "ok") return null;
  if (!can(session.me, "payroll.view")) return forbidden(locale);
  const t = await getTranslations();
  const res = await tryApi<{ data: Run }>(`/payroll-runs/${encodeURIComponent(id)}`, locale);
  if (!res) notFound();
  const run = res.data;
  const anomaliesOnly = query.anomalies === "1";
  const items = await api<{ data: ItemRow[]; meta: { total: number } }>(`/payroll-runs/${id}/items?per_page=500${anomaliesOnly ? "&anomalies=1" : ""}${query.q ? `&q=${encodeURIComponent(query.q)}` : ""}`, { locale });
  const revalidate = `/${locale}/payroll`;
  const path = `/payroll-runs/${id}`;
  const money = (v: number | null) => (v === null ? "—" : formatMoney(v, run.currency, locale));
  const ready = run.readiness;

  return (
    <div className="stack">
      <p><a href={`/${locale}/payroll`}>← {t("nav.items.payroll")}</a></p>
      <h1>{t("payroll.run_title", { label: run.label })}</h1>
      <p>
        <span className={`badge status-${run.status}`}>{t(`res.options.status.${run.status}`)}</span>{" "}
        {t(`res.options.run_type.${run.run_type}`)} · {t("payroll.prepared_by", { name: run.prepared_by ?? "—" })}
      </p>

      <dl className="props card">
        <dt>{t("payroll.cols.employees")}</dt><dd>{run.employee_count === null ? "—" : formatNumber(run.employee_count, locale)}</dd>
        <dt>{t("payroll.totals.gross")}</dt><dd>{money(run.total_gross)}</dd>
        <dt>{t("payroll.totals.net")}</dt><dd><strong>{money(run.total_net)}</strong></dd>
        <dt>{t("payroll.totals.employer_cost")}</dt><dd>{money(run.total_employer_cost)}</dd>
        <dt>{t("payroll.cols.calculated_at")}</dt><dd>{formatDateTime(run.calculated_at, locale)}</dd>
        <dt>{t("payroll.approvals_progress")}</dt><dd>{t("payroll.approvals_count", { done: run.approvals_done, total: run.approval_levels })}</dd>
        {run.flagged_count > 0 && <><dt>{t("payroll.anomalies")}</dt><dd><span className="badge warning">{formatNumber(run.flagged_count, locale)}</span></dd></>}
      </dl>

      {ready && (
        <section>
          <h2>{t("payroll.readiness_title")}</h2>
          <ul className="card">
            <li>{ready.unsynced_edge_nodes.length === 0 ? t("payroll.edge_ok") : t("payroll.edge_missing", { nodes: ready.unsynced_edge_nodes.map((n) => n.code).join(", ") })}</li>
            <li>{t("payroll.pending_adjustments", { count: ready.pending_attendance_adjustments })}</li>
            <li>{t("payroll.pending_overtime", { count: ready.pending_overtime })}</li>
            {ready.waivers.map((w) => <li key={w.id}>{t("payroll.waiver_line", { node: w.code, reason: w.reason })}</li>)}
          </ul>
          {ready.unsynced_edge_nodes.length > 0 && can(session.me, "payroll.close") && (
            <ActionForm action={postTo.bind(null, locale, "POST", `/payroll-periods/${run.period.id}/sync-waivers`, JSON.stringify(WAIVER), revalidate)}
              submitLabel={t("payroll.waive")} successMessage={t("payroll.waived")}>
              <SelectField name="edge_node_id" id="w-node" label={t("res.fields.edge_node_id")} required emptyLabel={t("forms.choose")}
                options={ready.unsynced_edge_nodes.map((n) => ({ value: n.id, label: n.code }))} />
              <TextAreaField name="reason" id="w-reason" label={t("res.fields.reason")} required help={t("payroll.waiver_help")} />
            </ActionForm>
          )}
        </section>
      )}

      <section className="row2">
        {run.can.calculate && (
          <div className="card">
            <h2>{t("payroll.calculate_title")}</h2>
            <p className="muted">{t("payroll.calculate_intro")}</p>
            <ActionForm action={postTo.bind(null, locale, "POST", `${path}/calculate`, JSON.stringify(NONE), revalidate)} submitLabel={t("payroll.calculate")} successMessage={t("payroll.calculated")} />
          </div>
        )}
        {run.can.submit && (
          <div className="card">
            <h2>{t("payroll.submit_title")}</h2>
            <p className="muted">{t("payroll.submit_intro")}</p>
            <ActionForm action={postTo.bind(null, locale, "POST", `${path}/submit`, JSON.stringify(NONE), revalidate)} submitLabel={t("res.actions.submit")} />
          </div>
        )}
        {run.can.decide && (
          <div className="card">
            <h2>{t("payroll.decide_title", { level: run.approvals_done + 1, total: run.approval_levels })}</h2>
            <ActionForm action={postTo.bind(null, locale, "POST", `${path}/approve`, JSON.stringify(COMMENT), revalidate)} submitLabel={t("res.actions.approve")}>
              <TextAreaField name="comment" id="d-comment" label={t("res.fields.comment")} />
            </ActionForm>
            <ActionForm action={postTo.bind(null, locale, "POST", `${path}/return`, JSON.stringify([{ name: "comment", type: "textarea", required: true }]), revalidate)} submitLabel={t("res.actions.return")}>
              <TextAreaField name="comment" id="d-return" label={t("workflow.return_reason")} required />
            </ActionForm>
            <ActionForm action={postTo.bind(null, locale, "POST", `${path}/reject`, JSON.stringify([{ name: "comment", type: "textarea", required: true }]), revalidate)} submitLabel={t("res.actions.reject")} danger confirm={t("payroll.reject_confirm")}>
              <TextAreaField name="comment" id="d-reject" label={t("workflow.reject_reason")} required />
            </ActionForm>
          </div>
        )}
        {run.can.close && (
          <div className="card">
            <h2>{t("payroll.close_title")}</h2>
            <p className="muted">{t("payroll.close_intro")}</p>
            <ActionForm action={postTo.bind(null, locale, "POST", `${path}/close`, JSON.stringify(NONE), revalidate)} submitLabel={t("payroll.close")} confirm={t("payroll.close_confirm")} />
          </div>
        )}
        {run.can.pay && (
          <div className="card">
            <h2>{t("payroll.pay_title")}</h2>
            <p className="muted">{t("payroll.pay_intro")}</p>
            <ActionForm action={postTo.bind(null, locale, "POST", `${path}/payment-batches`, JSON.stringify(NONE), revalidate)} submitLabel={t("payroll.generate_batches")} successMessage={t("payroll.batches_generated")} />
            <p><a href={`/${locale}/payroll/batches?payroll_run_id=${run.id}`}>{t("payroll.see_batches")}</a></p>
          </div>
        )}
        {run.can.cancel && (
          <div className="card">
            <h2>{t("payroll.cancel_title")}</h2>
            <ActionForm action={postTo.bind(null, locale, "POST", `${path}/cancel`, JSON.stringify(COMMENT), revalidate)} submitLabel={t("res.actions.cancel")} danger confirm={t("payroll.cancel_confirm")}>
              <TextAreaField name="comment" id="c-comment" label={t("res.fields.comment")} />
            </ActionForm>
          </div>
        )}
      </section>

      {run.approvals.length > 0 && (
        <section>
          <h2>{t("payroll.approvals_title")}</h2>
          <ol className="card">
            {run.approvals.map((a, i) => (
              <li key={i}>{a.level_name} · {t(`payroll.decision.${a.decision}`)} · {a.actor ?? "—"} · {formatDateTime(a.decided_at, locale)}{a.comment ? ` — ${a.comment}` : ""}</li>
            ))}
          </ol>
        </section>
      )}

      <section>
        <h2>{t("payroll.items_title", { count: items.meta.total })}</h2>
        <form className="toolbar" method="get">
          <TextField name="q" id="i-q" label={t("payroll.search")} defaultValue={query.q ?? ""} />
          <CheckboxField name="anomalies" id="i-anom" label={t("payroll.anomalies_only")} defaultChecked={anomaliesOnly} />
          <button className="button secondary" type="submit">{t("res.filter")}</button>
        </form>
        {items.data.length === 0 ? <p className="card muted">{t("payroll.no_items")}</p> : (
          <div className="table-wrap">
            <table className="data">
              <thead><tr>
                <th scope="col">{t("res.fields.employee")}</th><th scope="col" className="num">{t("payroll.totals.gross")}</th>
                <th scope="col" className="num">{t("payroll.totals.employee_contributions")}</th><th scope="col" className="num">{t("payroll.totals.taxes")}</th>
                <th scope="col" className="num">{t("payroll.totals.deductions")}</th><th scope="col" className="num">{t("payroll.totals.net")}</th>
                <th scope="col" className="num">{t("payroll.cols.previous_net")}</th><th scope="col">{t("payroll.anomalies")}</th>
              </tr></thead>
              <tbody>
                {items.data.map((i) => (
                  <tr key={i.id} className={i.status === "excluded" ? "muted" : undefined}>
                    <td><a href={`/${locale}/payroll/items/${i.id}`}>{i.employee.full_name}</a> <span className="muted">({i.employee.employee_number})</span>
                      {i.status === "excluded" && <> <span className="badge">{t("res.options.status.excluded")}</span></>}</td>
                    <td className="num">{money(i.gross_amount)}</td><td className="num">{money(i.total_employee_contributions)}</td>
                    <td className="num">{money(i.total_taxes)}</td><td className="num">{money(i.total_deductions)}</td>
                    <td className="num"><strong>{money(i.net_amount)}</strong></td><td className="num">{money(i.previous_net_amount)}</td>
                    <td><span className="anomalies">{i.anomaly_flags.map((f) => <span key={f} className="badge warning">{t(`payroll.anomaly.${f.split(":")[0]}`)}</span>)}</span></td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </section>
    </div>
  );
}
