import { NoFileNotice } from "@/components/NoFileNotice";
import { getTranslations, setRequestLocale } from "next-intl/server";
import { ActionForm } from "@/components/forms/ActionForm";
import { CheckboxField, SelectField, TextAreaField, TextField } from "@/components/forms/Fields";
import { api, isNoEmployeeFile } from "@/lib/api";
import { formatDate, formatNumber } from "@/lib/format";
import { postTo } from "@/lib/resource-actions";
import { loadOptions } from "@/lib/resources/options";
import type { FieldDef } from "@/lib/resources/types";
import { getSession } from "@/lib/session";
import type { BalanceRow } from "../leave/page";

type MyRequest = { id: string; reference_number: string | null; leave_type: { name_display: string }; start_date: string; end_date: string;
  days_requested: number; status: string; reason: string | null };
type Mine = { year: number; balances: BalanceRow[]; requests: MyRequest[] };

const REQUEST: FieldDef[] = [
  { name: "leave_type_id", type: "text", required: true }, { name: "start_date", type: "date", required: true }, { name: "end_date", type: "date", required: true },
  { name: "start_half_day", type: "checkbox" }, { name: "end_half_day", type: "checkbox" }, { name: "reason", type: "textarea" },
];

export async function generateMetadata({ params }: { params: Promise<{ locale: string }> }) {
  const { locale } = await params;
  return { title: (await getTranslations({ locale, namespace: "nav.items" }))("my_requests") };
}

/** Portail agent : mes soldes de congé, mes demandes, nouvelle demande. */
export default async function MyRequestsPage({ params }: { params: Promise<{ locale: string }> }) {
  const { locale } = await params;
  setRequestLocale(locale);
  const session = await getSession(locale);
  if (session.status !== "ok") return null;
  const t = await getTranslations();
  let mine: Mine | null = null;
  try {
    mine = (await api<{ data: Mine }>("/me/leave", { locale })).data;
  } catch (e) {
    if (!isNoEmployeeFile(e)) throw e;
  }
  const types = mine ? await loadOptions("leave-types", locale) : [];
  const revalidate = `/${locale}/my-requests`;
  const cancellable = (r: MyRequest) => ["draft", "submitted", "in_review"].includes(r.status) || (r.status === "approved" && r.start_date > new Date().toISOString().slice(0, 10));

  return (
    <div className="stack" style={{ maxWidth: 1100 }}>
      <h1>{t("nav.items.my_requests")}</h1>
      {!mine ? <NoFileNotice me={session.me} /> : (
        <>
          <section>
            <h2>{t("leave.my_balances", { year: mine.year })}</h2>
            {mine.balances.length === 0 ? <p className="card muted">{t("leave.no_balances")}</p> : (
              <div className="table-wrap">
                <table className="data">
                  <thead><tr><th scope="col">{t("res.fields.leave_type_id")}</th>
                    {["entitled_days", "carried_over_days", "taken_days", "balance_days"].map((k) => <th key={k} scope="col" className="num">{t(`leave.cols.${k}`)}</th>)}</tr></thead>
                  <tbody>
                    {mine.balances.map((b) => (
                      <tr key={b.leave_type.id}><td>{b.leave_type.name_display}</td><td className="num">{formatNumber(b.entitled_days, locale)}</td>
                        <td className="num">{formatNumber(b.carried_over_days, locale)}</td><td className="num">{formatNumber(b.taken_days, locale)}</td>
                        <td className="num"><strong>{formatNumber(b.balance_days, locale)}</strong></td></tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )}
          </section>

          <section className="card">
            <h2>{t("leave.new_request")}</h2>
            <p className="muted">{t("leave.new_request_intro")}</p>
            <ActionForm action={postTo.bind(null, locale, "POST", "/me/leave-requests", JSON.stringify(REQUEST), revalidate)}
              submitLabel={t("leave.send_request")} successMessage={t("leave.request_sent")} resetOnSuccess>
              <div className="row2">
                <SelectField name="leave_type_id" label={t("res.fields.leave_type_id")} options={types} required emptyLabel={t("forms.choose")} />
                <span />
                <TextField name="start_date" type="date" label={t("res.fields.start_date")} required />
                <TextField name="end_date" type="date" label={t("res.fields.end_date")} required />
                <div className="field"><CheckboxField name="start_half_day" label={t("res.fields.start_half_day")} /></div>
                <div className="field"><CheckboxField name="end_half_day" label={t("res.fields.end_half_day")} /></div>
              </div>
              <TextAreaField name="reason" label={t("res.fields.reason")} />
            </ActionForm>
          </section>

          <section>
            <h2>{t("leave.my_requests")}</h2>
            {mine.requests.length === 0 ? <p className="card muted">{t("leave.no_requests")}</p> : (
              <div className="table-wrap">
                <table className="data">
                  <thead><tr>
                    <th scope="col">{t("res.fields.reference_number")}</th><th scope="col">{t("res.fields.leave_type_id")}</th>
                    <th scope="col">{t("res.fields.start_date")}</th><th scope="col">{t("res.fields.end_date")}</th>
                    <th scope="col" className="num">{t("res.fields.days_requested")}</th><th scope="col">{t("res.fields.status")}</th><th scope="col"><span className="sr-only">{t("res.actions.cancel")}</span></th>
                  </tr></thead>
                  <tbody>
                    {mine.requests.map((r) => (
                      <tr key={r.id}>
                        <td>{r.reference_number ?? "—"}</td><td>{r.leave_type.name_display}</td>
                        <td>{formatDate(r.start_date, locale)}</td><td>{formatDate(r.end_date, locale)}</td>
                        <td className="num">{formatNumber(r.days_requested, locale)}</td>
                        <td><span className={`badge status-${r.status}`}>{t(`res.options.status.${r.status}`)}</span></td>
                        <td>{cancellable(r) && (
                          <ActionForm action={postTo.bind(null, locale, "POST", `/leave-requests/${r.id}/cancel`, "[]", revalidate)}
                            submitLabel={t("res.actions.cancel")} danger confirm={t("leave.cancel_confirm")} />
                        )}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )}
          </section>
        </>
      )}
    </div>
  );
}
