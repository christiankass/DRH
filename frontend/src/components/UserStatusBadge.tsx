import type { AdminUser } from "@/lib/types";

/** Statut affiché : le rattachement suspendu prime sur l'état du compte. */
export function StatusBadge({ user, t }: { user: Pick<AdminUser, "status" | "membership_status">; t: (k: string) => string }) {
  const status = user.membership_status === "suspended" ? "suspended" : user.status;
  const tone = status === "active" ? "ok" : status === "invited" ? "" : "danger";
  return <span className={`badge ${tone}`}>{t(`status.${status}`)}</span>;
}
