"use client";

import { usePathname } from "next/navigation";

/** Onglets d'un module : pages propres puis ressources génériques. Libellés déjà traduits. */
export function ModuleTabs({ base, tabs, label }: { base: string; tabs: { href: string; label: string }[]; label: string }) {
  const path = usePathname();
  return (
    <nav className="tabs" aria-label={label}>
      {tabs.map((tab) => {
        const href = tab.href ? `${base}/${tab.href}` : base;
        const current = tab.href ? path === href || path.startsWith(`${href}/`) : path === base;
        return <a key={tab.href || "home"} href={href} aria-current={current ? "page" : undefined}>{tab.label}</a>;
      })}
    </nav>
  );
}
