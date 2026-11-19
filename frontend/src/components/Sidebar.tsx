import { getTranslations } from "next-intl/server";
import { navigation } from "@/lib/navigation";
import { can } from "@/lib/session-utils";
import type { Me } from "@/lib/types";
import styles from "./shell.module.css";

export async function Sidebar({ me, locale }: { me: Me; locale: string }) {
  const t = await getTranslations("nav");
  return (
    <nav className={styles.sidebar} aria-label={t("groups.overview")}>
      {navigation.map((group) => {
        const items = group.items.filter((i) => can(me, i.permission));
        if (items.length === 0) return null;
        return (
          <div key={group.key} className={styles.group}>
            <p className={styles.groupTitle}>{t(`groups.${group.key}`)}</p>
            <ul>
              {items.map((item) => (
                <li key={item.key}>
                  <a href={`/${locale}${item.href === "/" ? "" : item.href}`}>
                    {t(`items.${item.key}`)}
                    {!item.available && <span className={styles.lot}>{item.lot}</span>}
                  </a>
                </li>
              ))}
            </ul>
          </div>
        );
      })}
    </nav>
  );
}
