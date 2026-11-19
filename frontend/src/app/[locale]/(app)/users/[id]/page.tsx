import { getTranslations, setRequestLocale } from "next-intl/server";
import { ActionForm } from "@/components/forms/ActionForm";
import { SelectField, TextField } from "@/components/forms/Fields";
import { forbidden } from "@/components/Forbidden";
import { RoleAssignmentFields } from "@/components/RoleAssignmentFields";
import { StatusBadge } from "@/components/UserStatusBadge";
import { updateUser, updateUserRoles, userCommand } from "@/lib/admin-actions";
import { listRoles, scopeOptions, tryApi } from "@/lib/data";
import { formatDate, formatDateTime } from "@/lib/format";
import { can, getSession } from "@/lib/session";
import type { AdminUser } from "@/lib/types";

export default async function UserPage({
  params,
  searchParams,
}: {
  params: Promise<{ locale: string; id: string }>;
  searchParams: Promise<{ created?: string }>;
}) {
  const { locale, id } = await params;
  const { created } = await searchParams;
  setRequestLocale(locale);
  const session = await getSession(locale);
  if (session.status !== "ok") return null;
  if (!can(session.me, "users.view")) return forbidden(locale);
  const t = await getTranslations();
  const res = await tryApi<{ data: AdminUser }>(`/users/${encodeURIComponent(id)}`, locale);
  if (!res) {
    return <section className="card"><h1>{t("users.not_found")}</h1><a href={`/${locale}/users`}>← {t("users.title")}</a></section>;
  }
  const user = res.data;
  const manage = can(session.me, "users.manage");
  const self = user.id === session.me.user.id;
  const [roles, scopes] = manage ? await Promise.all([listRoles(locale), scopeOptions(locale)]) : [[], { sites: [], departments: [] }];
  const tu = (k: string) => t(`users.${k}`);

  return (
    <div className="stack" style={{ maxWidth: 960 }}>
      <p><a href={`/${locale}/users`}>← {t("users.title")}</a></p>
      <div className="page-head">
        <h1>{user.display_name}</h1>
        <div><StatusBadge user={user} t={tu} /> {user.mfa_enabled && <span className="badge ok">{t("users.mfa_on")}</span>}</div>
      </div>
      {created && <p className="alert success" role="status">{user.status === "invited" ? t("users.created_invited") : t("users.created_attached")}</p>}

      <section className="card">
        <dl className="props">
          <dt>{t("users.email")}</dt><dd>{user.email}</dd>
          <dt>{t("users.language")}</dt><dd>{t(`locales.${user.locale}`)}</dd>
          <dt>{t("users.member_since")}</dt><dd>{formatDate(user.member_since, locale)}</dd>
          <dt>{t("users.last_login")}</dt><dd>{formatDateTime(user.last_login_at, locale)}</dd>
          <dt>{t("users.roles")}</dt><dd>{user.assignments.length ? user.assignments.map((a) => a.role_name_display).join(", ") : "—"}</dd>
        </dl>
      </section>

      {manage && (
        <>
          <section aria-labelledby="actions-title">
            <h2 id="actions-title">{t("users.actions")}</h2>
            {self ? (
              <p className="muted">{t("users.self_note")}</p>
            ) : (
              <div style={{ display: "flex", flexWrap: "wrap", gap: "0.75rem" }}>
                {user.status === "locked" && <ActionForm action={userCommand.bind(null, locale, user.id, "unlock")} submitLabel={t("users.unlock")} />}
                {user.status === "invited" && <ActionForm action={userCommand.bind(null, locale, user.id, "invitation")} submitLabel={t("users.resend_invitation")} successMessage={t("users.invitation_sent")} />}
                {user.mfa_enabled && <ActionForm action={userCommand.bind(null, locale, user.id, "reset-mfa")} submitLabel={t("users.reset_mfa")} confirm={t("users.reset_mfa_confirm")} danger />}
                {user.membership_status === "suspended" ? (
                  <ActionForm action={userCommand.bind(null, locale, user.id, "reactivate")} submitLabel={t("users.reactivate")} />
                ) : (
                  <ActionForm action={userCommand.bind(null, locale, user.id, "suspend")} submitLabel={t("users.suspend")} confirm={t("users.suspend_confirm")} danger />
                )}
              </div>
            )}
          </section>

          <section aria-labelledby="profile-title">
            <h2 id="profile-title">{t("users.profile")}</h2>
            <ActionForm action={updateUser.bind(null, locale, user.id)} submitLabel={t("forms.save")} successMessage={t("forms.saved")} className="card">
              <div className="row2">
                <TextField name="display_name" label={t("users.display_name")} defaultValue={user.display_name} required maxLength={150} />
                <SelectField name="locale" label={t("users.language")} defaultValue={user.locale}
                  options={[{ value: "fr", label: t("locales.fr") }, { value: "en", label: t("locales.en") }]} />
              </div>
            </ActionForm>
          </section>

          {!self && (
            <section aria-labelledby="roles-title">
              <h2 id="roles-title">{t("users.roles")}</h2>
              <ActionForm action={updateUserRoles.bind(null, locale, user.id)} submitLabel={t("users.save_roles")} successMessage={t("forms.saved")} className="card">
                <RoleAssignmentFields roles={roles} current={user.assignments} sites={scopes.sites} departments={scopes.departments} />
              </ActionForm>
            </section>
          )}
        </>
      )}

      {user.recent_logins && user.recent_logins.length > 0 && (
        <section aria-labelledby="logins-title">
          <h2 id="logins-title">{t("users.recent_logins")}</h2>
          <div className="table-wrap">
            <table className="data">
              <thead><tr><th scope="col">{t("users.date")}</th><th scope="col">{t("users.result")}</th><th scope="col">{t("users.ip")}</th></tr></thead>
              <tbody>
                {user.recent_logins.map((l, i) => (
                  <tr key={i}>
                    <td>{formatDateTime(l.occurred_at, locale)}</td>
                    <td>
                      {l.success ? <span className="badge ok">{t("users.login_ok")}</span> : <span className="badge danger">{t.has(`users.login_reason.${l.failure_reason}`) ? t(`users.login_reason.${l.failure_reason}`) : l.failure_reason}</span>}
                      {l.mfa_used && <> <span className="badge">{t("users.mfa_on")}</span></>}
                    </td>
                    <td>{l.ip_address ?? "—"}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </section>
      )}
    </div>
  );
}
