import { OrgTabs } from "@/components/OrgTabs";

export default async function OrganizationLayout({ children, params }: { children: React.ReactNode; params: Promise<{ locale: string }> }) {
  const { locale } = await params;
  return (
    <>
      <OrgTabs locale={locale} />
      {children}
    </>
  );
}
