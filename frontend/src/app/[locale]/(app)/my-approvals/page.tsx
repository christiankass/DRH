import { getTranslations, setRequestLocale } from "next-intl/server";
import { ActionForm } from "@/components/forms/ActionForm";
import { TextAreaField } from "@/components/forms/Fields";
import { NoFileNotice } from "@/components/NoFileNotice";
import { api } from "@/lib/api";
import { formatDate, formatNumber } from "@/lib/format";
import { postTo } from "@/lib/resource-actions";
import type { FieldDef } from "@/lib/resources/types";
import { getSession } from "@/lib/session";

type InboxItem = {
  subject_type: string; subject_id: string; path: string; actions_path: string; employee: { full_name: string; employee_number: string } | null;
  title: string | null; reference: string | null; start_date: string; end_date: string; days: number; reason: string | null;
  step: { name_display: string; action_kind: string } | null;
};

const COMMENT: FieldDef[] = [{ name: "comment", type: "textarea" }];

export async function generateMetadata({ params }: { params: Promise<{ locale: string }> }) {
  const { locale } = await params;
  return { title: (await getTranslations({ locale, namespace: "nav.items" }))("my_approvals") };
}

/** Boîte de validation : demandes en attente de mon avis ou de ma décision, tous modules confondus. */
export default async function MyApprovalsPage({ params }: { params: Promise<{ locale: string }> }) {
  const { locale } = await params;
  setRequestLocale(locale);
  const session = await getSession(locale);
  if (session.status !== "ok") return null;
  const t = await getTranslations();
  // Sans institution active (administrateur national sans rattachement), pas de boîte de validation.
  const data = session.me.organization ? (await api<{ data: InboxItem[] }>("/workflow/inbox", { locale })).data : null;
  const revalidate = `/${locale}/my-approvals`;

  return (
    <div className="stack" style={{ maxWidth: 1000 }}>
      <h1>{t("nav.items.my_approvals")}</h1>
      <p className="muted">{t("workflow.inbox_intro")}</p>
      {data === null ? <NoFileNotice me={session.me} /> : data.length === 0 ? <p className="card muted">{t("workflow.inbox_empty")}</p> : data.map((item) => (
        <section key={`${item.subject_type}-${item.subject_id}`} className="card">
          <h2 style={{ marginTop: 0 }}>{t(`workflow.subject.${item.subject_type}`)} · {item.title} {item.reference && <span className="muted">({item.reference})</span>}</h2>
          <p>
            <strong>{item.employee?.full_name}</strong> <span className="muted">({item.employee?.employee_number})</span> — {formatDate(item.start_date, locale)} → {formatDate(item.end_date, locale)}
            {" "}· {t("workflow.days", { days: formatNumber(item.days, locale) })}
          </p>
          {item.reason && <p className="muted">« {item.reason} »</p>}
          <p>{item.step ? <>{t("workflow.step")} : <strong>{item.step.name_display}</strong> ({t(`res.options.action_kind.${item.step.action_kind}`)})</> : t("workflow.direct_decision")}</p>
          <div className="row2">
            <ActionForm action={postTo.bind(null, locale, "POST", `${item.actions_path}/approve`, JSON.stringify(COMMENT), revalidate)}
              submitLabel={item.step?.action_kind === "opinion" ? t("workflow.give_opinion") : t("res.actions.approve")} successMessage={t("res.action_done")}>
              <TextAreaField name="comment" id={`c-${item.subject_id}`} label={t("res.fields.comment")} />
            </ActionForm>
            <div className="stack">
              <ActionForm action={postTo.bind(null, locale, "POST", `${item.actions_path}/return`, JSON.stringify(COMMENT), revalidate)}
                submitLabel={t("res.actions.return")} successMessage={t("res.action_done")}>
                <TextAreaField name="comment" id={`r-${item.subject_id}`} label={t("workflow.return_reason")} required />
              </ActionForm>
              <ActionForm action={postTo.bind(null, locale, "POST", `${item.actions_path}/reject`, JSON.stringify(COMMENT), revalidate)}
                submitLabel={t("res.actions.reject")} danger successMessage={t("res.action_done")}>
                <TextAreaField name="comment" id={`j-${item.subject_id}`} label={t("workflow.reject_reason")} required />
              </ActionForm>
            </div>
          </div>
        </section>
      ))}
    </div>
  );
}
