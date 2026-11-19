import "server-only";
import { cache } from "react";
import { cookies } from "next/headers";
import { api, ApiError } from "./api";
import { TOKEN_COOKIE } from "./cookies";
import type { Me } from "./types";

export type SessionResult = { status: "ok"; me: Me } | { status: "anonymous" } | { status: "error"; error: ApiError };

/** Utilisateur courant, institution active et permissions (un appel par rendu). */
export const getSession = cache(async (locale: string): Promise<SessionResult> => {
  const jar = await cookies();
  if (!jar.get(TOKEN_COOKIE)) return { status: "anonymous" };
  try {
    return { status: "ok", me: (await api<{ data: Me }>("/auth/me", { locale })).data };
  } catch (e) {
    if (!(e instanceof ApiError)) throw e;
    if (e.status === 401) return { status: "anonymous" };
    // Institution mémorisée devenue inaccessible : on retombe sur l'institution par défaut.
    if (e.code === "organization_forbidden") {
      try {
        return { status: "ok", me: (await api<{ data: Me }>("/auth/me", { locale, withOrganization: false })).data };
      } catch (e2) {
        if (e2 instanceof ApiError) return { status: "error", error: e2 };
        throw e2;
      }
    }
    return { status: "error", error: e };
  }
});

export function can(me: Me, permission?: string): boolean {
  return !permission || me.user.is_platform_admin || me.permissions.includes(permission);
}
