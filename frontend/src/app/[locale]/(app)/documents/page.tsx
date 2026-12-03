import { getTranslations, setRequestLocale } from "next-intl/server";
import { DocumentTable, type DocumentRow } from "@/components/DocumentTable";
import { DocumentUploadForm } from "@/components/DocumentUploadForm";
import { forbidden } from "@/components/Forbidden";
import { Pagination } from "@/components/resource/Pagination";
import { api } from "@/lib/api";
import { DOCUMENT_CATEGORIES } from "@/lib/resources/modules/personnel";
import { loadOptions } from "@/lib/resources/options";
import { can, getSession } from "@/lib/session";
import type { Paginated } from "@/lib/types";

export async function generateMetadata({ params }: { params: Promise<{ locale: string }> }) {
  const { locale } = await params;
  return { title: (await getTranslations({ locale, namespace: "nav.items" }))("documents") };
}

/** Bibliothèque documentaire (M16) : recherche, filtres, expirations, dépôt. */
export default async function DocumentsPage({ params, searchParams }: { params: Promise<{ locale: string }>; searchParams: Promise<Record<string, string | undefined>> }) {
  const { locale } = await params;
  const q = await searchParams;
  setRequestLocale(locale);
  const session = await getSession(locale);
  if (session.status !== "ok") return null;
  if (!can(session.me, "documents.view")) return forbidden(locale);
  const t = await getTranslations();
  const filters = { q: q.q, category: q.category, status: q.status, expiring: q.expiring };
  const params2 = new URLSearchParams({ per_page: "50", page: q.page ?? "1" });
  Object.entries(filters).forEach(([k, v]) => v && params2.set(k, v));
  const manage = can(session.me, "documents.manage");
  const [list, types, employees] = await Promise.all([
    api<Paginated<DocumentRow>>(`/documents?${params2}`, { locale }),
    manage ? loadOptions("document-types", locale) : Promise.resolve([]),
    manage ? loadOptions("employees", locale) : Promise.resolve([]),
  ]);

  return (
    <div className="stack">
      <h1>{t("nav.items.documents")}</h1>
      <p className="muted">{t("documents.intro")}</p>
      <form className="toolbar" role="search" method="get">
        <div className="field"><label htmlFor="q">{t("documents.search")}</label><input id="q" name="q" defaultValue={q.q ?? ""} /></div>
        <div className="field">
          <label htmlFor="category">{t("res.fields.category")}</label>
          <select id="category" name="category" defaultValue={q.category ?? ""}>
            <option value="">{t("res.all")}</option>
            {DOCUMENT_CATEGORIES.map((c) => <option key={c} value={c}>{t(`res.options.document_category.${c}`)}</option>)}
          </select>
        </div>
        <div className="field">
          <label htmlFor="status">{t("res.fields.status")}</label>
          <select id="status" name="status" defaultValue={q.status ?? ""}>
            <option value="">{t("documents.status.active")}</option>
            <option value="archived">{t("documents.status.archived")}</option>
            <option value="superseded">{t("documents.status.superseded")}</option>
          </select>
        </div>
        <label className="inline"><input type="checkbox" name="expiring" value="1" defaultChecked={!!q.expiring} /> {t("documents.expiring")}</label>
        <button className="button secondary" type="submit">{t("res.filter")}</button>
      </form>
      {manage && (
        <details className="panel">
          <summary>{t("documents.upload")}</summary>
          <DocumentUploadForm locale={locale} types={types} employees={employees} revalidate={`/${locale}/documents`} />
        </details>
      )}
      <DocumentTable docs={list.data} locale={locale} />
      <p className="muted">{t("res.count")}: {list.meta.total}</p>
      <Pagination meta={list.meta} query={filters} path={`/${locale}/documents`} />
    </div>
  );
}
