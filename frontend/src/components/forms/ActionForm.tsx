"use client";

import { startTransition, useActionState, useEffect, useRef } from "react";
import { useTranslations } from "next-intl";
import type { FormState } from "@/lib/types";

type Props = {
  action: (prev: FormState, form: FormData) => Promise<FormState>;
  submitLabel: string;
  children?: React.ReactNode;
  /** Message affiché après un succès (sinon celui renvoyé par l'API). */
  successMessage?: string;
  /** Bouton de type « danger » (suppression, suspension...). */
  danger?: boolean;
  /** Demande de confirmation avant l'envoi (texte de la question). */
  confirm?: string;
  className?: string;
  /** Vider le formulaire après un succès (création). */
  resetOnSuccess?: boolean;
  /** Rendu complémentaire à partir de l'état (ex. codes de secours). */
  render?: (state: FormState) => React.ReactNode;
};

/**
 * Formulaire relié à une action serveur. Les valeurs saisies sont conservées en cas d'erreur
 * (pas de réinitialisation automatique), les erreurs de l'API sont annoncées aux lecteurs
 * d'écran et rattachées aux champs par leur nom.
 */
export function ActionForm({ action, submitLabel, children, successMessage, danger, confirm, className, resetOnSuccess, render }: Props) {
  const t = useTranslations("forms");
  const [state, dispatch, pending] = useActionState(action, {});
  const ref = useRef<HTMLFormElement>(null);

  useEffect(() => {
    const form = ref.current;
    if (!form) return;
    // Marque les champs en erreur (aria-invalid) d'après les noms renvoyés par l'API.
    form.querySelectorAll("[aria-invalid]").forEach((el) => el.removeAttribute("aria-invalid"));
    for (const name of Object.keys(state.errors ?? {})) {
      form.querySelectorAll(`[name="${CSS.escape(name)}"], [name="${CSS.escape(name)}.fr"], [name="${CSS.escape(name)}.en"]`)
        .forEach((el) => el.setAttribute("aria-invalid", "true"));
    }
    if (state.ok && resetOnSuccess) form.reset();
  }, [state, resetOnSuccess]);

  const errors = Object.entries(state.errors ?? {});

  return (
    <form
      ref={ref}
      className={className}
      noValidate
      onSubmit={(e) => {
        e.preventDefault();
        if (confirm && !window.confirm(confirm)) return;
        const data = new FormData(e.currentTarget);
        startTransition(() => dispatch(data));
      }}
    >
      <div aria-live="polite">
        {state.ok === false && (
          <div className="alert error" role="alert">
            <p style={{ margin: 0 }}>{state.code === "api_unreachable" ? t("unreachable") : state.message}</p>
            {errors.length > 0 && (
              <ul style={{ margin: "0.4rem 0 0" }}>
                {errors.map(([field, messages]) => (
                  <li key={field}>{messages[0]}</li>
                ))}
              </ul>
            )}
          </div>
        )}
        {state.ok && (successMessage || state.message) && <p className="alert success" role="status">{successMessage ?? state.message}</p>}
      </div>
      {children}
      {render?.(state)}
      <button className={`button${danger ? " danger" : ""}`} type="submit" disabled={pending}>
        {pending ? t("saving") : submitLabel}
      </button>
    </form>
  );
}
