import { getTranslations } from "next-intl/server";
import { formatBytes, formatDate } from "@/lib/format";

export type DocumentRow = {
  id: string; title: string; version: number; status: string; confidentiality: string; mime_type: string; size_bytes: number;
  original_filename: string | null; issued_on: string | null; expires_on: string | null; is_expired: boolean; expires_soon: boolean;
  is_visible_to_employee: boolean; created_at: string | null;
  document_type: { id: string; code: string; name_display: string; category: string } | null;
  employee: { id: string; employee_number: string; full_name: string } | null;
};

/** Tableau de documents avec lien de téléchargement (proxy Next.js : le jeton reste côté serveur). */
export async function DocumentTable({ docs, locale, self = false, showEmployee = true }: { docs: DocumentRow[]; locale: string; self?: boolean; showEmployee?: boolean }) {
  const t = await getTranslations("documents");
  if (docs.length === 0) return <p className="card muted">{t("empty")}</p>;
  return (
    <div className="table-wrap">
      <table className="data">
        <thead>
          <tr>
            <th scope="col">{t("title_col")}</th>
            <th scope="col">{t("type")}</th>
            {showEmployee && <th scope="col">{t("employee")}</th>}
            <th scope="col">{t("version")}</th>
            <th scope="col">{t("expires_on")}</th>
            <th scope="col">{t("size")}</th>
            <th scope="col"><span className="sr-only">{t("download")}</span></th>
          </tr>
        </thead>
        <tbody>
          {docs.map((d) => (
            <tr key={d.id}>
              <td>{self ? d.title : <a href={`/${locale}/documents/file/${d.id}`}>{d.title}</a>}{d.confidentiality !== "internal" && d.confidentiality !== "public" && <> <span className="badge warn">{t(`confidentiality.${d.confidentiality}`)}</span></>}</td>
              <td>{d.document_type?.name_display ?? "—"}</td>
              {showEmployee && <td>{d.employee ? <a href={`/${locale}/employees/${d.employee.id}`}>{d.employee.full_name}</a> : "—"}</td>}
              <td className="num">v{d.version}</td>
              <td>{d.expires_on ? <span className={d.is_expired ? "badge danger" : d.expires_soon ? "badge warn" : undefined}>{formatDate(d.expires_on, locale)}</span> : "—"}</td>
              <td className="num">{formatBytes(d.size_bytes, locale)}</td>
              <td><a href={`/api/files/${self ? "mine/" : ""}${d.id}?locale=${locale}`} download>{t("download")}</a></td>
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
}
