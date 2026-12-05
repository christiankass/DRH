import { getTranslations, setRequestLocale } from "next-intl/server";
import { navigation } from "@/lib/navigation";
import { can, getSession } from "@/lib/session";

export default async function DashboardPage({ params }: { params: Promise<{ locale: string }> }) {
  const { locale } = await params;
  setRequestLocale(locale);
  const session = await getSession(locale);
  if (session.status !== "ok") return null;
  const { me } = session;
  const t = await getTranslations();
  const modules = navigation.flatMap((g) => g.items).filter((i) => i.module && can(me, i.permission));

  return (
    <>
      <h1>{t("dashboard.title")}</h1>
      <p>{t("dashboard.welcome", { name: me.user.display_name })}</p>
      {me.organization ? (
        <p className="muted">{t("dashboard.active_organization", { organization: me.organization.name_display })}</p>
      ) : (
        <p className="alert warning" role="status">{t("dashboard.no_organization")}</p>
      )}
      <h2>{t("dashboard.roadmap_title")}</h2>
      <p className="muted">{t("dashboard.roadmap_intro")}</p>
      <div className="grid">
        {modules.map((m) => (
          <a key={m.key} href={`/${locale}${m.href}`} className="card" style={{ textDecoration: "none", color: "inherit" }}>
            <strong>{t(`nav.items.${m.key}`)}</strong>
            <div className="muted">{m.module}</div>
            <span className={`badge ${m.available ? "ok" : ""}`}>
              {m.available ? t("dashboard.available") : t("dashboard.planned", { lot: m.lot })}
            </span>
          </a>
        ))}
      </div>
    </>
  );
}
