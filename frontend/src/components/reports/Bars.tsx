import { formatNumber } from "@/lib/format";

export type BarRow = { label: string; value: number; note?: string };

/**
 * Barres horizontales accessibles : chaque ligne donne la valeur en texte, la barre n'est
 * qu'un repère visuel (aria-hidden). Pas de bibliothèque graphique.
 */
export function Bars({ rows, locale, caption, unit }: { rows: BarRow[]; locale: string; caption: string; unit?: string }) {
  const max = Math.max(1, ...rows.map((r) => r.value));
  return (
    <table className="data bars">
      <caption style={{ textAlign: "left", fontWeight: 600 }}>{caption}</caption>
      <tbody>{rows.map((r, i) => (
        <tr key={`${r.label}-${i}`}>
          <th scope="row" style={{ fontWeight: "normal", width: "35%" }}>{r.label}</th>
          <td style={{ width: "45%" }}>
            <div aria-hidden="true" style={{ background: "var(--primary)", height: "0.8rem", borderRadius: 3, width: `${(100 * r.value) / max}%`, minWidth: r.value > 0 ? 2 : 0 }} />
          </td>
          <td style={{ textAlign: "right", whiteSpace: "nowrap" }}>{formatNumber(r.value, locale)}{unit ?? ""}{r.note ? <span className="muted"> · {r.note}</span> : null}</td>
        </tr>
      ))}</tbody>
    </table>
  );
}
