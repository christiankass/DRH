import { getTranslations, setRequestLocale } from "next-intl/server";
import { ActionForm } from "@/components/forms/ActionForm";
import { I18nField, SelectField, TextField } from "@/components/forms/Fields";
import { forbidden } from "@/components/Forbidden";
import { PermissionPicker } from "@/components/PermissionPicker";
import { createRole } from "@/lib/admin-actions";
import { listPermissions, listRoles } from "@/lib/data";
import { can, getSession } from "@/lib/session";

export default async function NewRolePage({ params, searchParams }: { params: Promise<{ locale: string }>; searchParams: Promise<{ copy?: string }> }) {
  const { locale } = await params;
  const { copy } = await searchParams;
  setRequestLocale(locale);
  const session = await getSession(locale);
  if (session.status !== "ok") return null;
  if (!can(session.me, "roles.manage")) return forbidden(locale);
  const t = await getTranslations();
  const [roles, catalog] = await Promise.all([listRoles(locale), listPermissions(locale)]);
  const source = roles.find((r) => r.id === copy);

  return (
    <div style={{ maxWidth: 860 }}>
      <p><a href={`/${locale}/roles`}>← {t("roles.title")}</a></p>
      <h1>{source ? t("roles.copy_title", { role: source.name_display }) : t("roles.new")}</h1>
      <ActionForm action={createRole.bind(null, locale)} submitLabel={t("roles.create")} className="card">
        <TextField name="code" label={t("roles.code")} required help={t("roles.code_help")} pattern="[a-z0-9_.\-]+" maxLength={60}
          defaultValue={source ? `${source.code}_${session.me.organization?.code.toLowerCase() ?? "org"}` : undefined} />
        <I18nField name="name" label={t("roles.name")} labels={{ fr: t("forms.label_fr"), en: t("forms.label_en") }} required
          defaultValue={source?.name} />
        {source ? (
          <>
            <input type="hidden" name="copy_from" value={source.id} />
            <p className="muted">{t("roles.copy_intro", { count: source.permissions.length })}</p>
          </>
        ) : (
          <>
            <SelectField name="copy_from" label={t("roles.copy_from")} emptyLabel={t("roles.copy_none")} help={t("roles.copy_from_help")}
              options={roles.map((r) => ({ value: r.id, label: r.name_display }))} />
            <h2>{t("roles.permissions")}</h2>
            <PermissionPicker catalog={catalog} selected={[]} />
          </>
        )}
      </ActionForm>
    </div>
  );
}
