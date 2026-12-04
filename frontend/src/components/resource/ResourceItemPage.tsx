import { notFound } from "next/navigation";
import { getTranslations, setRequestLocale } from "next-intl/server";
import { ActionForm } from "@/components/forms/ActionForm";
import { forbidden } from "@/components/Forbidden";
import { ResourceCell } from "./ResourceCell";
import { ResourceFields } from "./ResourceFields";
import { tryApi } from "@/lib/data";
import { deleteResource, runItemAction, saveResource } from "@/lib/resource-actions";
import { loadRefOptions } from "@/lib/resources/options";
import { findResource } from "@/lib/resources/registry";
import type { Item } from "@/lib/resources/types";
import { can, getSession } from "@/lib/session";

type Props = { locale: string; module: string; resource: string; id: string; query?: Record<string, string | undefined>; children?: React.ReactNode };

/** Fiche générique : propriétés, modification, actions métier, suppression. */
export async function ResourceItemPage({ locale, module, resource, id, query = {}, children }: Props) {
  const def = findResource(module, resource);
  if (!def) notFound();
  setRequestLocale(locale);
  const session = await getSession(locale);
  if (session.status !== "ok") return null;
  if (!can(session.me, def.view)) return forbidden(locale);
  const t = await getTranslations();
  const tr = (k: string) => t(`res.${k}`);
  const res = await tryApi<{ data: Item }>(`${def.api}/${encodeURIComponent(id)}`, locale);
  if (!res) notFound();
  const item = res.data;
  const refs = await loadRefOptions([...def.fields, ...(def.actions ?? []).flatMap((a) => a.fields ?? [])], locale);
  const refLabels = Object.fromEntries(Object.values(refs).flatMap((o) => (o ?? []).map((x) => [x.value, x.label])));
  const display = item[`${def.label}_display`] ?? item[def.label] ?? item.code ?? item.reference_number;
  const labelCol = def.columns.find((c) => c.key === def.label && c.kind === "badge");
  const title = labelCol && typeof display === "string" ? t(`res.options.${labelCol.options}.${display}`)
    : typeof display === "object" && display ? Object.values(display as object).join(" / ") : String(display ?? "");
  const manage = can(session.me, def.manage);
  const locked = item.is_national === true || item.editable === false;
  const editable = manage && def.editable !== false && !locked;
  const status = typeof item.status === "string" ? item.status : null;
  // Libellés du statut : ceux de la colonne « status » de la ressource (ex. edge_status), sinon la liste commune.
  const statusOptions = def.columns.find((c) => c.key === "status")?.options ?? "status";
  const actions = (def.actions ?? []).filter((a) => can(session.me, a.permission) && (!a.when || (status !== null && a.when.includes(status))));

  return (
    <div className="stack" style={{ maxWidth: 1000 }}>
      <p><a href={`/${locale}/${module}/${resource}`}>← {t(`res.tabs.${module}.${resource}`)}</a></p>
      <div className="page-head">
        <h1>{title} {item.code && item.code !== title ? <span className="muted">({String(item.code)})</span> : null}</h1>
        {status && <span className={`badge status-${status}`}>{t.has(`res.options.${statusOptions}.${status}`) ? t(`res.options.${statusOptions}.${status}`) : status}</span>}
      </div>
      {query.created && <p className="alert success" role="status">{tr("created")}</p>}

      <section className="card">
        <dl className="props">
          {def.columns.map((c) => [
            <dt key={`${c.key}-dt`}>{t(`res.fields.${c.label ?? c.key}`)}</dt>,
            <dd key={`${c.key}-dd`}><ResourceCell col={c} item={item} locale={locale} t={tr} refLabels={refLabels} /></dd>,
          ])}
        </dl>
      </section>

      {children}

      {actions.map((a) => (
        <section className="card" key={a.key} aria-labelledby={`act-${a.key}`}>
          <h2 id={`act-${a.key}`} style={{ marginTop: 0 }}>{t(`res.actions.${a.key}`)}</h2>
          <ActionForm action={runItemAction.bind(null, locale, module, resource, item.id, a.key)} submitLabel={t(`res.actions.${a.key}`)}
            successMessage={tr("action_done")} danger={a.danger} confirm={a.confirm ? tr("confirm") : undefined}>
            {a.fields && a.fields.length > 0 && <ResourceFields fields={a.fields} refs={refs} />}
          </ActionForm>
        </section>
      ))}

      {editable && (
        <details className="panel">
          <summary>{tr("edit")}</summary>
          <ActionForm action={saveResource.bind(null, locale, module, resource, item.id)} submitLabel={t("forms.save")} successMessage={t("forms.saved")}>
            <ResourceFields fields={def.fields.filter((f) => f.type !== "file")} item={item} refs={refs} creating={false} />
          </ActionForm>
        </details>
      )}

      {editable && def.deletable !== false && (
        <section aria-labelledby="delete-title">
          <h2 id="delete-title">{tr("delete_title")}</h2>
          <p className="muted">{tr("delete_intro")}</p>
          <ActionForm action={deleteResource.bind(null, locale, module, resource, item.id)} submitLabel={t("forms.delete")} confirm={tr("delete_confirm")} danger />
        </section>
      )}
    </div>
  );
}
