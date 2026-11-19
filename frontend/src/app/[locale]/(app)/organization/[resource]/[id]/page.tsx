import { notFound } from "next/navigation";
import { getTranslations, setRequestLocale } from "next-intl/server";
import { ActionForm } from "@/components/forms/ActionForm";
import { TextField } from "@/components/forms/Fields";
import { forbidden } from "@/components/Forbidden";
import { StructureFields } from "@/components/StructureForm";
import { tryApi } from "@/lib/data";
import { formatDate } from "@/lib/format";
import { can, getSession } from "@/lib/session";
import { isResourceKey, resources } from "@/lib/structure";
import { closeDepartment, deleteStructureItem, saveStructureItem } from "@/lib/structure-actions";
import { referenceOptions } from "@/lib/structure-data";
import type { StructureItem } from "@/lib/types";

/** Fiche d'un élément de structure : modification, fermeture (unités), suppression. */
export default async function StructureItemPage({ params }: { params: Promise<{ locale: string; resource: string; id: string }> }) {
  const { locale, resource, id } = await params;
  if (!isResourceKey(resource)) notFound();
  setRequestLocale(locale);
  const session = await getSession(locale);
  if (session.status !== "ok") return null;
  if (!can(session.me, "organizations.view")) return forbidden(locale);
  const t = await getTranslations();
  const def = resources[resource];
  const res = await tryApi<{ data: StructureItem }>(`${def.api}/${encodeURIComponent(id)}`, locale);
  if (!res) notFound();
  const item = res.data;
  const manage = can(session.me, "organizations.manage");
  const refs = await referenceOptions(def, locale);
  const title = String(item[`${def.label}_display`] ?? item.code);

  return (
    <div className="stack" style={{ maxWidth: 900 }}>
      <p><a href={`/${locale}/organization/${resource}`}>← {t(`structure.tabs.${resource}`)}</a></p>
      <div className="page-head">
        <h1>{title} <span className="muted">({item.code})</span></h1>
        {resource === "departments" && item.is_active === false && <span className="badge danger">{t("structure.closed_on", { date: formatDate(item.valid_to as string, locale) })}</span>}
      </div>

      {resource === "positions" && (
        <p className="card">
          {t("structure.occupancy", { occupied: Number(item.occupied ?? 0), budgeted: Number(item.budgeted_headcount ?? 0), vacancies: Number(item.vacancies ?? 0) })}
        </p>
      )}
      {resource === "departments" && (
        <p><a href={`/${locale}/organization/positions?department_id=${item.id}`}>{t("structure.unit_positions", { count: Number(item.positions_count ?? 0) })}</a></p>
      )}

      {manage ? (
        <>
          <ActionForm action={saveStructureItem.bind(null, locale, resource, item.id)} submitLabel={t("forms.save")} successMessage={t("forms.saved")} className="card">
            <StructureFields def={def} item={item} refs={refs} />
          </ActionForm>

          {resource === "departments" && item.is_active !== false && (
            <section className="card" aria-labelledby="close-title">
              <h2 id="close-title" style={{ marginTop: 0 }}>{t("structure.close_title")}</h2>
              <p className="muted">{t("structure.close_intro")}</p>
              <ActionForm action={closeDepartment.bind(null, locale, item.id)} submitLabel={t("structure.close_submit")} confirm={t("structure.close_confirm")} danger>
                <TextField name="valid_to" type="date" label={t("structure.fields.valid_to")} required defaultValue={new Date().toISOString().slice(0, 10)} />
              </ActionForm>
            </section>
          )}

          <section aria-labelledby="delete-title">
            <h2 id="delete-title">{t("structure.delete_title")}</h2>
            <p className="muted">{t("structure.delete_intro")}</p>
            <ActionForm action={deleteStructureItem.bind(null, locale, resource, item.id)} submitLabel={t("forms.delete")} confirm={t("structure.delete_confirm")} danger />
          </section>
        </>
      ) : (
        <section className="card">
          <dl className="props">
            {def.fields.map((f) => {
              const v = item[`${f.name}_display`] ?? item[f.name];
              return [<dt key={`${f.name}-dt`}>{t(`structure.fields.${f.name}`)}</dt>, <dd key={`${f.name}-dd`}>{v === null || v === undefined ? "—" : typeof v === "object" ? Object.values(v as object).join(" / ") : String(v)}</dd>];
            })}
          </dl>
        </section>
      )}
    </div>
  );
}
