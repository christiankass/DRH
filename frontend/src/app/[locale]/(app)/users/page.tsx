import { getTranslations, setRequestLocale } from "next-intl/server";
import { forbidden } from "@/components/Forbidden";
import { StatusBadge } from "@/components/UserStatusBadge";
import { api } from "@/lib/api";
import { formatDateTime } from "@/lib/format";
import { can, getSession } from "@/lib/session";
import type { AdminUser, Paginated } from "@/lib/types";

export async function generateMetadata({ params }: { params: Promise<{ locale: string }> }) {
  const { locale } = await params;
  return { title: (await getTranslations({ locale, namespace: "users" }))("title") };
}

const STATUSES = ["active", "invited", "locked", "suspended", "disabled"] as const;

export default async function UsersPage({
  params,
  searchParams,
}: {
  params: Promise<{ locale: string }>;
  searchParams: Promise<{ q?: string; status?: string; page?: string }>;
}) {
  const { locale } = await params;
  const { q = "", status = "", page = "1" } = await searchParams;
  setRequestLocale(locale);
  const session = await getSession(locale);
  if (session.status !== "ok") return null;
  if (!can(session.me, "users.view")) return forbidden(locale);
  const t = await getTranslations("users");

  const query = new URLSearchParams({ per_page: "25", page, ...(q ? { q } : {}), ...(status ? { status } : {}) });
  const list = await api<Paginated<AdminUser>>(`/users?${query}`, { locale });
  const pageLink = (p: number) => `/${locale}/users?${new URLSearchParams({ ...(q ? { q } : {}), ...(status ? { status } : {}), page: String(p) })}`;

  return (
    <>
      <div className="page-head">
        <h1>{t("title")}</h1>
        <div style={{ display: "flex", gap: "0.5rem" }}>
          <a className="button secondary" href={`/${locale}/roles`}>{t("manage_roles")}</a>
          {can(session.me, "users.manage") && <a className="button" href={`/${locale}/users/new`}>{t("invite")}</a>}
        </div>
      </div>

      <form className="toolbar" role="search" method="get">
        <div className="field">
          <label htmlFor="q">{t("search")}</label>
          <input id="q" name="q" defaultValue={q} placeholder={t("search_placeholder")} />
        </div>
        <div className="field">
          <label htmlFor="status">{t("status_filter")}</label>
          <select id="status" name="status" defaultValue={status}>
            <option value="">{t("all_statuses")}</option>
            {STATUSES.map((s) => <option key={s} value={s}>{t(`status.${s}`)}</option>)}
          </select>
        </div>
        <button className="button secondary" type="submit">{t("filter")}</button>
      </form>

      <p className="muted" aria-live="polite">{t("count", { count: list.meta.total })}</p>
      {list.data.length === 0 ? (
        <p className="card">{t("empty")}</p>
      ) : (
        <div className="table-wrap">
          <table className="data">
            <caption style={{ position: "absolute", left: -9999 }}>{t("title")}</caption>
            <thead>
              <tr>
                <th scope="col">{t("name")}</th>
                <th scope="col">{t("roles")}</th>
                <th scope="col">{t("status_filter")}</th>
                <th scope="col">{t("mfa")}</th>
                <th scope="col">{t("last_login")}</th>
              </tr>
            </thead>
            <tbody>
              {list.data.map((u) => (
                <tr key={u.id}>
                  <td>
                    <a href={`/${locale}/users/${u.id}`}><strong>{u.display_name}</strong></a>
                    <div className="muted">{u.email}</div>
                  </td>
                  <td>{u.assignments.length === 0 ? <span className="muted">—</span> : u.assignments.map((a) => a.role_name_display).join(", ")}</td>
                  <td><StatusBadge user={u} t={t} /></td>
                  <td>{u.mfa_enabled ? <span className="badge ok">{t("mfa_on")}</span> : <span className="muted">{t("mfa_off")}</span>}</td>
                  <td>{formatDateTime(u.last_login_at, locale)}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
      {list.meta.last_page > 1 && (
        <nav aria-label={t("pagination")} style={{ display: "flex", gap: "1rem", marginTop: "1rem" }}>
          {list.meta.current_page > 1 && <a href={pageLink(list.meta.current_page - 1)}>← {t("previous")}</a>}
          <span className="muted">{t("page_of", { page: list.meta.current_page, total: list.meta.last_page })}</span>
          {list.meta.current_page < list.meta.last_page && <a href={pageLink(list.meta.current_page + 1)}>{t("next")} →</a>}
        </nav>
      )}
    </>
  );
}
