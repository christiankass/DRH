"use client";

import { useTranslations } from "next-intl";
import { ActionForm } from "@/components/forms/ActionForm";
import type { FormState } from "@/lib/types";

type Result = { imported: number; duplicates: number; errors: { line: number; message: string }[]; processing?: { unmatched: number } };

/** Import d'un fichier de pointages (CSV) avec le compte rendu ligne par ligne. */
export function AttendanceImportForm({ action }: { action: (prev: FormState, form: FormData) => Promise<FormState> }) {
  const t = useTranslations("attendance");
  return (
    <ActionForm action={action} submitLabel={t("import_submit")} resetOnSuccess
      render={(state) => {
        const r = state.data as Result | undefined;
        if (!state.ok || !r) return null;
        return (
          <div className="alert success" role="status">
            <p style={{ margin: 0 }}>{t("import_result", { imported: r.imported, duplicates: r.duplicates, unmatched: r.processing?.unmatched ?? 0 })}</p>
            {r.errors.length > 0 && (
              <ul style={{ margin: "0.4rem 0 0" }}>
                {r.errors.slice(0, 20).map((e) => <li key={e.line}>{t("import_line", { line: e.line })} : {e.message}</li>)}
              </ul>
            )}
          </div>
        );
      }}>
      <div className="field">
        <label htmlFor="att-file">{t("import_file")} <span aria-hidden="true">*</span></label>
        <input id="att-file" name="file" type="file" accept=".csv,text/csv,text/plain" required />
        <p className="muted" style={{ margin: "0.25rem 0 0", fontSize: "0.9rem" }}>{t("import_help")}</p>
      </div>
    </ActionForm>
  );
}
