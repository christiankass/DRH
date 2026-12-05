import { NoFileNotice } from "@/components/NoFileNotice";
import { getTranslations, setRequestLocale } from "next-intl/server";
import { ActionForm } from "@/components/forms/ActionForm";
import { SelectField } from "@/components/forms/Fields";
import { api, isNoEmployeeFile } from "@/lib/api";
import { formatNumber } from "@/lib/format";
import { postAndOpen } from "@/lib/resource-actions";
import { loadOptions } from "@/lib/resources/options";
import { getSession } from "@/lib/session";

type Row = { id: string; cycle: { name_display: string } | null; review_type: string; overall_score: number | null; overall_rating: string | null; status: string };

/** Portail : mes évaluations (transmises par le supérieur) et mes auto-évaluations. */
export default async function MyReviewsPage({ params }: { params: Promise<{ locale: string }> }) {
  const { locale } = await params;
  setRequestLocale(locale);
  const session = await getSession(locale);
  if (session.status !== "ok") return null;
  const t = await getTranslations();
  let rows: Row[] | null = null;
  try {
    rows = (await api<{ data: Row[] }>("/me/performance-reviews", { locale })).data;
  } catch (e) {
    if (!isNoEmployeeFile(e)) throw e;
  }
  const cycles = rows ? await loadOptions("performance-cycles", locale) : [];

  return (
    <div className="stack" style={{ maxWidth: 1000 }}>
      <h1>{t("nav.items.my_reviews")}</h1>
      {rows === null ? <NoFileNotice me={session.me} /> : (
        <>
          {rows.length === 0 ? <p className="muted">{t("res.empty")}</p> : (
            <div className="table-wrap"><table className="data">
              <thead><tr><th scope="col">{t("res.fields.performance_cycle_id")}</th><th scope="col">{t("res.fields.review_type")}</th>
                <th scope="col">{t("res.fields.overall_score")}</th><th scope="col">{t("res.fields.overall_rating")}</th><th scope="col">{t("res.fields.status")}</th></tr></thead>
              <tbody>{rows.map((r) => (
                <tr key={r.id}><td><a href={`/${locale}/my-reviews/${r.id}`}>{r.cycle?.name_display}</a></td><td>{t(`res.options.review_type.${r.review_type}`)}</td>
                  <td>{r.overall_score === null ? "—" : formatNumber(r.overall_score, locale)}</td><td>{r.overall_rating ?? "—"}</td>
                  <td><span className={`badge status-${r.status}`}>{t(`res.options.status.${r.status}`)}</span></td></tr>
              ))}</tbody>
            </table></div>
          )}
          {cycles.length > 0 && (
            <section className="card">
              <h2>{t("performance.self_title")}</h2>
              <p className="muted">{t("performance.self_intro")}</p>
              <ActionForm action={postAndOpen.bind(null, locale, "/me/performance-reviews", JSON.stringify([{ name: "performance_cycle_id", type: "text", required: true }]), `/${locale}/my-reviews/`)}
                submitLabel={t("performance.self_start")}>
                <SelectField name="performance_cycle_id" label={t("res.fields.performance_cycle_id")} required options={cycles} emptyLabel={t("forms.choose")} />
              </ActionForm>
            </section>
          )}
        </>
      )}
    </div>
  );
}
