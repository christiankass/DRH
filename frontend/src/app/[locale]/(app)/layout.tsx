export const dynamic = "force-dynamic";

import { redirect } from "next/navigation";
import { getTranslations, setRequestLocale } from "next-intl/server";
import { LocaleSwitcher } from "@/components/LocaleSwitcher";
import { OrgSwitcher } from "@/components/OrgSwitcher";
import { ThemeSwitcher } from "@/components/ThemeSwitcher";
import { Sidebar } from "@/components/Sidebar";
import styles from "@/components/shell.module.css";
import { logout } from "@/lib/actions";
import { getSession } from "@/lib/session";

export default async function AppLayout({
  children,
  params,
}: {
  children: React.ReactNode;
  params: Promise<{ locale: string }>;
}) {
  const { locale } = await params;
  setRequestLocale(locale);
  const session = await getSession(locale);
  if (session.status === "anonymous") redirect(`/${locale}/login?reason=expired`);

  const t = await getTranslations();
  if (session.status === "error") {
    return (
      <main id="content" className={styles.content}>
        <p className="alert error" role="alert">
          {session.error.code === "api_unreachable"
            ? t("login.unreachable")
            : t("errors.generic", { reference: session.error.requestId ?? session.error.code })}
        </p>
      </main>
    );
  }
  const { me } = session;

  return (
    <div className={styles.shell}>
      <div className={`${styles.sidebarWrap} no-print`}>
        <p className={styles.brand}>{t("app.name")}</p>
        {/* Menu repliable sur petit écran, sans JavaScript. */}
        <input type="checkbox" id="menu-toggle" className={styles.menuCheck} />
        <label htmlFor="menu-toggle" className={`button secondary ${styles.menuToggle}`}>{t("header.menu")}</label>
        <Sidebar me={me} locale={locale} />
      </div>
      <div className={styles.main}>
        <header className={`${styles.header} no-print`}>
          <OrgSwitcher me={me} locale={locale} />
          <div className={styles.headerRight}>
            <span className="muted">{me.user.display_name}</span>
            <LocaleSwitcher current={locale} />
            <ThemeSwitcher />
            <form action={logout.bind(null, locale)}>
              <button className="button secondary" type="submit">{t("header.logout")}</button>
            </form>
          </div>
        </header>
        <main id="content" className={styles.content}>
          {me.mfa_setup_required && (
            <p className="alert warning" role="status">
              {t("security.banner", { count: me.permissions_pending_mfa?.length ?? 0 })}{" "}
              <a href={`/${locale}/me/security`}>{t("security.banner_link")}</a>
            </p>
          )}
          {children}
        </main>
      </div>
    </div>
  );
}
