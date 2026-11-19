import { getTranslations, setRequestLocale } from "next-intl/server";
import { forbidden } from "@/components/Forbidden";
import { listRoles } from "@/lib/data";
import { can, getSession } from "@/lib/session";

export async function generateMetadata({ params }: { params: Promise<{ locale: string }> }) {
  const { locale } = await params;
  return { title: (await getTranslations({ locale, namespace: "roles" }))("title") };
}

export default async function RolesPage({ params, searchParams }: { params: Promise<{ locale: string }>; searchParams: Promise<{ deleted?: string }> }) {
  const { locale } = await params;
  const { deleted } = await searchParams;
  setRequestLocale(locale);
  const session = await getSession(locale);
  if (session.status !== "ok") return null;
  if (!can(session.me, "users.view") && !can(session.me, "roles.manage")) return forbidden(locale);
  const t = await getTranslations("roles");
  const roles = await listRoles(locale);

  return (
    <>
      <div className="page-head">
        <h1>{t("title")}</h1>
        {can(session.me, "roles.manage") && <a className="button" href={`/${locale}/roles/new`}>{t("new")}</a>}
      </div>
      <p className="muted">{t("intro")}</p>
      {deleted && <p className="alert success" role="status">{t("deleted")}</p>}
      <div className="table-wrap">
        <table className="data">
          <thead>
            <tr>
              <th scope="col">{t("name")}</th>
              <th scope="col">{t("kind")}</th>
              <th scope="col" className="num">{t("permissions")}</th>
              <th scope="col" className="num">{t("sensitive_count")}</th>
              <th scope="col" className="num">{t("users_count")}</th>
            </tr>
          </thead>
          <tbody>
            {roles.map((r) => (
              <tr key={r.id}>
                <td><a href={`/${locale}/roles/${r.id}`}><strong>{r.name_display}</strong></a><div className="muted"><code>{r.code}</code></div></td>
                <td>{r.is_template ? <span className="badge">{t("template")}</span> : <span className="badge ok">{t("institution")}</span>}</td>
                <td className="num">{r.permissions.length}</td>
                <td className="num">{r.sensitive_permissions.length}</td>
                <td className="num">{r.assignments_count}</td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
    </>
  );
}
