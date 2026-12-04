import { getTranslations, setRequestLocale } from "next-intl/server";
import { forbidden } from "@/components/Forbidden";
import { SelectField } from "@/components/forms/Fields";
import { api } from "@/lib/api";
import { formatNumber } from "@/lib/format";
import { loadOptions } from "@/lib/resources/options";
import { can, getSession } from "@/lib/session";

type Matrix = {
  competencies: { id: string; code: string; name_display: string; employees: number; average_level: number }[];
  employees: { id: string; employee_number: string; full_name: string; levels: Record<string, number> }[];
};

/** Cartographie des compétences : dernier niveau évalué de chaque agent, couverture par compétence. */
export default async function CompetencyMatrixPage({ params, searchParams }: {
  params: Promise<{ locale: string }>; searchParams: Promise<Record<string, string | undefined>>;
}) {
  const { locale } = await params;
  const query = await searchParams;
  setRequestLocale(locale);
  const session = await getSession(locale);
  if (session.status !== "ok") return null;
  if (!can(session.me, "training.view")) return forbidden(locale);
  const t = await getTranslations();
  const qs = new URLSearchParams(Object.entries({ department_id: query.department_id, competency_id: query.competency_id, min_level: query.min_level })
    .filter((e): e is [string, string] => !!e[1]));
  const [matrix, departments, competencies] = await Promise.all([
    api<{ data: Matrix }>(`/competency-matrix?${qs}`, { locale }),
    loadOptions("departments", locale),
    loadOptions("competencies", locale),
  ]);
  const m = matrix.data;
  const levels = ["1", "2", "3", "4", "5"].map((l) => ({ value: l, label: t(`res.options.level.${l}`) }));

  return (
    <div className="stack">
      <div className="page-head"><h1>{t("training.matrix_title")}</h1></div>
      <p className="muted">{t("training.matrix_intro")}</p>
      <form method="get" className="filters row">
        <SelectField name="department_id" label={t("res.fields.department_id")} options={departments} defaultValue={query.department_id} emptyLabel={t("res.all")} />
        <SelectField name="competency_id" label={t("res.fields.competency_id")} options={competencies} defaultValue={query.competency_id} emptyLabel={t("res.all")} />
        <SelectField name="min_level" label={t("training.min_level")} options={levels} defaultValue={query.min_level} emptyLabel={t("res.all")} />
        <button type="submit" className="button secondary">{t("res.filter")}</button>
      </form>
      {m.employees.length === 0 ? <p className="muted">{t("training.matrix_empty")}</p> : (
        <div className="table-wrap">
          <table className="data">
            <caption className="sr-only">{t("training.matrix_title")}</caption>
            <thead>
              <tr>
                <th scope="col">{t("res.fields.employee_id")}</th>
                {m.competencies.map((c) => <th key={c.id} scope="col" title={c.name_display}>{c.code}</th>)}
              </tr>
            </thead>
            <tbody>
              {m.employees.map((e) => (
                <tr key={e.id}>
                  <th scope="row"><a href={`/${locale}/employees/${e.id}`}>{e.full_name}</a> <span className="muted">({e.employee_number})</span></th>
                  {m.competencies.map((c) => {
                    const lv = e.levels[c.id];
                    return <td key={c.id}>{lv ? <span className={`badge level-${lv}`} title={t(`res.options.level.${lv}`)}>{lv}</span> : <span className="muted">—</span>}</td>;
                  })}
                </tr>
              ))}
            </tbody>
            <tfoot>
              <tr>
                <th scope="row">{t("training.coverage")}</th>
                {m.competencies.map((c) => (
                  <td key={c.id}>{t("training.coverage_cell", { count: c.employees, average: formatNumber(c.average_level, locale) })}</td>
                ))}
              </tr>
            </tfoot>
          </table>
        </div>
      )}
      <p><a href={`/${locale}/training/assessments`}>{t("training.record_assessment")}</a></p>
    </div>
  );
}
