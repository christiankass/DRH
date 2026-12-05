import { notFound } from "next/navigation";
import { getTranslations, setRequestLocale } from "next-intl/server";
import { PrintButton } from "@/components/payroll/PrintButton";
import type { Mission } from "@/components/missions/MissionDetail";
import { tryApi } from "@/lib/data";
import { formatDate, formatNumber } from "@/lib/format";
import { getSession } from "@/lib/session";

/** Ordre de mission imprimable, dans la langue de l'interface (FR ou EN). */
export default async function MissionOrderPage({ params }: { params: Promise<{ locale: string; id: string }> }) {
  const { locale, id } = await params;
  setRequestLocale(locale);
  const session = await getSession(locale);
  if (session.status !== "ok") return null;
  const t = await getTranslations();
  const res = await tryApi<{ data: Mission }>(`/missions/${encodeURIComponent(id)}`, locale);
  if (!res) notFound();
  const m = res.data;
  const official = ["approved", "in_progress", "completed", "closed"].includes(m.status);

  return (
    <div className="stack" style={{ maxWidth: 900 }}>
      <p className="no-print"><a href={`/${locale}/missions/orders/${id}`}>← {m.reference_number}</a></p>
      <PrintButton label={t("missions.print")} />
      <article className="card payslip">
        <header className="page-head">
          <div>
            <strong>{session.me.organization?.name_display}</strong> <span className="muted">({session.me.organization?.acronym})</span>
            <h1 style={{ margin: "0.5rem 0 0" }}>{t("missions.order_title")}</h1>
            <p style={{ margin: 0 }}>{t("missions.order_number", { number: m.reference_number })}</p>
          </div>
          <div className="muted">{m.approved_at ? formatDate(m.approved_at, locale) : t("missions.draft_copy")}</div>
        </header>
        {!official && <p className="badge status-draft">{t("missions.not_approved_warning")}</p>}
        <dl className="props">
          <dt>{t("res.fields.purpose")}</dt><dd style={{ whiteSpace: "pre-wrap" }}>{m.purpose}</dd>
          <dt>{t("res.fields.mission_type")}</dt><dd>{t(`res.options.mission_type.${m.mission_type}`)}</dd>
          <dt>{t("res.fields.destination_text")}</dt><dd>{m.destination_text}{m.destination_province ? ` (${m.destination_province.name_display})` : ""}</dd>
          <dt>{t("missions.dates")}</dt><dd>{formatDate(m.departure_date, locale)} → {formatDate(m.return_date, locale)} ({t("missions.days", { days: m.duration_days ?? 0 })})</dd>
          <dt>{t("res.fields.transport_mode")}</dt><dd>{m.transport_mode ?? "—"}</dd>
          <dt>{t("res.fields.funding_source")}</dt><dd>{[m.funding_source, m.budget_line].filter(Boolean).join(" · ") || "—"}</dd>
          <dt>{t("res.fields.requesting_department_id")}</dt><dd>{m.requesting_department?.name_display ?? "—"}</dd>
        </dl>
        <h2>{t("missions.participants")}</h2>
        <table className="data">
          <thead><tr><th scope="col">{t("res.fields.employee")}</th><th scope="col">{t("res.fields.role")}</th><th scope="col">{t("res.fields.daily_allowance")}</th><th scope="col">{t("res.fields.advance_amount")}</th></tr></thead>
          <tbody>{m.participants.map((p) => (
            <tr key={p.id}><td>{p.employee?.full_name} <span className="muted">{p.employee?.employee_number}</span></td><td>{p.role ?? "—"}</td>
              <td>{p.daily_allowance === null ? "—" : `${formatNumber(p.daily_allowance, locale)} ${p.currency ?? ""}`}</td>
              <td>{p.advance_amount === null ? "—" : `${formatNumber(p.advance_amount, locale)} ${p.currency ?? ""}`}</td></tr>
          ))}</tbody>
        </table>
        <h2>{t("missions.signatures")}</h2>
        <div style={{ display: "grid", gridTemplateColumns: "1fr 1fr", gap: "2rem", minHeight: "6rem" }}>
          <span>{t("missions.signature_authority")}</span>
          <span style={{ textAlign: "right" }}>{t("missions.signature_arrival")}</span>
        </div>
      </article>
    </div>
  );
}
