import { getTranslations } from "next-intl/server";
import { ActionForm } from "@/components/forms/ActionForm";
import { TextAreaField, TextField } from "@/components/forms/Fields";
import { formatNumber } from "@/lib/format";
import { postTo } from "@/lib/resource-actions";
import type { FieldDef } from "@/lib/resources/types";

export type ReviewItem = { kind: "criterion" | "objective" | "competency"; id: string; label: string; weight: number | null; score: number | null;
  given_weight: number | null; comment: string | null; achievement_rate?: number | null; target_value?: string | null };
export type ReviewDetail = { id: string; status: string; review_type: string; overall_score: number | null; overall_rating: string | null;
  rating_scale_max: number | null; strengths: string | null; improvement_areas: string | null; comments: string | null; employee_comment: string | null;
  items: ReviewItem[] };

/** Grille de notation d'une évaluation (critères et objectifs), modifiable tant qu'elle est en brouillon. */
export async function ReviewScoring({ review, locale, apiPath, revalidate, editable }: {
  review: ReviewDetail; locale: string; apiPath: string; revalidate: string; editable: boolean;
}) {
  const t = await getTranslations();
  const max = review.rating_scale_max;
  const fields: FieldDef[] = [
    ...review.items.flatMap((i): FieldDef[] => [
      { name: `score_${i.kind}_${i.id}`, type: "number" },
      { name: `comment_${i.kind}_${i.id}`, type: "text" },
    ]),
    { name: "strengths", type: "textarea" }, { name: "improvement_areas", type: "textarea" }, { name: "comments", type: "textarea" },
  ];
  const summary = (
    <p><strong>{t("performance.overall")} :</strong> {review.overall_score === null ? "—" : `${formatNumber(review.overall_score, locale)}${max ? ` / ${formatNumber(max, locale)}` : ""}`}
      {review.overall_rating ? ` · ${review.overall_rating}` : ""}</p>
  );

  if (!editable) {
    return (
      <section className="card">
        <h2>{t("performance.scores_title")}</h2>
        {summary}
        <div className="table-wrap"><table className="data">
          <thead><tr><th scope="col">{t("performance.item")}</th><th scope="col">{t("res.fields.weight")}</th><th scope="col">{t("res.fields.score")}</th><th scope="col">{t("res.fields.comment")}</th></tr></thead>
          <tbody>{review.items.map((i) => (
            <tr key={`${i.kind}-${i.id}`}><td>{t(`performance.kind.${i.kind}`)} · {i.label}</td><td>{i.given_weight ?? i.weight ?? 1}</td>
              <td>{i.score === null ? "—" : formatNumber(i.score, locale)}</td><td>{i.comment ?? ""}</td></tr>
          ))}</tbody>
        </table></div>
        {review.strengths && <p><strong>{t("res.fields.strengths")} :</strong> {review.strengths}</p>}
        {review.improvement_areas && <p><strong>{t("res.fields.improvement_areas")} :</strong> {review.improvement_areas}</p>}
        {review.comments && <p><strong>{t("res.fields.comments")} :</strong> {review.comments}</p>}
        {review.employee_comment && <p><strong>{t("res.fields.employee_comment")} :</strong> {review.employee_comment}</p>}
      </section>
    );
  }

  return (
    <section className="card">
      <h2>{t("performance.scores_title")}</h2>
      {summary}
      <p className="muted">{max ? t("performance.scale_help", { max: formatNumber(max, locale) }) : t("performance.no_scale")}</p>
      <ActionForm action={postTo.bind(null, locale, "PUT", apiPath, JSON.stringify(fields), revalidate)} submitLabel={t("performance.save_scores")}
        successMessage={t("performance.scores_saved")}>
        {review.items.length === 0 && <p className="muted">{t("performance.no_items")}</p>}
        {review.items.map((i) => (
          <fieldset key={`${i.kind}-${i.id}`} className="row" style={{ alignItems: "flex-end" }}>
            <legend>{t(`performance.kind.${i.kind}`)} · {i.label}{i.weight ? ` (${t("res.fields.weight")} ${i.weight})` : ""}
              {i.achievement_rate !== undefined && i.achievement_rate !== null ? ` · ${t("res.fields.achievement_rate")} ${i.achievement_rate} %` : ""}</legend>
            <TextField name={`score_${i.kind}_${i.id}`} label={t("res.fields.score")} type="number" min={0} max={max ?? undefined} step={0.25} defaultValue={i.score} />
            <TextField name={`comment_${i.kind}_${i.id}`} label={t("res.fields.comment")} defaultValue={i.comment} maxLength={2000} />
          </fieldset>
        ))}
        <TextAreaField name="strengths" label={t("res.fields.strengths")} defaultValue={review.strengths} />
        <TextAreaField name="improvement_areas" label={t("res.fields.improvement_areas")} defaultValue={review.improvement_areas} />
        <TextAreaField name="comments" label={t("res.fields.comments")} defaultValue={review.comments} />
      </ActionForm>
    </section>
  );
}
