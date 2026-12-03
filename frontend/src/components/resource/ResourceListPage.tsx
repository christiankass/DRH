import { notFound } from "next/navigation";
import { getTranslations, setRequestLocale } from "next-intl/server";
import { ActionForm } from "@/components/forms/ActionForm";
import { forbidden } from "@/components/Forbidden";
import { Pagination } from "./Pagination";
import { ResourceCell } from "./ResourceCell";
import { ResourceFields } from "./ResourceFields";
import { api } from "@/lib/api";
import { saveResource } from "@/lib/resource-actions";
import { loadRefOptions } from "@/lib/resources/options";
import { findResource } from "@/lib/resources/registry";
import type { Item } from "@/lib/resources/types";
import { can, getSession } from "@/lib/session";
import type { Paginated } from "@/lib/types";

type Props = { locale: string; module: string; resource: string; query: Record<string, string | undefined> };

/** Liste générique d'une ressource de module : filtres, formulaire d'ajout, tableau paginé. */
export async function ResourceListPage({ locale, module, resource, query }: Props) {
  const def = findResource(module, resource);
  if (!def) notFound();
  setRequestLocale(locale);
  const session = await getSession(locale);
  if (session.status !== "ok") return null;
  if (!can(session.me, def.view)) return forbidden(locale);
  const t = await getTranslations();
  const tr = (k: string) => t(`res.${k}`);
  const manage = can(session.me, def.manage) && def.creatable !== false;

  const params = new URLSearchParams({ per_page: String(def.perPage ?? 50), page: query.page ?? "1" });
  for (const f of def.filters ?? []) {
    const v = query[f.name];
    if (v) params.set(f.name, v);
  }
  const [list, refs] = await Promise.all([
    api<Paginated<Item>>(`${def.api}?${params}`, { locale }),
    loadRefOptions([...def.fields, ...(def.filters ?? [])], locale),
  ]);
  const refLabels = Object.fromEntries(Object.values(refs).flatMap((o) => (o ?? []).map((x) => [x.value, x.label])));
  const path = `/${locale}/${module}/${resource}`;
  const filterValues = Object.fromEntries((def.filters ?? []).map((f) => [f.name, query[f.name]]));

  return (
    <div className="stack">
      <div className="page-head">
        <h1>{t(`res.tabs.${module}.${resource}`)}</h1>
      </div>
      <p className="muted">{t(`res.intro.${module}.${resource}`)}</p>
      {query.deleted && <p className="alert success" role="status">{tr("deleted")}</p>}

      {(def.filters ?? []).length > 0 && (
        <form className="toolbar" role="search" method="get">
          {def.filters!.map((f) => (
            <div className="field" key={f.name}>
              <label htmlFor={`flt-${f.name}`}>{t(`res.fields.${f.name}`)}</label>
              {f.type === "select" ? (
                <select id={`flt-${f.name}`} name={f.name} defaultValue={query[f.name] ?? ""}>
                  <option value="">{tr("all")}</option>
                  {f.values.map((v) => <option key={v} value={v}>{t(`res.options.${f.options}.${v}`)}</option>)}
                </select>
              ) : f.type === "reference" ? (
                <select id={`flt-${f.name}`} name={f.name} defaultValue={query[f.name] ?? ""}>
                  <option value="">{tr("all")}</option>
                  {(refs[f.source] ?? []).map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}
                </select>
              ) : f.type === "checkbox" ? (
                <input id={`flt-${f.name}`} type="checkbox" name={f.name} value="1" defaultChecked={!!query[f.name]} />
              ) : (
                <input id={`flt-${f.name}`} type={f.type === "date" ? "date" : "text"} name={f.name} defaultValue={query[f.name] ?? ""} />
              )}
            </div>
          ))}
          <button className="button secondary" type="submit">{tr("filter")}</button>
        </form>
      )}

      {manage && (
        <details className="panel" open={list.data.length === 0 && !Object.values(filterValues).some(Boolean)}>
          <summary>{t(`res.add.${module}.${resource}`)}</summary>
          <ActionForm action={saveResource.bind(null, locale, module, resource, null)} submitLabel={t("forms.add")}>
            <ResourceFields fields={def.fields} refs={refs} />
          </ActionForm>
        </details>
      )}

      {list.data.length === 0 ? (
        <p className="card muted">{tr("empty")}</p>
      ) : (
        <div className="table-wrap">
          <table className="data">
            <caption style={{ position: "absolute", left: -9999 }}>{t(`res.tabs.${module}.${resource}`)}</caption>
            <thead>
              <tr>
                {def.columns.map((c) => (
                  <th key={c.key} scope="col" className={c.kind === "number" || c.kind === "money" ? "num" : undefined}>{t(`res.fields.${c.label ?? c.key}`)}</th>
                ))}
              </tr>
            </thead>
            <tbody>
              {list.data.map((item) => (
                <tr key={item.id} style={item.is_active === false ? { opacity: 0.7 } : undefined}>
                  {def.columns.map((c, i) => (
                    <td key={c.key} className={c.kind === "number" || c.kind === "money" ? "num" : undefined}>
                      {i === 0 ? (
                        <a href={`${path}/${item.id}`}><ResourceCell col={c} item={item} locale={locale} t={tr} refLabels={refLabels} /></a>
                      ) : (
                        <ResourceCell col={c} item={item} locale={locale} t={tr} refLabels={refLabels} />
                      )}
                    </td>
                  ))}
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
      <p className="muted">{tr("count")}: {list.meta.total}</p>
      <Pagination meta={list.meta} query={{ ...filterValues }} path={path} />
    </div>
  );
}
