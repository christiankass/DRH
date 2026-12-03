import { getTranslations } from "next-intl/server";

/** Liens de pagination conservant les filtres de l'URL. */
export async function Pagination({ meta, query, path }: { meta: { current_page: number; last_page: number; total: number }; query: Record<string, string | undefined>; path: string }) {
  if (meta.last_page <= 1) return null;
  const t = await getTranslations("res");
  const link = (p: number) => `${path}?${new URLSearchParams({ ...Object.fromEntries(Object.entries(query).filter(([, v]) => v)) as Record<string, string>, page: String(p) })}`;
  return (
    <nav className="pagination" aria-label={t("pagination")} style={{ display: "flex", gap: "1rem", alignItems: "center" }}>
      {meta.current_page > 1 && <a href={link(meta.current_page - 1)}>← {t("previous")}</a>}
      <span className="muted">{t("page_of", { page: meta.current_page, pages: meta.last_page })}</span>
      {meta.current_page < meta.last_page && <a href={link(meta.current_page + 1)}>{t("next")} →</a>}
    </nav>
  );
}
