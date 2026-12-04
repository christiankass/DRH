import { ModuleLayout } from "@/components/resource/ModuleLayout";

export default async function Layout({ children, params }: { children: React.ReactNode; params: Promise<{ locale: string }> }) {
  const { locale } = await params;
  return <ModuleLayout locale={locale} module="performance">{children}</ModuleLayout>;
}
