import { getTranslations } from "next-intl/server";
import { switchOrganization } from "@/lib/actions";
import type { Me } from "@/lib/types";

export async function OrgSwitcher({ me, locale }: { me: Me; locale: string }) {
  const t = await getTranslations("header");
  if (me.organizations.length <= 1) {
    return <span className="badge">{me.organization?.acronym}</span>;
  }
  return (
    <form action={switchOrganization.bind(null, locale)} style={{ display: "flex", gap: "0.4rem", alignItems: "center" }}>
      <label htmlFor="org" className="muted" style={{ margin: 0, fontWeight: 400 }}>{t("organization")}</label>
      <select id="org" name="organization_id" defaultValue={me.organization?.id} style={{ width: "auto" }}>
        {me.organizations.map((o) => (
          <option key={o.id} value={o.id}>{o.acronym}</option>
        ))}
      </select>
      <button className="button secondary" type="submit">{t("switch_organization")}</button>
    </form>
  );
}
