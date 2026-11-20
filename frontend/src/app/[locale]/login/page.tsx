import { getTranslations, setRequestLocale } from "next-intl/server";
import { LocaleLinks } from "@/components/LocaleSwitcher";
import { ThemeSwitcher } from "@/components/ThemeSwitcher";
import { LoginForm } from "./LoginForm";
import styles from "./login.module.css";

export async function generateMetadata({ params }: { params: Promise<{ locale: string }> }) {
  const { locale } = await params;
  const t = await getTranslations({ locale, namespace: "login" });
  return { title: t("title") };
}

export default async function LoginPage({
  params,
  searchParams,
}: {
  params: Promise<{ locale: string }>;
  searchParams: Promise<{ reason?: string }>;
}) {
  const { locale } = await params;
  const { reason } = await searchParams;
  setRequestLocale(locale);
  const t = await getTranslations("login");
  const app = await getTranslations("app");
  const notice = reason && ["idle", "expired", "logged_out", "password_reset"].includes(reason) ? t(reason as "idle") : null;

  return (
    <main id="content" className={styles.page}>
      <div className={`card ${styles.box}`}>
        <p className={styles.brand}>{app("name")}</p>
        <p className="muted">{app("tagline")}</p>
        <h1>{t("title")}</h1>
        <p className="muted">{t("subtitle")}</p>
        {notice && <p className="alert" role="status">{notice}</p>}
        <LoginForm locale={locale} />
        <nav className={styles.locales} aria-label="Language">
          <LocaleLinks current={locale} path="/login" />
        </nav>
        <div className={styles.locales}><ThemeSwitcher /></div>
      </div>
    </main>
  );
}
