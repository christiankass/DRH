import { getTranslations, setRequestLocale } from "next-intl/server";
import { ActionForm } from "@/components/forms/ActionForm";
import { I18nField } from "@/components/forms/Fields";
import { forbidden } from "@/components/Forbidden";
import { PermissionPicker } from "@/components/PermissionPicker";
import { deleteRole, updateRole } from "@/lib/admin-actions";
import { listPermissions, tryApi } from "@/lib/data";
import { can, getSession } from "@/lib/session";
import type { Role } from "@/lib/types";

export default async function RolePage({ params, searchParams }: { params: Promise<{ locale: string; id: string }>; searchParams: Promise<{ created?: string }> }) {
  const { locale, id } = await params;
  const { created } = await searchParams;
  setRequestLocale(locale);
  const session = await getSession(locale);
  if (session.status !== "ok") return null;
  if (!can(session.me, "users.view") && !can(session.me, "roles.manage")) return forbidden(locale);
  const t = await getTranslations();
  const [res, catalog] = await Promise.all([tryApi<{ data: Role }>(`/roles/${encodeURIComponent(id)}`, locale), listPermissions(locale)]);
  if (!res) return <section className="card"><h1>{t("roles.not_found")}</h1></section>;
  const role = res.data;
  const editable = !role.is_template && can(session.me, "roles.manage");

  return (
    <div className="stack" style={{ maxWidth: 860 }}>
      <p><a href={`/${locale}/roles`}>← {t("roles.title")}</a></p>
      <div className="page-head">
        <h1>{role.name_display}</h1>
        <span className={`badge ${role.is_template ? "" : "ok"}`}>{role.is_template ? t("roles.template") : t("roles.institution")}</span>
      </div>
      {created && <p className="alert success" role="status">{t("roles.created")}</p>}
      <p className="muted"><code>{role.code}</code> · {t("roles.assigned_to", { count: role.assignments_count })}</p>

      {editable ? (
        <>
          <ActionForm action={updateRole.bind(null, locale, role.id)} submitLabel={t("forms.save")} successMessage={t("forms.saved")} className="card">
            <I18nField name="name" label={t("roles.name")} labels={{ fr: t("forms.label_fr"), en: t("forms.label_en") }} required defaultValue={role.name} />
            <h2>{t("roles.permissions")}</h2>
            <PermissionPicker catalog={catalog} selected={role.permissions} />
          </ActionForm>
          <ActionForm action={deleteRole.bind(null, locale, role.id)} submitLabel={t("roles.delete")} confirm={t("roles.delete_confirm")} danger />
        </>
      ) : (
        <>
          {role.is_template && (
            <div className="alert">
              <p style={{ marginTop: 0 }}>{t("roles.template_note")}</p>
              {can(session.me, "roles.manage") && <a className="button secondary" href={`/${locale}/roles/new?copy=${role.id}`}>{t("roles.copy")}</a>}
            </div>
          )}
          <section className="card">
            <h2 style={{ marginTop: 0 }}>{t("roles.permissions")}</h2>
            {role.permissions.length === 0 ? <p className="muted">{t("roles.no_permissions")}</p> : <PermissionPicker catalog={catalog} selected={role.permissions} readOnly />}
          </section>
        </>
      )}
    </div>
  );
}
