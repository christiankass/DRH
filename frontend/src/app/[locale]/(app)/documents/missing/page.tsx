import { getTranslations, setRequestLocale } from "next-intl/server";
import { forbidden } from "@/components/Forbidden";
import { api } from "@/lib/api";
import { can, getSession } from "@/lib/session";

type Row = { employee: { id: string; employee_number: string; full_name: string }; document_type: { id: string; code: string; name_display: string } };

/** Pièces obligatoires manquantes ou expirées (alertes M16). */
export default async function MissingDocumentsPage({ params }: { params: Promise<{ locale: string }> }) {
  const { locale } = await params;
  setRequestLocale(locale);
  const session = await getSession(locale);
  if (session.status !== "ok") return null;
  if (!can(session.me, "documents.view")) return forbidden(locale);
  const t = await getTranslations();
  const { data } = await api<{ data: Row[] }>("/documents/missing", { locale });

  return (
    <div className="stack">
      <h1>{t("res.tabs.documents.missing")}</h1>
      <p className="muted">{t("documents.missing_intro")}</p>
      {data.length === 0 ? <p className="card">{t("documents.none_missing")}</p> : (
        <div className="table-wrap">
          <table className="data">
            <thead><tr><th scope="col">{t("documents.employee")}</th><th scope="col">{t("documents.type")}</th></tr></thead>
            <tbody>
              {data.map((r) => (
                <tr key={`${r.employee.id}-${r.document_type.id}`}>
                  <td><a href={`/${locale}/employees/${r.employee.id}#documents`}>{r.employee.full_name}</a> <span className="muted">({r.employee.employee_number})</span></td>
                  <td>{r.document_type.name_display}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
      <p className="muted">{t("res.count")}: {data.length}</p>
    </div>
  );
}
