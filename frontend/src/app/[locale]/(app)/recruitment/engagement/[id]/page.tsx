import { notFound } from "next/navigation";
import { getTranslations, setRequestLocale } from "next-intl/server";
import { forbidden } from "@/components/Forbidden";
import { PrintButton } from "@/components/payroll/PrintButton";
import { tryApi } from "@/lib/data";
import { formatDate, formatNumber } from "@/lib/format";
import { can, getSession } from "@/lib/session";

type I18n = Record<string, string> | null;
type Sheet = {
  application: { id: string; total_score: number | null; final_rank: number | null; decision_at: string | null;
    offer: { reference_number: string; title_display: string } | null;
    candidate: { full_name: string; email: string | null; phone: string | null; highest_degree: string | null } | null };
  organization: { code: string; name: I18n };
  employee: { id: string; employee_number: string; hire_date: string };
  assignment: { department: I18n; position: I18n } | null;
  contract: { reference_number: string; start_date: string; end_date: string | null; status: string; type: I18n } | null;
};

const pick = (v: I18n, locale: string) => (v ? (v[locale] ?? v.fr ?? v.en ?? Object.values(v)[0] ?? "") : "—");

/** Fiche d'engagement imprimable (bilingue selon la langue de l'interface). */
export default async function EngagementPage({ params }: { params: Promise<{ locale: string; id: string }> }) {
  const { locale, id } = await params;
  setRequestLocale(locale);
  const session = await getSession(locale);
  if (session.status !== "ok") return null;
  if (!can(session.me, "recruitment.view")) return forbidden(locale);
  const t = await getTranslations();
  const res = await tryApi<{ data: Sheet }>(`/applications/${encodeURIComponent(id)}/engagement`, locale);
  if (!res) notFound();
  const s = res.data;
  const a = s.application;

  return (
    <div className="stack" style={{ maxWidth: 900 }}>
      <p className="no-print"><a href={`/${locale}/recruitment/applications/${id}`}>← {t("recruitment.back")}</a></p>
      <PrintButton label={t("recruitment.print")} />
      <article className="card payslip">
        <header className="page-head">
          <div>
            <strong>{pick(s.organization.name, locale)}</strong> <span className="muted">({s.organization.code})</span>
            <h1 style={{ margin: "0.5rem 0 0" }}>{t("recruitment.engagement_title")}</h1>
          </div>
          <div className="muted">{formatDate(a.decision_at, locale)}</div>
        </header>
        <dl className="props">
          <dt>{t("recruitment.candidate")}</dt><dd><strong>{a.candidate?.full_name}</strong>{a.candidate?.highest_degree ? ` · ${a.candidate.highest_degree}` : ""}</dd>
          <dt>{t("recruitment.offer")}</dt><dd>{a.offer ? `${a.offer.reference_number} · ${a.offer.title_display}` : "—"}</dd>
          <dt>{t("recruitment.score")}</dt><dd>{a.total_score === null ? "—" : formatNumber(a.total_score, locale)}{a.final_rank ? ` · ${t("recruitment.rank")} ${a.final_rank}` : ""}</dd>
          <dt>{t("recruitment.employee_number")}</dt><dd><strong>{s.employee.employee_number}</strong></dd>
          <dt>{t("recruitment.hire_date")}</dt><dd>{formatDate(s.employee.hire_date, locale)}</dd>
          <dt>{t("recruitment.assignment")}</dt><dd>{s.assignment ? [pick(s.assignment.department, locale), s.assignment.position ? pick(s.assignment.position, locale) : null].filter(Boolean).join(" · ") : "—"}</dd>
          <dt>{t("recruitment.contract")}</dt>
          <dd>{s.contract ? `${s.contract.reference_number} · ${pick(s.contract.type, locale)} · ${formatDate(s.contract.start_date, locale)}${s.contract.end_date ? ` → ${formatDate(s.contract.end_date, locale)}` : ""} (${t(`res.options.status.${s.contract.status}`)})` : t("recruitment.no_contract")}</dd>
        </dl>
        <h2>{t("recruitment.signatures")}</h2>
        <div style={{ display: "grid", gridTemplateColumns: "1fr 1fr", gap: "2rem", minHeight: "6rem" }}>
          <span>{t("recruitment.signature_hr")}</span>
          <span style={{ textAlign: "right" }}>{t("recruitment.signature_employee")}</span>
        </div>
      </article>
    </div>
  );
}
