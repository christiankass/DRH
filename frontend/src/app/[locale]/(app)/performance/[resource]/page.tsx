import { ResourceListPage } from "@/components/resource/ResourceListPage";

export default async function Page({ params, searchParams }: { params: Promise<{ locale: string; resource: string }>; searchParams: Promise<Record<string, string | undefined>> }) {
  const { locale, resource } = await params;
  return <ResourceListPage locale={locale} module="performance" resource={resource} query={await searchParams} />;
}
