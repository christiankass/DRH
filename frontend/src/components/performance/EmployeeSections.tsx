import { getTranslations } from "next-intl/server";
import { api } from "@/lib/api";
import { formatDate, formatNumber } from "@/lib/format";

type Review = { id: string; cycle: { name_display: string } | null; review_type: string; overall_score: number | null; overall_rating: string | null; status: string };
type Case = { id: string; case_number: string; case_type: string; opened_at: string | null; sanction: string | null; status: string };
type AwardRow = { id: string; award_type: { name_display: string } | null; award_date: string | null; authority: string | null };

/** Dossier agent : évaluations des performances. */
export async function PerformanceSection({ employeeId, locale }: { employeeId: string; locale: string }) {
  const t = await getTranslations();
  const reviews = await api<{ data: Review[] }>(`/performance-reviews?employee_id=${employeeId}&per_page=100`, { locale });
  return (
    <div className="stack">
      <h2>{t("nav.items.performance")}</h2>
      {reviews.data.length === 0 ? <p className="muted">{t("res.empty")}</p> : (
        <ul className="card">{reviews.data.map((r) => (
          <li key={r.id}><a href={`/${locale}/performance/reviews/${r.id}`}>{r.cycle?.name_display}</a> · {t(`res.options.review_type.${r.review_type}`)}
            {r.overall_score !== null ? ` · ${formatNumber(r.overall_score, locale)}` : ""}{r.overall_rating ? ` (${r.overall_rating})` : ""} · <span className={`badge status-${r.status}`}>{t(`res.options.status.${r.status}`)}</span></li>
        ))}</ul>
      )}
    </div>
  );
}

/** Dossier agent : dossiers disciplinaires et distinctions (accès sensible, consultation journalisée). */
export async function DisciplineSection({ employeeId, locale }: { employeeId: string; locale: string }) {
  const t = await getTranslations();
  const [cases, awards] = await Promise.all([
    api<{ data: Case[] }>(`/disciplinary-cases?employee_id=${employeeId}&per_page=100`, { locale }),
    api<{ data: AwardRow[] }>(`/awards?employee_id=${employeeId}&per_page=100`, { locale }),
  ]);
  return (
    <div className="stack">
      <h2>{t("nav.items.discipline")}</h2>
      <h3>{t("res.tabs.discipline.cases")}</h3>
      {cases.data.length === 0 ? <p className="muted">{t("res.empty")}</p> : (
        <ul className="card">{cases.data.map((c) => (
          <li key={c.id}><a href={`/${locale}/discipline/cases/${c.id}`}>{c.case_number}</a> · {t(`res.options.case_type.${c.case_type}`)} · {formatDate(c.opened_at, locale)}
            {c.sanction ? ` · ${c.sanction}` : ""} · <span className={`badge status-${c.status}`}>{t(`res.options.status.${c.status}`)}</span></li>
        ))}</ul>
      )}
      <h3>{t("res.tabs.discipline.awards")}</h3>
      {awards.data.length === 0 ? <p className="muted">{t("res.empty")}</p> : (
        <ul className="card">{awards.data.map((a) => (
          <li key={a.id}>{a.award_type?.name_display} · {formatDate(a.award_date, locale)}{a.authority ? ` · ${a.authority}` : ""}</li>
        ))}</ul>
      )}
    </div>
  );
}
