import { getTranslations, setRequestLocale } from "next-intl/server";
import { ActionForm } from "@/components/forms/ActionForm";
import { TextField } from "@/components/forms/Fields";
import { MfaManager } from "@/components/MfaManager";
import { changePassword } from "@/lib/actions";
import { api } from "@/lib/api";
import { getSession } from "@/lib/session";

export async function generateMetadata({ params }: { params: Promise<{ locale: string }> }) {
  const { locale } = await params;
  return { title: (await getTranslations({ locale, namespace: "security" }))("title") };
}

export default async function SecurityPage({ params }: { params: Promise<{ locale: string }> }) {
  const { locale } = await params;
  setRequestLocale(locale);
  const session = await getSession(locale);
  if (session.status !== "ok") return null;
  const t = await getTranslations("security");
  const mfa = (await api<{ data: { enabled: boolean; recovery_codes_remaining: number } }>("/me/mfa", { locale })).data;
  const pending = session.me.permissions_pending_mfa ?? [];

  return (
    <div className="stack" style={{ maxWidth: 720 }}>
      <p><a href={`/${locale}/me`}>← {t("back")}</a></p>
      <h1>{t("title")}</h1>

      <section className="card" aria-labelledby="mfa-title">
        <h2 id="mfa-title" style={{ marginTop: 0 }}>{t("mfa_title")}</h2>
        {pending.length > 0 && !mfa.enabled && (
          <p className="alert warning" role="status">{t("mfa_required_notice", { count: pending.length })}</p>
        )}
        <MfaManager locale={locale} enabled={mfa.enabled} remaining={mfa.recovery_codes_remaining} />
      </section>

      <section className="card" aria-labelledby="pwd-title">
        <h2 id="pwd-title" style={{ marginTop: 0 }}>{t("password_title")}</h2>
        <p className="muted">{t("password_intro")}</p>
        <ActionForm action={changePassword.bind(null, locale)} submitLabel={t("password_submit")} resetOnSuccess>
          <input type="text" name="username" value={session.me.user.email} autoComplete="username" readOnly hidden />
          <TextField name="current_password" type="password" label={t("current_password")} autoComplete="current-password" required />
          <TextField name="password" type="password" label={t("new_password")} autoComplete="new-password" required help={t("rules")} />
          <TextField name="password_confirmation" type="password" label={t("confirm_password")} autoComplete="new-password" required />
        </ActionForm>
      </section>
    </div>
  );
}
