import { getTranslations, setRequestLocale } from "next-intl/server";
import { DocumentTable, type DocumentRow } from "@/components/DocumentTable";
import { CareerSection } from "@/components/CareerSection";
import { EmployeeIdentity } from "@/components/EmployeeIdentity";
import { api } from "@/lib/api";
import type { EmployeeDetail } from "@/lib/employees";
import { formatDate } from "@/lib/format";
import { getSession } from "@/lib/session";

export async function generateMetadata({ params }: { params: Promise<{ locale: string }> }) {
  const { locale } = await params;
  return { title: (await getTranslations({ locale, namespace: "nav.items" }))("my_file") };
}

/** Portail agent (§4) : mon dossier, mon historique, mes documents autorisés. */
export default async function MyFilePage({ params }: { params: Promise<{ locale: string }> }) {
  const { locale } = await params;
  setRequestLocale(locale);
  const session = await getSession(locale);
  if (session.status !== "ok") return null;
  const t = await getTranslations();
  const [mine, docs] = await Promise.all([
    api<{ data: EmployeeDetail | null }>("/me/employee", { locale }),
    api<{ data: DocumentRow[] }>("/me/documents", { locale }),
  ]);
  const e = mine.data;

  return (
    <div className="stack" style={{ maxWidth: 1100 }}>
      <h1>{t("nav.items.my_file")}</h1>
      {!e ? <p className="card muted">{t("employees.no_file")}</p> : (
        <>
          <EmployeeIdentity e={e} locale={locale} />
          <section>
            <h2>{t("employees.section.history")}</h2>
            <ul className="card">
              {e.status_history.map((h) => (
                <li key={h.id}>{t(`employees.status.${h.lifecycle_status}`)} — {formatDate(h.start_date, locale)}{h.end_date ? ` → ${formatDate(h.end_date, locale)}` : ""}</li>
              ))}
            </ul>
          </section>
          <CareerSection employeeId={e.id} locale={locale} self />
          <section>
            <h2>{t("employees.section.documents")}</h2>
            <DocumentTable docs={docs.data} locale={locale} self showEmployee={false} />
          </section>
        </>
      )}
    </div>
  );
}
