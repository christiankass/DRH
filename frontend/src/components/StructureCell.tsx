import { formatDate, formatNumber } from "@/lib/format";
import type { ColumnDef } from "@/lib/structure";
import type { StructureItem } from "@/lib/types";

/** Cellule de liste d'un référentiel selon le type de colonne. */
export function StructureCell({ col, item, locale, t, refLabels }: {
  col: ColumnDef; item: StructureItem; locale: string; t: (k: string) => string; refLabels: Record<string, string>;
}) {
  const v = item[col.key];
  switch (col.kind) {
    case "i18n":
      return <>{String(item[`${col.key}_display`] ?? "")}</>;
    case "badge":
      return v ? <span className="badge">{t(`options.${col.options}.${v}`)}</span> : <>—</>;
    case "bool":
      return v ? <span className="badge ok">{t("yes")}</span> : <span className="muted">{t("no")}</span>;
    case "number":
      return <>{typeof v === "number" ? formatNumber(v, locale) : "—"}</>;
    case "date":
      return <>{formatDate(v as string | null, locale)}</>;
    case "ref": {
      if (v && typeof v === "object") return <>{String((v as { name_display?: string }).name_display ?? "")}</>;
      return <>{typeof v === "string" ? (refLabels[v] ?? "—") : "—"}</>;
    }
    default:
      return <>{v === null || v === undefined || v === "" ? "—" : String(v)}</>;
  }
}
