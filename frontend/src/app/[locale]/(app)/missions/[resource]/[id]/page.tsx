import { ResourceItemPage } from "@/components/resource/ResourceItemPage";
import { MissionDetail, type Mission } from "@/components/missions/MissionDetail";
import { tryApi } from "@/lib/data";

/** Fiches du module Missions ; un ordre de mission affiche ses participants, rapports et circuit. */
export default async function Page({ params, searchParams }: { params: Promise<{ locale: string; resource: string; id: string }>; searchParams: Promise<Record<string, string | undefined>> }) {
  const { locale, resource, id } = await params;
  let extra: React.ReactNode = null;
  if (resource === "orders") {
    const res = await tryApi<{ data: Mission }>(`/missions/${encodeURIComponent(id)}`, locale);
    if (res) extra = <MissionDetail mission={res.data} locale={locale} />;
  }
  return <ResourceItemPage locale={locale} module="missions" resource={resource} id={id} query={await searchParams}>{extra}</ResourceItemPage>;
}
