import { NoFileNotice } from "@/components/NoFileNotice";
import { getTranslations, setRequestLocale } from "next-intl/server";
import { ActionForm } from "@/components/forms/ActionForm";
import { TextAreaField } from "@/components/forms/Fields";
import type { Mission } from "@/components/missions/MissionDetail";
import { api, isNoEmployeeFile } from "@/lib/api";
import { formatDate, formatDateTime } from "@/lib/format";
import { postTo } from "@/lib/resource-actions";
import { getSession } from "@/lib/session";

/** Portail : mes missions (validées ou en cours de validation) et dépôt du rapport de mission. */
export default async function MyMissionsPage({ params }: { params: Promise<{ locale: string }> }) {
  const { locale } = await params;
  setRequestLocale(locale);
  const session = await getSession(locale);
  if (session.status !== "ok") return null;
  const t = await getTranslations();
  let rows: Mission[] | null = null;
  try {
    rows = (await api<{ data: Mission[] }>("/me/missions", { locale })).data;
  } catch (e) {
    if (!isNoEmployeeFile(e)) throw e;
  }
  const fields = JSON.stringify([{ name: "summary", type: "textarea", required: true }]);

  return (
    <div className="stack" style={{ maxWidth: 1000 }}>
      <h1>{t("nav.items.my_missions")}</h1>
      {rows === null ? <NoFileNotice me={session.me} /> : rows.length === 0 ? <p className="muted">{t("res.empty")}</p> : rows.map((m) => (
        <section key={m.id} className="card">
          <h2 style={{ marginTop: 0 }}>{m.reference_number} · {m.destination_text} <span className={`badge status-${m.status}`}>{t(`res.options.status.${m.status}`)}</span></h2>
          <p>{formatDate(m.departure_date, locale)} → {formatDate(m.return_date, locale)} · {m.purpose}</p>
          {["approved", "in_progress", "completed", "closed"].includes(m.status) && <p><a href={`/${locale}/missions/print/${m.id}`}>{t("missions.print_order")}</a></p>}
          {m.reports.length > 0 && (
            <ul>{m.reports.map((r) => (
              <li key={r.id}>{r.author?.full_name} · {formatDateTime(r.submitted_at, locale)} · {t(`res.options.status.${r.accepted_at ? "accepted" : "submitted"}`)}</li>
            ))}</ul>
          )}
          {["in_progress", "completed"].includes(m.status) && (
            <ActionForm action={postTo.bind(null, locale, "POST", `/me/missions/${m.id}/reports`, fields, `/${locale}/my-missions`)} submitLabel={t("missions.submit_report")}>
              <TextAreaField name="summary" label={t("missions.report_summary")} required />
            </ActionForm>
          )}
        </section>
      ))}
    </div>
  );
}
