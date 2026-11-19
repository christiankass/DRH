import { getTranslations, setRequestLocale } from "next-intl/server";
import { ActionForm } from "@/components/forms/ActionForm";
import { TextField } from "@/components/forms/Fields";
import { PublicCard } from "@/components/PublicCard";
import { forgotPassword } from "@/lib/actions";

export async function generateMetadata({ params }: { params: Promise<{ locale: string }> }) {
  const { locale } = await params;
  return { title: (await getTranslations({ locale, namespace: "password" }))("forgot_title") };
}

export default async function ForgotPasswordPage({ params }: { params: Promise<{ locale: string }> }) {
  const { locale } = await params;
  setRequestLocale(locale);
  const t = await getTranslations("password");

  return (
    <PublicCard locale={locale} path="/forgot-password" title={t("forgot_title")} subtitle={t("forgot_intro")}>
      <ActionForm action={forgotPassword.bind(null, locale)} submitLabel={t("forgot_submit")} resetOnSuccess>
        <TextField name="email" type="email" label={t("email")} autoComplete="username" required />
      </ActionForm>
      <p style={{ marginTop: "1rem" }}><a href={`/${locale}/login`}>{t("back_to_login")}</a></p>
    </PublicCard>
  );
}
