"use client";

import { useActionState } from "react";
import { useTranslations } from "next-intl";
import { login, type LoginState } from "@/lib/actions";

export function LoginForm({ locale }: { locale: string }) {
  const t = useTranslations("login");
  const [state, action, pending] = useActionState<LoginState, FormData>(login.bind(null, locale), {});
  const message = state.code === "api_unreachable" ? t("unreachable") : state.message;
  const hasFieldErrors = Object.keys(state.errors ?? {}).length > 0;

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
          aria-invalid={!!state.errors?.email} aria-describedby={state.errors?.email ? "email-error" : undefined} />
        {state.errors?.email && <p id="email-error" className="field-error">{state.errors.email[0]}</p>}
      </div>
      <div className="field">
        <label htmlFor="password">{t("password")}</label>
        <input id="password" name="password" type="password" autoComplete="current-password" required
          aria-invalid={!!state.errors?.password} aria-describedby={state.errors?.password ? "password-error" : undefined} />
        {state.errors?.password && <p id="password-error" className="field-error">{state.errors.password[0]}</p>}
      </div>
      <button className="button" type="submit" disabled={pending} style={{ width: "100%" }}>
        {pending ? t("submitting") : t("submit")}
      </button>
    </form>
  );
}
