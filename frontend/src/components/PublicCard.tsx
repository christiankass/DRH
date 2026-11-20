import { getTranslations } from "next-intl/server";
import { LocaleLinks } from "@/components/LocaleSwitcher";
import { ThemeSwitcher } from "@/components/ThemeSwitcher";
import styles from "@/app/[locale]/login/login.module.css";

/** Cadre des pages publiques (connexion, mot de passe oublié, réinitialisation). */
export async function PublicCard({ locale, path, title, subtitle, children }: {
  locale: string; path: string; title: string; subtitle?: string; children: React.ReactNode;
}) {
  const app = await getTranslations("app");
  return (
    <main id="content" className={styles.page}>
      <div className={`card ${styles.box}`}>
        <p className={styles.brand}>{app("name")}</p>
        <p className="muted">{app("tagline")}</p>
        <h1>{title}</h1>
        {subtitle && <p className="muted">{subtitle}</p>}
        {children}
        <nav className={styles.locales} aria-label="Language">
          <LocaleLinks current={locale} path={path} />
        </nav>
        <div className={styles.locales}><ThemeSwitcher /></div>
      </div>
    </main>
  );
}
