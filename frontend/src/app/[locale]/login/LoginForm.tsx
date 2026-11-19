"use client";

import { useActionState } from "react";
import { useTranslations } from "next-intl";
import { authenticate, type LoginState } from "@/lib/actions";

export function LoginForm({ locale }: { locale: string }) {
  const t = useTranslations("login");
  const [state, action, pending] = useActionState<LoginState, FormData>(authenticate.bind(null, locale), {});

  // Étape du code : après un mot de passe correct, tant que l'étape n'a pas expiré.
  if (state.step === "mfa") {
    return (
      <form action={action} noValidate>
        <input type="hidden" name="step" value="mfa" />
        <h2 style={{ marginTop: 0 }}>{t("mfa_title")}</h2>
        <p className="muted">{t("mfa_intro")}</p>
        {state.message && <p className="alert error" role="alert">{state.message}</p>}
        <div className="field">
          <label htmlFor="code">{t("mfa_code")}</label>
          <input id="code" name="code" required autoFocus autoComplete="one-time-code" inputMode="text"
            maxLength={20} aria-describedby="code-help" aria-invalid={!!state.message} />
          <p id="code-help" className="muted" style={{ margin: "0.25rem 0 0", fontSize: "0.9rem" }}>{t("mfa_code_help")}</p>
        </div>
        <button className="button" type="submit" disabled={pending} style={{ width: "100%" }}>
          {pending ? t("submitting") : t("mfa_submit")}
        </button>
        <p style={{ marginTop: "1rem" }}><a href={`/${locale}/login`}>{t("mfa_restart")}</a></p>
      </form>
    );
  }

  const failed = state;
  const message = failed.code === "api_unreachable" ? t("unreachable") : failed.code === "mfa_challenge_expired" && !failed.message ? t("mfa_expired") : failed.message;
  const hasFieldErrors = Object.keys(failed.errors ?? {}).length > 0;

  return (
    <form action={action} noValidate>
      {message && !hasFieldErrors && (
        <p className="alert error" role="alert">
          {message}
        </p>
      )}
      <div className="field">
        <label htmlFor="email">{t("email")}</label>
        <input id="email" name="email" type="email" autoComplete="username" required defaultValue={state.email}
          aria-invalid={!!failed.errors?.email} aria-describedby={failed.errors?.email ? "email-error" : undefined} />
        {failed.errors?.email && <p id="email-error" className="field-error">{failed.errors.email[0]}</p>}
      </div>
      <div className="field">
        <label htmlFor="password">{t("password")}</label>
        <input id="password" name="password" type="password" autoComplete="current-password" required
          aria-invalid={!!failed.errors?.password} aria-describedby={failed.errors?.password ? "password-error" : undefined} />
        {failed.errors?.password && <p id="password-error" className="field-error">{failed.errors.password[0]}</p>}
      </div>
      <button className="button" type="submit" disabled={pending} style={{ width: "100%" }}>
        {pending ? t("submitting") : t("submit")}
      </button>
      <p style={{ marginTop: "1rem" }}><a href={`/${locale}/forgot-password`}>{t("forgot")}</a></p>
    </form>
  );
}
