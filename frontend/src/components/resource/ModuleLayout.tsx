import { getTranslations } from "next-intl/server";
import { ModuleTabs } from "./ModuleTabs";
import { findModule } from "@/lib/resources/registry";
import { can, getSession } from "@/lib/session";

/** Gabarit d'un module métier : onglets visibles selon les permissions du compte. */
export async function ModuleLayout({ locale, module, children }: { locale: string; module: string; children: React.ReactNode }) {
  const def = findModule(module);
  const session = await getSession(locale);
  const t = await getTranslations();
  if (!def || session.status !== "ok") return <>{children}</>;
  const tabs = [
    ...(def.pages ?? []).filter((p) => can(session.me, p.permission ?? def.view)).map((p) => ({ href: p.href, label: t(`res.tabs.${module}.${p.key}`) })),
    ...def.resources.filter((r) => can(session.me, r.view)).map((r) => ({ href: r.key, label: t(`res.tabs.${module}.${r.key}`) })),
  ];
  return (
    <>
      {tabs.length > 1 && <ModuleTabs base={`/${locale}/${module}`} tabs={tabs} label={t(`nav.items.${navKey(module)}`)} />}
      {children}
    </>
  );
}

/** Clé de menu d'un module (segment d'URL avec tirets -> soulignés). */
export function navKey(module: string): string {
  return module.replace(/-/g, "_");
}
