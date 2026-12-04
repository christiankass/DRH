import { getTranslations } from "next-intl/server";
import { ResourceItemPage } from "@/components/resource/ResourceItemPage";
import { WorkflowHistory, type WorkflowState } from "@/components/WorkflowHistory";
import { tryApi } from "@/lib/data";

/** Fiche d'une demande de congé : propriétés, actions et circuit de validation. */
export default async function Page({ params, searchParams }: { params: Promise<{ locale: string; id: string }>; searchParams: Promise<Record<string, string | undefined>> }) {
  const { locale, id } = await params;
  const t = await getTranslations();
  const res = await tryApi<{ data: { workflow: WorkflowState | null } }>(`/leave-requests/${encodeURIComponent(id)}`, locale);
  return (
    <ResourceItemPage locale={locale} module="leave" resource="requests" id={id} query={await searchParams}>
      {res && (
        <section>
          <h2>{t("workflow.title")}</h2>
          <WorkflowHistory workflow={res.data.workflow} locale={locale} />
        </section>
      )}
    </ResourceItemPage>
  );
}
