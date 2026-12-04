import { notFound } from "next/navigation";
import { getTranslations, setRequestLocale } from "next-intl/server";
import { Payslip, type PayslipData } from "@/components/payroll/Payslip";
import { PrintButton } from "@/components/payroll/PrintButton";
import { tryApi } from "@/lib/data";
import { getSession } from "@/lib/session";

/** Portail agent : un bulletin de paie, imprimable ou enregistrable en PDF. */
export default async function MyPayslipPage({ params }: { params: Promise<{ locale: string; id: string }> }) {
  const { locale, id } = await params;
  setRequestLocale(locale);
  const session = await getSession(locale);
  if (session.status !== "ok") return null;
  const t = await getTranslations();
  const res = await tryApi<{ data: PayslipData }>(`/me/payslips/${encodeURIComponent(id)}`, locale);
  if (!res) notFound();
  return (
    <div className="stack">
      <p className="no-print"><a href={`/${locale}/my-payslips`}>← {t("nav.items.my_payslips")}</a></p>
      <PrintButton label={t("payroll.print")} />
      <Payslip slip={res.data} locale={locale} />
    </div>
  );
}
