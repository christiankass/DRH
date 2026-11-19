import { getTranslations, setRequestLocale } from "next-intl/server";
import { ActionForm } from "@/components/forms/ActionForm";
import { TextField } from "@/components/forms/Fields";
import { PublicCard } from "@/components/PublicCard";
import { resetPassword } from "@/lib/actions";
import { api } from "@/lib/api";

export async function generateMetadata({ params }: { params: Promise<{ locale: string }> }) {
  const { locale } = await params;
  return { title: (await getTranslations({ locale, namespace: "password" }))("reset_title") };
}

/** Lien reçu par e-mail : mot de passe oublié ou invitation (premier mot de passe). */
export default async function ResetPasswordPage({
  params,
  searchParams,
}: {
  params: Promise<{ locale: string }>;
  searchParams: Promise<{ token?: string; email?: string }>;
}) {
  const { locale } = await params;
  const { token = "", email = "" } = await searchParams;
  setRequestLocale(locale);
  const t = await getTranslations("password");

  let check: { valid: boolean; purpose: "password_reset" | "invitation" | null } = { valid: false, purpose: null };
  if (token && email) {
    try {
      check = (await api<{ data: typeof check }>("/auth/password/check", {
        method: "POST", locale, token: null, withOrganization: false, body: { token, email },
      })).data;
    } catch {
      check = { valid: false, purpose: null };
    }
  }
  const path = `/reset-password?${new URLSearchParams({ token, email }).toString()}`;
  const invitation = check.purpose === "invitation";

  if (!check.valid) {
    return (
      <PublicCard locale={locale} path={path} title={t("reset_title")}>
        <p className="alert error" role="alert">{t("invalid_link")}</p>
        <a className="button" href={`/${locale}/forgot-password`}>{t("new_request")}</a>
      </PublicCard>
    );
  }

  return (
    <PublicCard locale={locale} path={path} title={invitation ? t("invitation_title") : t("reset_title")}
      subtitle={invitation ? t("invitation_intro") : t("reset_intro")}>
      <ActionForm action={resetPassword.bind(null, locale)} submitLabel={invitation ? t("invitation_submit") : t("reset_submit")}>
        <input type="hidden" name="token" value={token} />
        <input type="hidden" name="email" value={email} />
        <input type="text" name="username" value={email} autoComplete="username" readOnly hidden />
        <p><strong>{email}</strong></p>
        <TextField name="password" type="password" label={t("new_password")} autoComplete="new-password" required help={t("rules")} />
        <TextField name="password_confirmation" type="password" label={t("confirm_password")} autoComplete="new-password" required />
      </ActionForm>
    </PublicCard>
  );
}
