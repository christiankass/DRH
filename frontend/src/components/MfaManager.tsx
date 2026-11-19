"use client";

import { useState } from "react";
import { useRouter } from "next/navigation";
import { useTranslations } from "next-intl";
import { ActionForm } from "@/components/forms/ActionForm";
import { TextField } from "@/components/forms/Fields";
import { confirmMfa, disableMfa, regenerateRecoveryCodes, startMfaSetup } from "@/lib/security-actions";
import type { FormState } from "@/lib/types";

/** Codes de secours : affichés une seule fois, à imprimer ou à copier. */
function RecoveryCodes({ codes }: { codes: string[] }) {
  const t = useTranslations("security");
  return (
    <section className="alert warning" aria-labelledby="codes-title">
      <h3 id="codes-title" style={{ marginTop: 0 }}>{t("codes_title")}</h3>
      <p>{t("codes_intro")}</p>
      <div className="codes">{codes.map((c) => <span key={c}>{c}</span>)}</div>
      <p style={{ marginBottom: 0 }}>
        <button type="button" className="button secondary small" onClick={() => navigator.clipboard?.writeText(codes.join("\n"))}>
          {t("codes_copy")}
        </button>{" "}
        <button type="button" className="button secondary small" onClick={() => window.print()}>{t("codes_print")}</button>
      </p>
    </section>
  );
}

export function MfaManager({ locale, enabled, remaining }: { locale: string; enabled: boolean; remaining: number }) {
  const t = useTranslations("security");
  const [setup, setSetup] = useState<{ secret: string; svg: string } | null>(null);
  const [codes, setCodes] = useState<string[] | null>(null);
  const [isEnabled, setEnabled] = useState(enabled);
  // Rafraîchit les composants serveur (bandeau, permissions actives) sans perdre l'état local.
  const router = useRouter();

  if (codes && isEnabled) {
    return (
      <>
        <p className="alert success" role="status">{t("enabled_now")}</p>
        <RecoveryCodes codes={codes} />
        <a className="button" href={`/${locale}/me/security`}>{t("done")}</a>
      </>
    );
  }

  if (!isEnabled) {
    if (!setup) {
      return (
        <>
          <p>{t("disabled_intro")}</p>
          <ActionForm
            submitLabel={t("enable")}
            action={async () => {
              const state = await startMfaSetup(locale);
              if (state.ok && state.data) setSetup(state.data as { secret: string; svg: string });
              return state.ok ? {} : state;
            }}
          />
        </>
      );
    }
    return (
      <>
        <ol>
          <li>{t("step_install")}</li>
          <li>
            {t("step_scan")}
            {/* SVG produit côté serveur par la bibliothèque qrcode à partir de notre propre URI. */}
            <div className="qr" role="img" aria-label={t("qr_label")} dangerouslySetInnerHTML={{ __html: setup.svg }} />
            <p className="muted">{t("manual_key")}</p>
            <code className="secret">{setup.secret.match(/.{1,4}/g)?.join(" ")}</code>
          </li>
          <li>{t("step_confirm")}</li>
        </ol>
        <ActionForm
          submitLabel={t("confirm")}
          action={async (prev: FormState, form: FormData) => {
            const state = await confirmMfa(locale, prev, form);
            if (state.ok && state.data) {
              setCodes(state.data.recovery_codes as string[]);
              setEnabled(true);
              router.refresh();
            }
            return state;
          }}
        >
          <TextField name="code" label={t("code")} inputMode="numeric" autoComplete="one-time-code" maxLength={7} required />
        </ActionForm>
      </>
    );
  }

  return (
    <>
      <p><span className="badge ok">{t("status_enabled")}</span> {t("codes_remaining", { count: remaining })}</p>
      {codes && <RecoveryCodes codes={codes} />}
      <details className="panel">
        <summary>{t("regenerate")}</summary>
        <p className="muted">{t("regenerate_intro")}</p>
        <ActionForm
          submitLabel={t("regenerate")}
          action={async (prev: FormState, form: FormData) => {
            const state = await regenerateRecoveryCodes(locale, prev, form);
            if (state.ok && state.data) setCodes(state.data.recovery_codes as string[]);
            return state.ok ? { ok: true, message: t("regenerated") } : state;
          }}
        >
          <TextField name="password" type="password" label={t("password")} autoComplete="current-password" required />
        </ActionForm>
      </details>
      <details className="panel">
        <summary>{t("disable")}</summary>
        <p className="muted">{t("disable_intro")}</p>
        <ActionForm
          danger
          submitLabel={t("disable")}
          action={async (prev: FormState, form: FormData) => {
            const state = await disableMfa(locale, prev, form);
            if (state.ok) {
              setEnabled(false);
              setSetup(null);
              setCodes(null);
              router.refresh();
            }
            return state;
          }}
        >
          <TextField name="password" type="password" label={t("password")} autoComplete="current-password" required id="disable-password" />
          <TextField name="code" label={t("code_or_recovery")} autoComplete="one-time-code" maxLength={20} required id="disable-code" />
        </ActionForm>
      </details>
    </>
  );
}
