import { ResourceItemPage } from "@/components/resource/ResourceItemPage";

export default async function Page({ params, searchParams }: { params: Promise<{ locale: string; resource: string; id: string }>; searchParams: Promise<Record<string, string | undefined>> }) {
  const { locale, resource, id } = await params;
  return <ResourceItemPage locale={locale} module="discipline" resource={resource} id={id} query={await searchParams} />;
}
