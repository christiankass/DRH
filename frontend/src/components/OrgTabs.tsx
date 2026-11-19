"use client";

import { usePathname } from "next/navigation";
import { useTranslations } from "next-intl";

const TABS = ["", "chart", "departments", "unit-types", "sites", "positions", "job-grades", "job-categories"] as const;

/** Onglets de l'espace « Institutions et organigramme ». */
export function OrgTabs({ locale }: { locale: string }) {
  const t = useTranslations("structure.tabs");
  const path = usePathname();
  const base = `/${locale}/organization`;
  return (
    <nav className="tabs" aria-label={t("label")}>
      {TABS.map((tab) => {
        const href = tab ? `${base}/${tab}` : base;
        const current = tab ? path === href || path.startsWith(`${href}/`) : path === base;
        return (
          <a key={tab || "overview"} href={href} aria-current={current ? "page" : undefined}>{t(tab || "overview")}</a>
        );
      })}
    </nav>
  );
}
