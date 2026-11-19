import { getTranslations } from "next-intl/server";
import type { PermissionInfo } from "@/lib/types";

/** Permissions groupées par module du cahier des charges ; lecture seule si readOnly. */
export async function PermissionPicker({ catalog, selected, readOnly }: { catalog: PermissionInfo[]; selected: string[]; readOnly?: boolean }) {
  const t = await getTranslations("roles");
  const modules = [...new Set(catalog.map((p) => p.module))];
  const chosen = new Set(selected);

  return (
    <div className="stack">
      {modules.map((m) => {
        const items = catalog.filter((p) => p.module === m && (!readOnly || chosen.has(p.code)));
        if (items.length === 0) return null;
        return (
          <fieldset key={m}>
            <legend>{m} · {t(`modules.${m}`)}</legend>
            {items.map((p) =>
              readOnly ? (
                <div key={p.code}>
                  {p.name_display} {p.is_sensitive && <span className="badge warn">{t("sensitive")}</span>}
                </div>
              ) : (
                <div key={p.code}>
                  <label className="inline">
                    <input type="checkbox" name="permissions" value={p.code} defaultChecked={chosen.has(p.code)} />
                    <span>{p.name_display} <code className="muted" style={{ fontSize: "0.8rem" }}>{p.code}</code>{" "}
                      {p.is_sensitive && <span className="badge warn">{t("sensitive")}</span>}</span>
                  </label>
                </div>
              ),
            )}
          </fieldset>
        );
      })}
    </div>
  );
}
