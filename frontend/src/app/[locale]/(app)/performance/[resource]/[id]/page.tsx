import { ResourceItemPage } from "@/components/resource/ResourceItemPage";
import { ReviewScoring, type ReviewDetail } from "@/components/performance/ReviewScoring";
import { tryApi } from "@/lib/data";
import { can, getSession } from "@/lib/session";

/** Fiches du module Évaluations ; une évaluation affiche en plus sa grille de notation. */
export default async function Page({ params, searchParams }: { params: Promise<{ locale: string; resource: string; id: string }>; searchParams: Promise<Record<string, string | undefined>> }) {
  const { locale, resource, id } = await params;
  let extra: React.ReactNode = null;
  if (resource === "reviews") {
    const [res, session] = await Promise.all([tryApi<{ data: ReviewDetail }>(`/performance-reviews/${encodeURIComponent(id)}`, locale), getSession(locale)]);
    if (res && session.status === "ok") {
      const editable = res.data.status === "draft" && res.data.review_type !== "self" && can(session.me, "performance.manage");
      extra = <ReviewScoring review={res.data} locale={locale} apiPath={`/performance-reviews/${id}/scores`} revalidate={`/${locale}/performance`} editable={editable} />;
    }
  }
  return <ResourceItemPage locale={locale} module="performance" resource={resource} id={id} query={await searchParams}>{extra}</ResourceItemPage>;
}
