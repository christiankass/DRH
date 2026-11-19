import { getTranslations, setRequestLocale } from "next-intl/server";
import { forbidden } from "@/components/Forbidden";
import { api } from "@/lib/api";
import { formatNumber } from "@/lib/format";
import { can, getSession } from "@/lib/session";

type Current = {
  code: string; acronym: string; name_display: string; organization_type: string; default_locale: string;
  default_currency: string; timezone: string; status: string;
  stats: Record<"sites" | "unit_types" | "departments" | "job_categories" | "job_grades" | "positions" | "budgeted_headcount" | "occupied_headcount" | "vacancies", number>;
};

export async function generateMetadata({ params }: { params: Promise<{ locale: string }> }) {
  const { locale } = await params;
  return { title: (await getTranslations({ locale, namespace: "structure" }))("title") };
}

export default async function OrganizationPage({ params }: { params: Promise<{ locale: string }> }) {
  const { locale } = await params;
  setRequestLocale(locale);
  const session = await getSession(locale);
  if (session.status !== "ok") return null;
  if (!can(session.me, "organizations.view")) return forbidden(locale);
  const t = await getTranslations();
  const org = (await api<{ data: Current }>("/organizations/current", { locale })).data;
  const s = org.stats;
  const cards: { key: keyof Current["stats"]; href: string }[] = [
    { key: "departments", href: "chart" }, { key: "sites", href: "sites" }, { key: "positions", href: "positions" },
    { key: "vacancies", href: "positions?vacant_only=1" }, { key: "job_grades", href: "job-grades" }, { key: "unit_types", href: "unit-types" },
  ];
  const empty = s.unit_types === 0 && s.departments === 0;

  return (
    <div className="stack">
      <h1>{org.name_display} <span className="muted">({org.acronym})</span></h1>
      <section className="card">
        <dl className="props">
          <dt>{t("structure.org.type")}</dt><dd>{t(`structure.options.organization_type.${org.organization_type}`)}</dd>
          <dt>{t("structure.org.locale")}</dt><dd>{t(`locales.${org.default_locale}`)}</dd>
          <dt>{t("structure.org.currency")}</dt><dd>{org.default_currency}</dd>
          <dt>{t("structure.org.timezone")}</dt><dd>{org.timezone}</dd>
          <dt>{t("structure.org.headcount")}</dt>
          <dd>{t("structure.org.headcount_value", { occupied: formatNumber(s.occupied_headcount, locale), budgeted: formatNumber(s.budgeted_headcount, locale) })}</dd>
        </dl>
        <p className="muted" style={{ marginBottom: 0 }}>{t("structure.org.platform_note")}</p>
      </section>

      {empty && can(session.me, "organizations.manage") && (
        <section className="alert" aria-labelledby="start-title">
          <h2 id="start-title" style={{ marginTop: 0 }}>{t("structure.start.title")}</h2>
          <ol style={{ marginBottom: 0 }}>
            <li><a href={`/${locale}/organization/unit-types`}>{t("structure.start.unit_types")}</a></li>
            <li><a href={`/${locale}/organization/sites`}>{t("structure.start.sites")}</a></li>
            <li><a href={`/${locale}/organization/departments`}>{t("structure.start.departments")}</a></li>
            <li><a href={`/${locale}/organization/job-grades`}>{t("structure.start.grades")}</a></li>
            <li><a href={`/${locale}/organization/positions`}>{t("structure.start.positions")}</a></li>
          </ol>
        </section>
      )}

      <div className="grid">
        {cards.map((c) => (
          <a key={c.key} href={`/${locale}/organization/${c.href}`} className="card" style={{ textDecoration: "none", color: "inherit" }}>
            <div className="muted">{t(`structure.stats.${c.key}`)}</div>
            <strong style={{ fontSize: "1.8rem" }}>{formatNumber(s[c.key], locale)}</strong>
          </a>
        ))}
      </div>
    </div>
  );
}
