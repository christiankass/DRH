import { notFound } from "next/navigation";
import { getTranslations, setRequestLocale } from "next-intl/server";
import { forbidden } from "@/components/Forbidden";
import { PrintButton } from "@/components/payroll/PrintButton";
import { tryApi } from "@/lib/data";
import { formatDate, formatNumber } from "@/lib/format";
import { can, getSession } from "@/lib/session";

type Exit = { id: string; employee: { employee_number: string; full_name: string } | null; exit_type: string; effective_date: string; hire_date: string | null;
  decision_reference: string | null; status: string; is_effective: boolean;
  retirement: { retirement_basis: string; pension_body: string | null; pension_file_reference: string | null; service_years: number | null } | null };

/** Certificat de cessation de service imprimable (FR ou EN selon l'interface). */
export default async function CertificatePage({ params }: { params: Promise<{ locale: string; id: string }> }) {
  const { locale, id } = await params;
  setRequestLocale(locale);
  const session = await getSession(locale);
  if (session.status !== "ok") return null;
  if (!can(session.me, "exits.view")) return forbidden(locale);
  const t = await getTranslations();
  const res = await tryApi<{ data: Exit }>(`/employee-exits/${encodeURIComponent(id)}`, locale);
  if (!res) notFound();
  const x = res.data;
  const r = x.retirement;

  return (
    <div className="stack" style={{ maxWidth: 900 }}>
      <p className="no-print"><a href={`/${locale}/exits/records/${id}`}>← {x.employee?.full_name}</a></p>
      <PrintButton label={t("missions.print")} />
      {!x.is_effective && <p className="card no-print">{t("exits.not_effective_warning")}</p>}
      <article className="card payslip">
        <header className="page-head">
          <div>
            <strong>{session.me.organization?.name_display}</strong> <span className="muted">({session.me.organization?.acronym})</span>
            <h1 style={{ margin: "0.5rem 0 0" }}>{t("exits.certificate_title")}</h1>
          </div>
          <div className="muted">{formatDate(new Date().toISOString().slice(0, 10), locale)}</div>
        </header>
        <p>{t("exits.certificate_body", { name: x.employee?.full_name ?? "", number: x.employee?.employee_number ?? "",
          from: x.hire_date ? formatDate(x.hire_date, locale) : "—", to: formatDate(x.effective_date, locale) })}</p>
        <dl className="props">
          <dt>{t("res.fields.exit_type")}</dt><dd>{t(`res.options.exit_type.${x.exit_type}`)}</dd>
          <dt>{t("res.fields.decision_reference")}</dt><dd>{x.decision_reference ?? "—"}</dd>
          {r && <><dt>{t("res.fields.retirement_basis")}</dt><dd>{t(`res.options.retirement_basis.${r.retirement_basis}`)}</dd>
            <dt>{t("res.fields.service_years")}</dt><dd>{r.service_years === null ? "—" : formatNumber(r.service_years, locale)}</dd>
            <dt>{t("res.fields.pension_body")}</dt><dd>{[r.pension_body, r.pension_file_reference].filter(Boolean).join(" · ") || "—"}</dd></>}
        </dl>
        <p>{t("exits.certificate_closing")}</p>
        <div style={{ textAlign: "right", minHeight: "6rem" }}>{t("exits.signature_hr")}</div>
      </article>
    </div>
  );
}
