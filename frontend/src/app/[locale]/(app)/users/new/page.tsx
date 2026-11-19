import { getTranslations, setRequestLocale } from "next-intl/server";
import { ActionForm } from "@/components/forms/ActionForm";
import { SelectField, TextField } from "@/components/forms/Fields";
import { forbidden } from "@/components/Forbidden";
import { RoleAssignmentFields } from "@/components/RoleAssignmentFields";
import { inviteUser } from "@/lib/admin-actions";
import { listRoles, scopeOptions } from "@/lib/data";
import { can, getSession } from "@/lib/session";

export async function generateMetadata({ params }: { params: Promise<{ locale: string }> }) {
  const { locale } = await params;
  return { title: (await getTranslations({ locale, namespace: "users" }))("invite_title") };
}

export default async function NewUserPage({ params }: { params: Promise<{ locale: string }> }) {
  const { locale } = await params;
  setRequestLocale(locale);
  const session = await getSession(locale);
  if (session.status !== "ok") return null;
  if (!can(session.me, "users.manage")) return forbidden(locale);
  const t = await getTranslations();
  const [roles, scopes] = await Promise.all([listRoles(locale), scopeOptions(locale)]);

  return (
    <div style={{ maxWidth: 860 }}>
      <p><a href={`/${locale}/users`}>← {t("users.title")}</a></p>
      <h1>{t("users.invite_title")}</h1>
      <p className="muted">{t("users.invite_intro")}</p>
      <ActionForm action={inviteUser.bind(null, locale)} submitLabel={t("users.invite_submit")} className="card">
        <div className="row2">
          <TextField name="email" type="email" label={t("users.email")} required autoComplete="off" />
          <TextField name="display_name" label={t("users.display_name")} required maxLength={150} />
        </div>
        <SelectField name="locale" label={t("users.language")} defaultValue={locale} help={t("users.language_help")}
          options={[{ value: "fr", label: t("locales.fr") }, { value: "en", label: t("locales.en") }]} />
        <RoleAssignmentFields roles={roles} sites={scopes.sites} departments={scopes.departments} />
      </ActionForm>
    </div>
  );
}
