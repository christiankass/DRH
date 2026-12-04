import { getTranslations } from "next-intl/server";
import { ResourceItemPage } from "@/components/resource/ResourceItemPage";
import { tryApi } from "@/lib/data";

/** Fiches du recrutement : liens propres aux offres (candidatures) et aux candidatures (engagement). */
export default async function Page({ params, searchParams }: { params: Promise<{ locale: string; resource: string; id: string }>; searchParams: Promise<Record<string, string | undefined>> }) {
  const { locale, resource, id } = await params;
  const t = await getTranslations();
  let extra: React.ReactNode = null;
  if (resource === "offers") {
    extra = <p><a className="button secondary" href={`/${locale}/recruitment/applications?recruitment_offer_id=${encodeURIComponent(id)}`}>{t("recruitment.see_applications")}</a></p>;
  } else if (resource === "applications") {
    const res = await tryApi<{ data: { status: string; hired_employee_id: string | null } }>(`/applications/${encodeURIComponent(id)}`, locale);
    if (res?.data.status === "hired" && res.data.hired_employee_id) {
      extra = (
        <p className="row">
          <a className="button" href={`/${locale}/recruitment/engagement/${id}`}>{t("recruitment.engagement_sheet")}</a>
          <a className="button secondary" href={`/${locale}/employees/${res.data.hired_employee_id}`}>{t("recruitment.see_employee")}</a>
        </p>
      );
    }
  }
  return <ResourceItemPage locale={locale} module="recruitment" resource={resource} id={id} query={await searchParams}>{extra}</ResourceItemPage>;
}
