import { getTranslations, setRequestLocale } from "next-intl/server";
import { DocumentTable, type DocumentRow } from "@/components/DocumentTable";
import { CareerSection } from "@/components/CareerSection";
import { EmployeeIdentity } from "@/components/EmployeeIdentity";
import { NoFileNotice } from "@/components/NoFileNotice";
import { api, isNoEmployeeFile } from "@/lib/api";
import type { EmployeeDetail } from "@/lib/employees";
import { formatDate } from "@/lib/format";
import { getSession } from "@/lib/session";

export async function generateMetadata({ params }: { params: Promise<{ locale: string }> }) {
  const { locale } = await params;
  return { title: (await getTranslations({ locale, namespace: "nav.items" }))("my_file") };
}

/** Portail agent (§4) : mon dossier, mon historique, mes documents autorisés. */
type MyTraining = { id: string; title: string | null; provider: string | null; start_date: string | null; end_date: string | null; status: string };

export default async function MyFilePage({ params }: { params: Promise<{ locale: string }> }) {
  const { locale } = await params;
  setRequestLocale(locale);
  const session = await getSession(locale);
  if (session.status !== "ok") return null;
  const t = await getTranslations();
  const none = (err: unknown): { data: null } => {
    if (isNoEmployeeFile(err)) return { data: null };
    throw err;
  };
  const [mine, docs, trainings] = await Promise.all([
    api<{ data: EmployeeDetail | null }>("/me/employee", { locale }).catch(none),
    api<{ data: DocumentRow[] }>("/me/documents", { locale }).catch(none),
    api<{ data: MyTraining[] }>("/me/trainings", { locale }).catch(() => ({ data: [] as MyTraining[] })),
  ]);
  const e = mine.data;

  return (
    <div className="stack" style={{ maxWidth: 1100 }}>
      <h1>{t("nav.items.my_file")}</h1>
      {!e ? <NoFileNotice me={session.me} /> : (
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
            <h2>{t("training.trainings")}</h2>
            {trainings.data.length === 0 ? <p className="muted">{t("res.empty")}</p> : (
              <ul className="card">{trainings.data.map((x) => (
                <li key={x.id}>{x.title}{x.provider ? ` · ${x.provider}` : ""} · {formatDate(x.start_date, locale)} → {formatDate(x.end_date, locale)} · {t(`res.options.status.${x.status}`)}</li>
              ))}</ul>
            )}
          </section>
          <section>
            <h2>{t("employees.section.documents")}</h2>
            <DocumentTable docs={docs.data ?? []} locale={locale} self showEmployee={false} />
          </section>
        </>
      )}
    </div>
  );
}
