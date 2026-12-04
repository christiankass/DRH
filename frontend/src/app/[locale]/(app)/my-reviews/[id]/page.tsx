import { notFound } from "next/navigation";
import { getTranslations, setRequestLocale } from "next-intl/server";
import { ActionForm } from "@/components/forms/ActionForm";
import { TextAreaField } from "@/components/forms/Fields";
import { ReviewScoring, type ReviewDetail } from "@/components/performance/ReviewScoring";
import { tryApi } from "@/lib/data";
import { postTo } from "@/lib/resource-actions";
import { getSession } from "@/lib/session";

/** Portail : une évaluation (prise de connaissance ou contestation) ou une auto-évaluation à remplir. */
export default async function MyReviewPage({ params }: { params: Promise<{ locale: string; id: string }> }) {
  const { locale, id } = await params;
  setRequestLocale(locale);
  const session = await getSession(locale);
  if (session.status !== "ok") return null;
  const t = await getTranslations();
  const res = await tryApi<{ data: ReviewDetail & { cycle: { name_display: string } | null; reviewer: { full_name: string } | null } }>(`/me/performance-reviews/${encodeURIComponent(id)}`, locale);
  if (!res) notFound();
  const r = res.data;
  const revalidate = `/${locale}/my-reviews`;
  const self = r.review_type === "self";
  const comment = JSON.stringify([{ name: "employee_comment", type: "textarea" }]);

  return (
    <div className="stack" style={{ maxWidth: 1000 }}>
      <p><a href={`/${locale}/my-reviews`}>← {t("nav.items.my_reviews")}</a></p>
      <div className="page-head">
        <h1>{r.cycle?.name_display} · {t(`res.options.review_type.${r.review_type}`)}</h1>
        <span className={`badge status-${r.status}`}>{t(`res.options.status.${r.status}`)}</span>
      </div>
      {r.reviewer && !self && <p className="muted">{t("res.fields.reviewer_employee_id")} : {r.reviewer.full_name}</p>}
      <ReviewScoring review={r} locale={locale} apiPath={`/me/performance-reviews/${id}/scores`} revalidate={revalidate} editable={self && r.status === "draft"} />
      {self && r.status === "draft" && (
        <section className="card">
          <h2>{t("performance.self_submit_title")}</h2>
          <ActionForm action={postTo.bind(null, locale, "POST", `/me/performance-reviews/${id}/submit`, "[]", revalidate)} submitLabel={t("res.actions.submit")} confirm={t("performance.self_submit_confirm")} />
        </section>
      )}
      {!self && r.status === "submitted" && (
        <section className="card">
          <h2>{t("performance.respond_title")}</h2>
          <p className="muted">{t("performance.respond_intro")}</p>
          <ActionForm action={postTo.bind(null, locale, "POST", `/me/performance-reviews/${id}/acknowledge`, comment, revalidate)} submitLabel={t("performance.acknowledge")}>
            <TextAreaField name="employee_comment" label={t("res.fields.employee_comment")} />
          </ActionForm>
          <ActionForm action={postTo.bind(null, locale, "POST", `/me/performance-reviews/${id}/contest`, comment, revalidate)} submitLabel={t("performance.contest")} danger>
            <TextAreaField name="employee_comment" label={t("res.fields.employee_comment")} required />
          </ActionForm>
        </section>
      )}
    </div>
  );
}
