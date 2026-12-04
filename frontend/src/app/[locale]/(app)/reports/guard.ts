import "server-only";
import { getSession, can } from "@/lib/session";

/** Session ouverte et droit requis ; null sinon (la page affiche alors l'accès refusé). */
export async function reportSession(locale: string, permission = "reports.view") {
  const session = await getSession(locale);
  if (session.status !== "ok") return { ok: false as const, me: null };
  return { ok: can(session.me, permission), me: session.me };
}
