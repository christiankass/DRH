import { notFound } from "next/navigation";
import { getTranslations, setRequestLocale } from "next-intl/server";
import { ActionForm } from "@/components/forms/ActionForm";
import { forbidden } from "@/components/Forbidden";
import { StructureCell } from "@/components/StructureCell";
import { StructureFields } from "@/components/StructureForm";
import { can, getSession } from "@/lib/session";
import { isResourceKey, resources } from "@/lib/structure";
import { saveStructureItem } from "@/lib/structure-actions";
import { listItems, referenceOptions } from "@/lib/structure-data";

export async function generateMetadata({ params }: { params: Promise<{ locale: string; resource: string }> }) {
  const { locale, resource } = await params;
  if (!isResourceKey(resource)) return {};
  return { title: (await getTranslations({ locale, namespace: "structure.tabs" }))(resource) };
}

/** Liste d'un référentiel de structure et formulaire d'ajout. */
export default async function StructureListPage({
  params,
  searchParams,
}: {
  params: Promise<{ locale: string; resource: string }>;
  searchParams: Promise<Record<string, string | undefined>>;
}) {
  const { locale, resource } = await params;
  const query = await searchParams;
  if (!isResourceKey(resource)) notFound();
  setRequestLocale(locale);
  const session = await getSession(locale);
  if (session.status !== "ok") return null;
  if (!can(session.me, "organizations.view")) return forbidden(locale);
  const t = await getTranslations();
  const ts = (k: string) => t(`structure.${k}`);
  const def = resources[resource];
  const manage = can(session.me, "organizations.manage");

  const filters = new URLSearchParams();
  if (resource === "positions") {
    if (query.vacant_only) filters.set("vacant_only", "1");
    if (query.department_id) filters.set("department_id", query.department_id);
  }
  if (resource === "departments" && query.include_closed) filters.set("include_closed", "1");

  const [list, refs] = await Promise.all([listItems(resource, locale, filters.toString()), referenceOptions(def, locale)]);
  const refLabels = Object.fromEntries(Object.values(refs).flatMap((o) => (o ?? []).map((x) => [x.value, x.label])));

  return (
    <div className="stack">
      <div className="page-head">
        <h1>{t(`structure.tabs.${resource}`)}</h1>
        {resource === "departments" && <a className="button secondary" href={`/${locale}/organization/chart`}>{t("structure.view_chart")}</a>}
      </div>
      <p className="muted">{t(`structure.intro.${resource}`)}</p>
      {query.created && <p className="alert success" role="status">{t("structure.created")}</p>}
      {query.deleted && <p className="alert success" role="status">{t("structure.deleted")}</p>}

      {resource === "positions" && (
        <p>
          {query.vacant_only
            ? <a href={`/${locale}/organization/positions`}>{t("structure.all_positions")}</a>
            : <a href={`/${locale}/organization/positions?vacant_only=1`}>{t("structure.vacant_only")}</a>}
        </p>
      )}
      {resource === "departments" && (
        <p>
          {query.include_closed
            ? <a href={`/${locale}/organization/departments`}>{t("structure.active_only")}</a>
            : <a href={`/${locale}/organization/departments?include_closed=1`}>{t("structure.include_closed")}</a>}
        </p>
      )}

      {manage && (
        <details className="panel" open={list.data.length === 0}>
          <summary>{t(`structure.add.${resource}`)}</summary>
          <ActionForm action={saveStructureItem.bind(null, locale, resource, null)} submitLabel={t("forms.add")}>
            <StructureFields def={def} refs={refs} />
          </ActionForm>
        </details>
      )}

      {list.data.length === 0 ? (
        <p className="card muted">{t("structure.empty")}</p>
      ) : (
        <div className="table-wrap">
          <table className="data">
            <thead>
              <tr>
                {def.columns.map((c) => (
                  <th key={c.key} scope="col" className={c.kind === "number" ? "num" : undefined}>{t(`structure.fields.${c.key}`)}</th>
                ))}
              </tr>
            </thead>
            <tbody>
              {list.data.map((item) => (
                <tr key={item.id} style={item.is_active === false ? { opacity: 0.7 } : undefined}>
                  {def.columns.map((c, i) => (
                    <td key={c.key} className={c.kind === "number" ? "num" : undefined}>
                      {i === 0 || c.key === "code" ? (
                        <a href={`/${locale}/organization/${resource}/${item.id}`}><StructureCell col={c} item={item} locale={locale} t={ts} refLabels={refLabels} /></a>
                      ) : (
                        <StructureCell col={c} item={item} locale={locale} t={ts} refLabels={refLabels} />
                      )}
                    </td>
                  ))}
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
      <p className="muted">{t("structure.count", { count: list.meta.total })}</p>
    </div>
  );
}
