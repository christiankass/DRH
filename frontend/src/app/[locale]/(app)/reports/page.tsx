import { getTranslations, setRequestLocale } from "next-intl/server";
import { forbidden } from "@/components/Forbidden";
import { api } from "@/lib/api";
import { formatNumber } from "@/lib/format";
import { reportSession } from "./guard";

type Overview = Record<string, number | null>;

/** Tableau de bord : indicateurs clés de l'institution, avec lien vers l'écran concerné. */
export default async function OverviewPage({ params }: { params: Promise<{ locale: string }> }) {
  const { locale } = await params;
  setRequestLocale(locale);
  const s = await reportSession(locale);
  if (!s.me) return null;
  if (!s.ok) return forbidden(locale);
  const t = await getTranslations();
  const o = (await api<{ data: Overview }>("/reports/overview", { locale })).data;
  const tiles: { key: string; value: number | null; href?: string; extra?: string }[] = [
    { key: "headcount", value: o.headcount, href: "/employees" },
    { key: "women", value: o.women, extra: o.women_rate === null ? undefined : `${formatNumber(o.women_rate, locale)} %` },
    { key: "pre_hire", value: o.pre_hire, href: "/employees" },
    { key: "vacancies", value: o.vacancies, href: "/reports/positions", extra: t("reports.of_budgeted", { n: formatNumber(o.budgeted_positions ?? 0, locale) }) },
    { key: "on_leave_today", value: o.on_leave_today, href: "/leave" },
    { key: "on_mission_today", value: o.on_mission_today, href: "/missions" },
    { key: "pending_leave_requests", value: o.pending_leave_requests, href: "/my-approvals" },
    { key: "pending_missions", value: o.pending_missions, href: "/missions/orders?status=submitted" },
    { key: "trainings_in_progress", value: o.trainings_in_progress, href: "/training/sessions" },
    { key: "open_offers", value: o.open_offers, href: "/recruitment" },
    { key: "contracts_expiring", value: o.contracts_expiring, href: "/contracts",
      extra: o.contracts_warning_days === null ? t("reports.setting_missing") : t("reports.within_days", { days: o.contracts_warning_days }) },
    { key: "missing_documents", value: o.missing_documents, href: "/documents" },
    { key: "exits_this_year", value: o.exits_this_year, href: "/exits/records" },
  ];
  return (
    <>
      <p className="muted">{t("reports.overview_intro", { organization: s.me.organization?.name_display ?? "" })}</p>
      <div className="grid">
        {tiles.map((k) => {
          const body = (
            <>
              <div className="muted">{t(`reports.kpi.${k.key}`)}</div>
              <strong style={{ fontSize: "1.8rem" }}>{k.value === null ? "—" : formatNumber(k.value, locale)}</strong>
              {k.extra && <div className="muted">{k.extra}</div>}
            </>
          );
          return k.href
            ? <a key={k.key} href={`/${locale}${k.href}`} className="card" style={{ textDecoration: "none", color: "inherit" }}>{body}</a>
            : <div key={k.key} className="card">{body}</div>;
        })}
      </div>
    </>
  );
}
