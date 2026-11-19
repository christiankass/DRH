import { getTranslations } from "next-intl/server";
import type { Role, RoleAssignment, StructureItem } from "@/lib/types";

/**
 * Choix des rôles d'un compte, avec un périmètre facultatif par rôle (institution entière,
 * un site ou une unité). Les rôles contenant des permissions sensibles sont signalés.
 */
export async function RoleAssignmentFields({ roles, current = [], sites, departments }: {
  roles: Role[]; current?: RoleAssignment[]; sites: StructureItem[]; departments: StructureItem[];
}) {
  const t = await getTranslations("users");
  const byRole = new Map(current.map((a) => [a.role_id, a]));

  return (
    <fieldset>
      <legend>{t("roles")}</legend>
      <p className="muted" style={{ marginTop: 0 }}>{t("roles_help")}</p>
      <div className="table-wrap">
        <table className="data">
          <thead>
            <tr><th scope="col">{t("role")}</th><th scope="col">{t("scope")}</th></tr>
          </thead>
          <tbody>
            {roles.map((role) => {
              const a = byRole.get(role.id);
              const scope = a && a.scope_type !== "organization" && a.scope_id ? `${a.scope_type}:${a.scope_id}` : "organization";
              return (
                <tr key={role.id}>
                  <td>
                    <label className="inline" style={{ margin: 0 }}>
                      <input type="checkbox" name="role_ids" value={role.id} defaultChecked={!!a} />
                      <span>
                        {role.name_display}{" "}
                        {role.sensitive_permissions.length > 0 && <span className="badge warn">{t("sensitive")}</span>}
                        {!role.is_template && <span className="badge">{t("institution_role")}</span>}
                      </span>
                    </label>
                  </td>
                  <td>
                    <label className="muted" htmlFor={`scope-${role.id}`} style={{ position: "absolute", left: -9999 }}>{t("scope_of", { role: role.name_display })}</label>
                    <select id={`scope-${role.id}`} name={`scope.${role.id}`} defaultValue={scope} style={{ minWidth: 200 }}>
                      <option value="organization">{t("scope_organization")}</option>
                      {sites.length > 0 && (
                        <optgroup label={t("scope_site")}>
                          {sites.map((s) => <option key={s.id} value={`site:${s.id}`}>{String(s.name_display ?? s.code)}</option>)}
                        </optgroup>
                      )}
                      {departments.length > 0 && (
                        <optgroup label={t("scope_department")}>
                          {departments.map((d) => <option key={d.id} value={`department:${d.id}`}>{String(d.name_display ?? d.code)}</option>)}
                        </optgroup>
                      )}
                    </select>
                  </td>
                </tr>
              );
            })}
          </tbody>
        </table>
      </div>
    </fieldset>
  );
}
