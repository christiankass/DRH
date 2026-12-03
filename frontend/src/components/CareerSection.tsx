import { getTranslations } from "next-intl/server";
import { api } from "@/lib/api";
import { formatDate } from "@/lib/format";

type Ref = { id: string; code?: string; name_display: string } | null;
export type CareerHistory = {
  assignments: { id: string; start_date: string; end_date: string | null; department: Ref; position: Ref; site: Ref; function_title: string | null; is_interim: boolean; status: string }[];
  grades: { id: string; grade: Ref; step: number | null; start_date: string; end_date: string | null }[];
};
type Contract = { id: string; reference_number: string; contract_type: Ref; start_date: string; end_date: string | null; status: string };
type Event = { id: string; event_type: string; effective_date: string; decision_reference: string | null; status: string };

/** Historique de carrière : affectations, grades et, côté RH, contrats et actes. */
export async function CareerSection({ employeeId, locale, self = false, withContracts = false, withEvents = false }: {
  employeeId: string; locale: string; self?: boolean; withContracts?: boolean; withEvents?: boolean;
}) {
  const t = await getTranslations();
  const [career, contracts, events] = await Promise.all([
    api<{ data: CareerHistory | null }>(self ? "/me/career" : `/employees/${employeeId}/career`, { locale }),
    withContracts ? api<{ data: Contract[] }>(`/contracts?employee_id=${employeeId}&per_page=100`, { locale }) : Promise.resolve(null),
    withEvents ? api<{ data: Event[] }>(`/career-events?employee_id=${employeeId}&per_page=100`, { locale }) : Promise.resolve(null),
  ]);
  const h = career.data;
  const st = (s: string) => t(`res.options.status.${s}`);

  return (
    <div className="stack">
      <h2>{t("career.title")}</h2>
      <h3>{t("career.assignments")}</h3>
      {!h || h.assignments.length === 0 ? <p className="muted">{t("res.empty")}</p> : (
        <div className="table-wrap"><table className="data">
          <thead><tr><th scope="col">{t("res.fields.start_date")}</th><th scope="col">{t("res.fields.end_date")}</th><th scope="col">{t("res.fields.department_id")}</th><th scope="col">{t("res.fields.position_id")}</th><th scope="col">{t("res.fields.site_id")}</th><th scope="col">{t("res.fields.status")}</th></tr></thead>
          <tbody>{h.assignments.map((a) => (
            <tr key={a.id}><td>{formatDate(a.start_date, locale)}</td><td>{formatDate(a.end_date, locale)}</td><td>{a.department?.name_display ?? "—"}</td>
              <td>{a.position?.name_display ?? a.function_title ?? "—"}{a.is_interim ? ` (${t("career.interim")})` : ""}</td><td>{a.site?.name_display ?? "—"}</td><td>{st(a.status)}</td></tr>
          ))}</tbody>
        </table></div>
      )}
      <h3>{t("career.grades")}</h3>
      {!h || h.grades.length === 0 ? <p className="muted">{t("res.empty")}</p> : (
        <div className="table-wrap"><table className="data">
          <thead><tr><th scope="col">{t("res.fields.start_date")}</th><th scope="col">{t("res.fields.end_date")}</th><th scope="col">{t("res.fields.job_grade_id")}</th><th scope="col">{t("res.fields.to_step")}</th></tr></thead>
          <tbody>{h.grades.map((g) => (
            <tr key={g.id}><td>{formatDate(g.start_date, locale)}</td><td>{formatDate(g.end_date, locale)}</td><td>{g.grade?.name_display ?? "—"}</td><td>{g.step ?? "—"}</td></tr>
          ))}</tbody>
        </table></div>
      )}
      {contracts && (
        <>
          <h3>{t("nav.items.contracts")}</h3>
          {contracts.data.length === 0 ? <p className="muted">{t("res.empty")}</p> : (
            <ul className="card">{contracts.data.map((c) => (
              <li key={c.id}><a href={`/${locale}/contracts/list/${c.id}`}>{c.reference_number}</a> · {c.contract_type?.name_display} · {formatDate(c.start_date, locale)} → {formatDate(c.end_date, locale)} · <span className={`badge status-${c.status}`}>{st(c.status)}</span></li>
            ))}</ul>
          )}
          <p><a href={`/${locale}/contracts/list`}>{t("career.new_contract")}</a></p>
        </>
      )}
      {events && (
        <>
          <h3>{t("career.events")}</h3>
          {events.data.length === 0 ? <p className="muted">{t("res.empty")}</p> : (
            <ul className="card">{events.data.map((e) => (
              <li key={e.id}><a href={`/${locale}/careers/events/${e.id}`}>{t(`res.options.career_event_type.${e.event_type}`)}</a> · {formatDate(e.effective_date, locale)}{e.decision_reference ? ` · ${e.decision_reference}` : ""} · <span className={`badge status-${e.status}`}>{st(e.status)}</span></li>
            ))}</ul>
          )}
          <p><a href={`/${locale}/careers/events`}>{t("career.new_event")}</a></p>
        </>
      )}
    </div>
  );
}
