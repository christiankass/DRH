import { getTranslations } from "next-intl/server";
import { ResourceItemPage } from "@/components/resource/ResourceItemPage";

/** Fiche d'un départ : lien vers le certificat de cessation de service une fois le départ effectif. */
export default async function Page({ params, searchParams }: { params: Promise<{ locale: string; resource: string; id: string }>; searchParams: Promise<Record<string, string | undefined>> }) {
  const { locale, resource, id } = await params;
  const t = await getTranslations();
  return (
    <ResourceItemPage locale={locale} module="exits" resource={resource} id={id} query={await searchParams}>
      {resource === "records" && (
        <p className="no-print"><a className="button secondary" href={`/${locale}/exits/certificate/${id}`}>{t("exits.certificate")}</a></p>
      )}
    </ResourceItemPage>
  );
}
