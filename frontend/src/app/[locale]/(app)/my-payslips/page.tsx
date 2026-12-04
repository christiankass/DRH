import { getTranslations, setRequestLocale } from "next-intl/server";
import { api, ApiError } from "@/lib/api";
import { formatDateTime, formatMoney } from "@/lib/format";
import { getSession } from "@/lib/session";

type Row = { id: string; payslip_number: string; period: string; run_type: string; gross_amount: number; net_amount: number; currency: string; issued_at: string };

export async function generateMetadata({ params }: { params: Promise<{ locale: string }> }) {
  const { locale } = await params;
  return { title: (await getTranslations({ locale, namespace: "nav.items" }))("my_payslips") };
}

/** Portail agent : mes bulletins de paie publiés. */
export default async function MyPayslipsPage({ params }: { params: Promise<{ locale: string }> }) {
  const { locale } = await params;
  setRequestLocale(locale);
  const session = await getSession(locale);
  if (session.status !== "ok") return null;
  const t = await getTranslations();
  let rows: Row[] | null = null;
  try {
    rows = (await api<{ data: Row[] }>("/me/payslips", { locale })).data;
  } catch (e) {
    if (!(e instanceof ApiError && e.status === 403)) throw e;
  }

  return (
    <div className="stack">
      <h1>{t("nav.items.my_payslips")}</h1>
      {rows === null ? <p className="card muted">{t("payroll.no_employee_record")}</p> : rows.length === 0 ? <p className="card muted">{t("payroll.no_payslips")}</p> : (
        <div className="table-wrap">
          <table className="data">
            <thead><tr>
              <th scope="col">{t("res.fields.payroll_period_id")}</th><th scope="col">{t("payroll.cols.number")}</th><th scope="col">{t("res.fields.run_type")}</th>
              <th scope="col" className="num">{t("payroll.totals.gross")}</th><th scope="col" className="num">{t("payroll.totals.net")}</th><th scope="col">{t("payroll.cols.issued_at")}</th>
            </tr></thead>
            <tbody>
              {rows.map((r) => (
                <tr key={r.id}>
                  <td><a href={`/${locale}/my-payslips/${r.id}`}>{r.period}</a></td><td>{r.payslip_number}</td><td>{t(`res.options.run_type.${r.run_type}`)}</td>
                  <td className="num">{formatMoney(r.gross_amount, r.currency, locale)}</td><td className="num"><strong>{formatMoney(r.net_amount, r.currency, locale)}</strong></td>
                  <td>{formatDateTime(r.issued_at, locale)}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
    </div>
  );
}
