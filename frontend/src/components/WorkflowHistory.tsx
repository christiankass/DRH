import { getTranslations } from "next-intl/server";
import { formatDateTime } from "@/lib/format";

export type WorkflowState = {
  status: string; current_step_order: number | null;
  steps: { step_order: number; name_display: string; approver_type: string; action_kind: string }[];
  actions: { step_order: number; action: string; comment: string | null; actor: string | null; acted_at: string }[];
};

/** Étapes d'un circuit de validation et avis rendus (qui, quand, quel commentaire). */
export async function WorkflowHistory({ workflow, locale }: { workflow: WorkflowState | null; locale: string }) {
  const t = await getTranslations();
  if (!workflow) return <p className="muted">{t("workflow.direct")}</p>;
  return (
    <ol className="card">
      {workflow.steps.map((s) => {
        const acts = workflow.actions.filter((a) => a.step_order === s.step_order);
        const current = workflow.status === "in_progress" && workflow.current_step_order === s.step_order;
        return (
          <li key={s.step_order}>
            <strong>{s.name_display}</strong> <span className="muted">({t(`res.options.action_kind.${s.action_kind}`)} · {t(`res.options.approver_type.${s.approver_type}`)})</span>
            {current && <> <span className="badge status-pending">{t("workflow.waiting")}</span></>}
            {acts.map((a, i) => (
              <p key={i} style={{ margin: "0.2rem 0 0" }}>
                {t(`workflow.action.${a.action}`)} · {a.actor ?? "—"} · {formatDateTime(a.acted_at, locale)}{a.comment ? ` — « ${a.comment} »` : ""}
              </p>
            ))}
          </li>
        );
      })}
    </ol>
  );
}
