import { getTranslations } from "next-intl/server";
import { api } from "@/lib/api";
import { formatDate } from "@/lib/format";

type Training = { id: string; title: string | null; provider: string | null; start_date: string | null; end_date: string | null; status: string; is_external: boolean };
type Certification = { id: string; name: string; issuer: string | null; issued_on: string | null; expires_on: string | null; status: string };
type Assessment = { id: string; competency_id: string; competency: { code?: string; name_display: string } | null; level: number; assessed_at: string | null };

/** Dossier agent : formations suivies, certifications et dernier niveau par compétence. */
export async function TrainingSection({ employeeId, locale }: { employeeId: string; locale: string }) {
  const t = await getTranslations();
  const [trainings, certifications, assessments] = await Promise.all([
    api<{ data: Training[] }>(`/employee-trainings?employee_id=${employeeId}&per_page=100`, { locale }),
    api<{ data: Certification[] }>(`/employee-certifications?employee_id=${employeeId}&per_page=100`, { locale }),
    api<{ data: Assessment[] }>(`/employee-competencies?employee_id=${employeeId}&per_page=500`, { locale }),
  ]);
  const st = (s: string) => t(`res.options.status.${s}`);
  // Liste triée par date décroissante : la première ligne de chaque compétence est la plus récente.
  const seen = new Set<string>();
  const current = assessments.data.filter((a) => (seen.has(a.competency_id) ? false : (seen.add(a.competency_id), true)));

  return (
    <div className="stack">
      <h2>{t("training.section_title")}</h2>
      <h3>{t("training.trainings")}</h3>
      {trainings.data.length === 0 ? <p className="muted">{t("res.empty")}</p> : (
        <ul className="card">{trainings.data.map((x) => (
          <li key={x.id}><a href={`/${locale}/training/participants/${x.id}`}>{x.title}</a>{x.provider ? ` · ${x.provider}` : ""} · {formatDate(x.start_date, locale)} → {formatDate(x.end_date, locale)} · <span className={`badge status-${x.status}`}>{st(x.status)}</span></li>
        ))}</ul>
      )}
      <h3>{t("training.certifications")}</h3>
      {certifications.data.length === 0 ? <p className="muted">{t("res.empty")}</p> : (
        <ul className="card">{certifications.data.map((c) => (
          <li key={c.id}><a href={`/${locale}/training/certifications/${c.id}`}>{c.name}</a>{c.issuer ? ` · ${c.issuer}` : ""} · {formatDate(c.issued_on, locale)}{c.expires_on ? ` → ${formatDate(c.expires_on, locale)}` : ""} · <span className={`badge status-${c.status}`}>{st(c.status)}</span></li>
        ))}</ul>
      )}
      <h3>{t("training.competencies")}</h3>
      {current.length === 0 ? <p className="muted">{t("res.empty")}</p> : (
        <ul className="card">{current.map((a) => (
          <li key={a.id}>{a.competency?.name_display} · {t(`res.options.level.${a.level}`)} <span className="muted">({formatDate(a.assessed_at, locale)})</span></li>
        ))}</ul>
      )}
    </div>
  );
}
