import { formatDate, formatDateTime, formatMoney, formatNumber } from "@/lib/format";
import type { ColumnDef, Item } from "@/lib/resources/types";

/** Cellule de liste selon le type de colonne. */
export function ResourceCell({ col, item, locale, t, refLabels }: {
  col: ColumnDef; item: Item; locale: string; t: (k: string) => string; refLabels: Record<string, string>;
}) {
  const v = item[col.key];
  switch (col.kind) {
    case "i18n":
      return <>{String(item[`${col.key}_display`] ?? "—")}</>;
    case "badge":
      return v ? <span className={`badge status-${String(v)}`}>{t(`options.${col.options}.${v}`)}</span> : <>—</>;
    case "bool":
      return v ? <span className="badge ok">{t("yes")}</span> : <span className="muted">{t("no")}</span>;
    case "number":
      return <>{v === null || v === undefined || v === "" ? "—" : formatNumber(Number(v), locale)}</>;
    case "money":
      return <>{v === null || v === undefined || v === "" ? "—" : formatMoney(Number(v), String(item.currency ?? ""), locale)}</>;
    case "date":
      return <>{formatDate(v as string | null, locale)}</>;
    case "datetime":
      return <>{formatDateTime(v as string | null, locale)}</>;
    case "employee": {
      const e = v as { employee_number?: string; full_name?: string } | null;
      return <>{e ? `${e.full_name ?? ""} (${e.employee_number ?? ""})` : "—"}</>;
    }
    case "ref": {
      if (v && typeof v === "object") {
        const o = v as { name_display?: string; title_display?: string; code?: string; full_name?: string };
        return <>{String(o.name_display ?? o.title_display ?? o.full_name ?? o.code ?? "")}</>;
      }
      return <>{typeof v === "string" ? (refLabels[v] ?? "—") : "—"}</>;
    }
    default:
      return <>{v === null || v === undefined || v === "" ? "—" : String(v)}</>;
  }
}
