import { getTranslations } from "next-intl/server";
import type { Me } from "@/lib/types";

/** Portail agent : pas de dossier agent, ou pas d'institution active (administrateur national). */
export async function NoFileNotice({ me }: { me: Me }) {
  const t = await getTranslations();
  return <p className="card muted">{t(me.organization ? "employees.no_file" : "employees.no_organization")}</p>;
}
