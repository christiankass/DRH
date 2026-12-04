import { getTranslations } from "next-intl/server";
import { WorkflowHistory, type WorkflowState } from "@/components/WorkflowHistory";
import { formatDate, formatDateTime, formatNumber } from "@/lib/format";

export type Participant = {
  id: string; employee_id: string; employee: { id: string; employee_number: string; full_name: string } | null; role: string | null;
  daily_allowance: number | null; allowance_days: number | null; allowance_total: number | null; currency: string | null;
  advance_amount: number | null; advance_paid_at: string | null; settlement_status: string; expenses_submitted: number;
  expenses_accepted: { currency: string; amount: number }[];
};
export type MissionReport = { id: string; author: { full_name: string } | null; summary: string; submitted_at: string | null; accepted_at: string | null };
export type Mission = {
  id: string; reference_number: string; purpose: string; mission_type: string; destination_text: string; destination_province: { name_display: string } | null;
  departure_date: string; return_date: string; duration_days: number | null; transport_mode: string | null; funding_source: string | null; budget_line: string | null;
  requesting_department: { name_display: string } | null; status: string; approved_at: string | null;
  participants: Participant[]; reports: MissionReport[]; workflow: WorkflowState | null; can_decide: boolean;
};

const money = (v: number | null, currency: string | null, locale: string) => (v === null ? "—" : `${formatNumber(v, locale)} ${currency ?? ""}`.trim());

/** Fiche mission : participants (indemnités, avance, dépenses), rapports et circuit de validation. */
export async function MissionDetail({ mission, locale, withWorkflow = true }: { mission: Mission; locale: string; withWorkflow?: boolean }) {
  const t = await getTranslations();
  const m = mission;
  return (
    <>
      <p className="no-print">
        <a className="button secondary" href={`/${locale}/missions/print/${m.id}`}>{t("missions.print_order")}</a>
        {m.can_decide && <span className="badge status-submitted" style={{ marginLeft: "0.5rem" }}>{t("missions.awaiting_you")}</span>}
      </p>
      <section>
        <h2>{t("missions.participants")}</h2>
        {m.participants.length === 0 ? <p className="muted">{t("missions.no_participants")}</p> : (
          <div className="table-wrap"><table className="data">
            <thead><tr>
              <th scope="col">{t("res.fields.employee")}</th><th scope="col">{t("res.fields.role")}</th><th scope="col">{t("res.fields.allowance_total")}</th>
              <th scope="col">{t("res.fields.advance_amount")}</th><th scope="col">{t("missions.expenses_accepted")}</th><th scope="col">{t("res.fields.settlement_status")}</th>
            </tr></thead>
            <tbody>{m.participants.map((p) => (
              <tr key={p.id}>
                <td><a href={`/${locale}/missions/participants/${p.id}`}>{p.employee?.full_name}</a> <span className="muted">{p.employee?.employee_number}</span></td>
                <td>{p.role ?? "—"}</td>
                <td>{money(p.allowance_total, p.currency, locale)}{p.daily_allowance !== null && p.allowance_days !== null ? <span className="muted"> ({formatNumber(p.daily_allowance, locale)} × {formatNumber(p.allowance_days, locale)})</span> : null}</td>
                <td>{money(p.advance_amount, p.currency, locale)}</td>
                <td>{p.expenses_accepted.length === 0 ? "—" : p.expenses_accepted.map((e) => money(e.amount, e.currency, locale)).join(" + ")}
                  {p.expenses_submitted > 0 && <span className="muted"> · {t("missions.expenses_pending", { count: p.expenses_submitted })}</span>}</td>
                <td><span className={`badge status-${p.settlement_status}`}>{t(`res.options.settlement_status.${p.settlement_status}`)}</span></td>
              </tr>
            ))}</tbody>
          </table></div>
        )}
        {m.status === "draft" && <p className="no-print"><a href={`/${locale}/missions/participants?mission_id=${m.id}`}>{t("missions.add_participant")}</a></p>}
      </section>
      <section>
        <h2>{t("missions.reports")}</h2>
        {m.reports.length === 0 ? <p className="muted">{t("res.empty")}</p> : (
          <ul className="card">{m.reports.map((r) => (
            <li key={r.id}>
              <a href={`/${locale}/missions/reports/${r.id}`}>{r.author?.full_name}</a> · {formatDateTime(r.submitted_at, locale)} ·{" "}
              <span className={`badge status-${r.accepted_at ? "accepted" : "submitted"}`}>{t(`res.options.status.${r.accepted_at ? "accepted" : "submitted"}`)}</span>
              <p style={{ whiteSpace: "pre-wrap" }}>{r.summary}</p>
            </li>
          ))}</ul>
        )}
      </section>
      {withWorkflow && (
        <section>
          <h2>{t("workflow.title")}</h2>
          <WorkflowHistory workflow={m.workflow} locale={locale} />
        </section>
      )}
      <p className="muted">{t("missions.period", { from: formatDate(m.departure_date, locale), to: formatDate(m.return_date, locale), days: m.duration_days ?? 0 })}</p>
    </>
  );
}
