import { getTranslations, setRequestLocale } from "next-intl/server";
import { forbidden } from "@/components/Forbidden";
import { ActionForm } from "@/components/forms/ActionForm";
import { SelectField, TextAreaField, TextField } from "@/components/forms/Fields";
import { api } from "@/lib/api";
import { formatNumber } from "@/lib/format";
import { postTo } from "@/lib/resource-actions";
import { loadOptions } from "@/lib/resources/options";
import type { FieldDef } from "@/lib/resources/types";
import { can, getSession } from "@/lib/session";

export type BalanceRow = {
  employee: { id: string; employee_number: string; full_name: string }; leave_type: { id: string; code: string; name_display: string };
  leave_year: number; entitled_days: number; carried_over_days: number; taken_days: number; adjusted_days: number; balance_days: number;
};

const GRANT: FieldDef[] = [{ name: "leave_type_id", type: "text", required: true }, { name: "leave_year", type: "number", required: true },
  { name: "days", type: "number" }, { name: "department_id", type: "text" }];
const CARRY: FieldDef[] = [{ name: "leave_type_id", type: "text", required: true }, { name: "from_year", type: "number", required: true }];
const MOVEMENT: FieldDef[] = [{ name: "employee_id", type: "text", required: true }, { name: "leave_type_id", type: "text", required: true },
  { name: "leave_year", type: "number", required: true }, { name: "movement_type", type: "text", required: true }, { name: "days", type: "number", required: true },
  { name: "reason", type: "textarea" }];

/** Congés (M08) : soldes calculés à partir du registre, dotations, clôture d'exercice et ajustements. */
export default async function LeaveBalancesPage({ params, searchParams }: {
  params: Promise<{ locale: string }>; searchParams: Promise<Record<string, string | undefined>>;
}) {
  const { locale } = await params;
  const query = await searchParams;
  setRequestLocale(locale);
  const session = await getSession(locale);
  if (session.status !== "ok") return null;
  if (!can(session.me, "leave.view")) return forbidden(locale);
  const t = await getTranslations();
  const manage = can(session.me, "leave.manage");
  const year = /^\d{4}$/.test(query.year ?? "") ? Number(query.year) : new Date().getFullYear();
  const qs = new URLSearchParams({ year: String(year), ...(query.department_id ? { department_id: query.department_id } : {}), ...(query.leave_type_id ? { leave_type_id: query.leave_type_id } : {}) });
  const [balances, types, departments, employees] = await Promise.all([
    api<{ data: BalanceRow[] }>(`/leave-balances?${qs}`, { locale }),
    loadOptions("leave-types", locale), loadOptions("departments", locale),
    manage ? loadOptions("employees", locale) : Promise.resolve([]),
  ]);
  const revalidate = `/${locale}/leave`;
  const num = (v: number) => formatNumber(v, locale);

  return (
    <div className="stack">
      <h1>{t("nav.items.leave")}</h1>
      <p className="muted">{t("leave.intro")}</p>

      <section>
        <h2>{t("leave.balances_title", { year })}</h2>
        <form className="toolbar" method="get">
          <TextField name="year" id="b-year" type="number" label={t("leave.year")} defaultValue={String(year)} min={2000} max={2100} />
          <SelectField name="leave_type_id" id="b-type" label={t("res.fields.leave_type_id")} options={types} defaultValue={query.leave_type_id ?? null} emptyLabel={t("res.all")} />
          <SelectField name="department_id" id="b-dept" label={t("res.fields.department_id")} options={departments} defaultValue={query.department_id ?? null} emptyLabel={t("res.all")} />
          <button className="button secondary" type="submit">{t("res.filter")}</button>
        </form>
        {balances.data.length === 0 ? <p className="card muted">{t("leave.no_balances")}</p> : (
          <div className="table-wrap">
            <table className="data">
              <thead><tr>
                <th scope="col">{t("res.fields.employee")}</th><th scope="col">{t("res.fields.leave_type_id")}</th>
                {["entitled_days", "carried_over_days", "taken_days", "adjusted_days", "balance_days"].map((k) => <th key={k} scope="col" className="num">{t(`leave.cols.${k}`)}</th>)}
              </tr></thead>
              <tbody>
                {balances.data.map((b) => (
                  <tr key={`${b.employee.id}-${b.leave_type.id}`}>
                    <td><a href={`/${locale}/leave/requests?employee_id=${b.employee.id}`}>{b.employee.full_name}</a> <span className="muted">({b.employee.employee_number})</span></td>
                    <td>{b.leave_type.name_display}</td>
                    <td className="num">{num(b.entitled_days)}</td><td className="num">{num(b.carried_over_days)}</td><td className="num">{num(b.taken_days)}</td>
                    <td className="num">{num(b.adjusted_days)}</td><td className="num"><strong>{num(b.balance_days)}</strong></td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </section>

      {manage && (
        <div className="row2">
          <section className="card">
            <h2>{t("leave.grant_title")}</h2>
            <p className="muted">{t("leave.grant_intro")}</p>
            <ActionForm action={postTo.bind(null, locale, "POST", "/leave-balances/grant", JSON.stringify(GRANT), revalidate)} submitLabel={t("leave.grant_submit")} successMessage={t("leave.granted")}>
              <SelectField name="leave_type_id" id="g-type" label={t("res.fields.leave_type_id")} options={types} required emptyLabel={t("forms.choose")} />
              <TextField name="leave_year" id="g-year" type="number" label={t("leave.year")} defaultValue={String(year)} required min={2000} max={2100} />
              <TextField name="days" id="g-days" type="number" label={t("leave.days")} step={0.5} min={0.5} help={t("leave.grant_days_help")} />
              <SelectField name="department_id" id="g-dept" label={t("res.fields.department_id")} options={departments} emptyLabel={t("res.all")} />
            </ActionForm>
          </section>
          <section className="card">
            <h2>{t("leave.carry_title")}</h2>
            <p className="muted">{t("leave.carry_intro")}</p>
            <ActionForm action={postTo.bind(null, locale, "POST", "/leave-balances/carry-over", JSON.stringify(CARRY), revalidate)} submitLabel={t("leave.carry_submit")}
              successMessage={t("leave.carried")} confirm={t("leave.carry_confirm")}>
              <SelectField name="leave_type_id" id="c-type" label={t("res.fields.leave_type_id")} options={types} required emptyLabel={t("forms.choose")} />
              <TextField name="from_year" id="c-year" type="number" label={t("leave.from_year")} defaultValue={String(year - 1)} required min={2000} max={2100} />
            </ActionForm>
          </section>
          <section className="card">
            <h2>{t("leave.movement_title")}</h2>
            <p className="muted">{t("leave.movement_intro")}</p>
            <ActionForm action={postTo.bind(null, locale, "POST", "/leave-movements", JSON.stringify(MOVEMENT), revalidate)} submitLabel={t("leave.movement_submit")}
              successMessage={t("leave.movement_done")} resetOnSuccess>
              <SelectField name="employee_id" id="m-emp" label={t("res.fields.employee_id")} options={employees} required emptyLabel={t("forms.choose")} />
              <SelectField name="leave_type_id" id="m-type" label={t("res.fields.leave_type_id")} options={types} required emptyLabel={t("forms.choose")} />
              <TextField name="leave_year" id="m-year" type="number" label={t("leave.year")} defaultValue={String(year)} required min={2000} max={2100} />
              <SelectField name="movement_type" id="m-kind" label={t("leave.movement_type")} required emptyLabel={t("forms.choose")}
                options={["grant", "adjustment", "carry_over", "expiry"].map((v) => ({ value: v, label: t(`res.options.movement_type.${v}`) }))} />
              <TextField name="days" id="m-days" type="number" label={t("leave.days")} step={0.5} required help={t("leave.movement_days_help")} />
              <TextAreaField name="reason" id="m-reason" label={t("res.fields.reason")} />
            </ActionForm>
          </section>
        </div>
      )}
    </div>
  );
}
