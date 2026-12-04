import { getTranslations } from "next-intl/server";
import { ModuleLayout } from "@/components/resource/ModuleLayout";

export default async function Layout({ children, params }: { children: React.ReactNode; params: Promise<{ locale: string }> }) {
  const { locale } = await params;
  const t = await getTranslations();
  return (
    <ModuleLayout locale={locale} module="audit">
      <div className="stack">
        <h1>{t("nav.items.audit")}</h1>
        {children}
      </div>
    </ModuleLayout>
  );
}
