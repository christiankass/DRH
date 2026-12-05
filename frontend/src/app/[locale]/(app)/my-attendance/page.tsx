import { NoFileNotice } from "@/components/NoFileNotice";
import { getTranslations, setRequestLocale } from "next-intl/server";
import { ActionForm } from "@/components/forms/ActionForm";
import { SelectField, TextAreaField, TextField } from "@/components/forms/Fields";
import { api, isNoEmployeeFile } from "@/lib/api";
import { formatDate, formatDateTime, formatNumber } from "@/lib/format";
import { postTo } from "@/lib/resource-actions";
import { CLOCK_EVENT_TYPES } from "@/lib/resources/modules/attendance";
import type { FieldDef } from "@/lib/resources/types";
import { getSession } from "@/lib/session";

type Summary = { id: string; work_date: string; day_status: string; first_in_at: string | null; last_out_at: string | null;
  worked_minutes: number; late_minutes: number; overtime_minutes: number };
type Event = { id: string; event_type: string; occurred_at: string; capture_method: string; validation_status: string };
type Adjustment = { id: string; work_date: string; adjustment_type: string; reason: string; status: string };
type Mine = { month: string; web_check_in: boolean; summaries: Summary[]; events: Event[]; adjustments: Adjustment[] };

const CHECK_FIELDS: FieldDef[] = [{ name: "event_type", type: "text" }];
const REQUEST_FIELDS: FieldDef[] = [
  { name: "adjustment_type", type: "text", required: true }, { name: "work_date", type: "date", required: true },
  { name: "corrected_occurred_at", type: "datetime" }, { name: "corrected_event_type", type: "text" }, { name: "reason", type: "textarea", required: true },
];

export async function generateMetadata({ params }: { params: Promise<{ locale: string }> }) {
  const { locale } = await params;
  return { title: (await getTranslations({ locale, namespace: "nav.items" }))("my_attendance") };
}

/** Portail agent : mes journées du mois, mes pointages, pointage Web et demandes de correction. */
export default async function MyAttendancePage({ params, searchParams }: {
  params: Promise<{ locale: string }>; searchParams: Promise<Record<string, string | undefined>>;
}) {
  const { locale } = await params;
  const { month } = await searchParams;
  setRequestLocale(locale);
  const session = await getSession(locale);
  if (session.status !== "ok") return null;
  const t = await getTranslations();
  let mine: Mine | null = null;
  try {
    mine = (await api<{ data: Mine }>(`/me/attendance${month && /^\d{4}-\d{2}$/.test(month) ? `?month=${month}` : ""}`, { locale })).data;
  } catch (e) {
    if (!isNoEmployeeFile(e)) throw e;
  }
  const revalidate = `/${locale}/my-attendance`;

  return (
    <div className="stack" style={{ maxWidth: 1100 }}>
      <h1>{t("nav.items.my_attendance")}</h1>
      {!mine ? <NoFileNotice me={session.me} /> : (
        <>
          {mine.web_check_in && (
            <section className="card">
              <h2>{t("attendance.web_check_in")}</h2>
              <div className="toolbar">
                {(["check_in", "check_out"] as const).map((type) => (
                  <ActionForm key={type} action={postTo.bind(null, locale, "POST", "/me/attendance/check", JSON.stringify(CHECK_FIELDS), revalidate)}
                    submitLabel={t(`res.options.clock_event_type.${type}`)} successMessage={t("attendance.checked")}>
                    <input type="hidden" name="event_type" value={type} />
                  </ActionForm>
                ))}
              </div>
            </section>
          )}

          <section>
            <form className="toolbar" method="get">
              <TextField name="month" type="month" label={t("attendance.month")} defaultValue={mine.month} />
              <button className="button secondary" type="submit">{t("res.filter")}</button>
            </form>
            <h2>{t("attendance.my_days")}</h2>
            {mine.summaries.length === 0 ? <p className="card muted">{t("attendance.no_days")}</p> : (
              <div className="table-wrap">
                <table className="data">
                  <thead><tr>
                    <th scope="col">{t("res.fields.work_date")}</th><th scope="col">{t("res.fields.day_status")}</th>
                    <th scope="col">{t("res.fields.first_in_at")}</th><th scope="col">{t("res.fields.last_out_at")}</th>
                    <th scope="col" className="num">{t("res.fields.worked_minutes")}</th><th scope="col" className="num">{t("res.fields.late_minutes")}</th>
                    <th scope="col" className="num">{t("res.fields.overtime_minutes")}</th>
                  </tr></thead>
                  <tbody>
                    {mine.summaries.map((s) => (
                      <tr key={s.id}>
                        <td>{formatDate(s.work_date, locale)}</td>
                        <td><span className={`badge status-${s.day_status}`}>{t(`res.options.day_status.${s.day_status}`)}</span></td>
                        <td>{formatDateTime(s.first_in_at, locale)}</td><td>{formatDateTime(s.last_out_at, locale)}</td>
                        <td className="num">{formatNumber(s.worked_minutes, locale)}</td><td className="num">{formatNumber(s.late_minutes, locale)}</td>
                        <td className="num">{formatNumber(s.overtime_minutes, locale)}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )}
          </section>

          <section>
            <h2>{t("attendance.my_events")}</h2>
            {mine.events.length === 0 ? <p className="card muted">{t("attendance.no_events")}</p> : (
              <ul className="card">
                {mine.events.map((e) => (
                  <li key={e.id}>{formatDateTime(e.occurred_at, locale)} · {t(`res.options.clock_event_type.${e.event_type}`)} · {t(`res.options.capture_method.${e.capture_method}`)}
                    {e.validation_status !== "valid" && <> · <span className="muted">{t(`res.options.event_validation.${e.validation_status}`)}</span></>}</li>
                ))}
              </ul>
            )}
          </section>

          <section className="card">
            <h2>{t("attendance.request_title")}</h2>
            <p className="muted">{t("attendance.request_intro")}</p>
            <ActionForm action={postTo.bind(null, locale, "POST", "/me/attendance/adjustments", JSON.stringify(REQUEST_FIELDS), revalidate)}
              submitLabel={t("attendance.request_submit")} successMessage={t("attendance.requested")} resetOnSuccess>
              <div className="row2">
                <SelectField name="adjustment_type" label={t("res.fields.adjustment_type")} required emptyLabel={t("forms.choose")}
                  options={["add_event", "excuse"].map((v) => ({ value: v, label: t(`res.options.adjustment_type.${v}`) }))} />
                <TextField name="work_date" type="date" label={t("res.fields.work_date")} required />
                <TextField name="corrected_occurred_at" type="datetime-local" label={t("res.fields.corrected_occurred_at")} help={t("attendance.request_time_help")} />
                <SelectField name="corrected_event_type" label={t("res.fields.corrected_event_type")} emptyLabel={t("forms.none")}
                  options={CLOCK_EVENT_TYPES.map((v) => ({ value: v, label: t(`res.options.clock_event_type.${v}`) }))} />
              </div>
              <TextAreaField name="reason" label={t("res.fields.reason")} required />
            </ActionForm>
            {mine.adjustments.length > 0 && (
              <ul>
                {mine.adjustments.map((a) => (
                  <li key={a.id}>{formatDate(a.work_date, locale)} · {t(`res.options.adjustment_type.${a.adjustment_type}`)} · {a.reason} · <span className={`badge status-${a.status}`}>{t(`res.options.status.${a.status}`)}</span></li>
                ))}
              </ul>
            )}
          </section>
        </>
      )}
    </div>
  );
}
