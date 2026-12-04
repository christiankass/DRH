"use client";

import { useTranslations } from "next-intl";
import { ActionForm } from "@/components/forms/ActionForm";
import type { FormState } from "@/lib/types";

/** Émission d'une clé de serveur Edge : affichée une seule fois, l'ancienne cesse de fonctionner. */
export function EdgeKeyForm({ action }: { action: (prev: FormState, form: FormData) => Promise<FormState> }) {
  const t = useTranslations("audit");
  return (
    <ActionForm action={action} submitLabel={t("issue_key")} confirm={t("issue_key_confirm")}
      render={(state) => {
        const key = (state.data as { key?: string } | undefined)?.key;
        if (!state.ok || !key) return null;
        return (
          <div className="alert success" role="status">
            <p style={{ margin: 0 }}>{t("key_once")}</p>
            <p style={{ margin: "0.4rem 0 0" }}><code style={{ wordBreak: "break-all", userSelect: "all" }}>{key}</code></p>
          </div>
        );
      }}>
      <p className="muted">{t("key_help")}</p>
    </ActionForm>
  );
}
