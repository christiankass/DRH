import { getTranslations, setRequestLocale } from "next-intl/server";
import { forbidden } from "@/components/Forbidden";
import { api } from "@/lib/api";
import { can, getSession } from "@/lib/session";
import type { DepartmentNode } from "@/lib/types";

export async function generateMetadata({ params }: { params: Promise<{ locale: string }> }) {
  const { locale } = await params;
  return { title: (await getTranslations({ locale, namespace: "structure.tabs" }))("chart") };
}

async function Node({ node, locale }: { node: DepartmentNode; locale: string }) {
  const t = await getTranslations("structure");
  return (
    <li>
      <span className="tree-node">
        <a href={`/${locale}/organization/departments/${node.id}`}><strong>{node.name_display}</strong></a>
        {node.org_unit_type && <span className="badge">{node.org_unit_type.name_display}</span>}
        <span className="muted">{node.code}</span>
        {node.head_position && <span className="muted">· {t("head")} : {node.head_position.title_display}</span>}
        {node.budgeted_headcount > 0 && (
          <a className="muted" href={`/${locale}/organization/positions?department_id=${node.id}`}>
            · {t("chart_headcount", { occupied: node.occupied_headcount, budgeted: node.budgeted_headcount })}
          </a>
        )}
      </span>
      {node.children.length > 0 && (
        <ul>{node.children.map((c) => <Node key={c.id} node={c} locale={locale} />)}</ul>
      )}
    </li>
  );
}

/** Organigramme arborescent à une date (historique consultable). */
export default async function ChartPage({ params, searchParams }: { params: Promise<{ locale: string }>; searchParams: Promise<{ date?: string }> }) {
  const { locale } = await params;
  const { date } = await searchParams;
  setRequestLocale(locale);
  const session = await getSession(locale);
  if (session.status !== "ok") return null;
  if (!can(session.me, "organizations.view")) return forbidden(locale);
  const t = await getTranslations("structure");
  const valid = date && /^\d{4}-\d{2}-\d{2}$/.test(date) ? date : undefined;
  const tree = (await api<{ data: DepartmentNode[] }>(`/departments?tree=1${valid ? `&date=${valid}` : ""}`, { locale })).data;

  return (
    <div className="stack">
      <div className="page-head">
        <h1>{t("tabs.chart")}</h1>
        {can(session.me, "organizations.manage") && <a className="button" href={`/${locale}/organization/departments`}>{t("add.departments")}</a>}
      </div>
      <form className="toolbar" method="get">
        <div className="field">
          <label htmlFor="date">{t("chart_date")}</label>
          <input id="date" name="date" type="date" defaultValue={valid ?? new Date().toISOString().slice(0, 10)} />
        </div>
        <button className="button secondary" type="submit">{t("chart_show")}</button>
      </form>
      {tree.length === 0 ? (
        <p className="card muted">{t("chart_empty")}</p>
      ) : (
        <section className="card" aria-label={t("tabs.chart")}>
          <ul className="tree">{tree.map((n) => <Node key={n.id} node={n} locale={locale} />)}</ul>
        </section>
      )}
    </div>
  );
}
