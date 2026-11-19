import "server-only";
import { api, ApiError } from "./api";
import type { Paginated, PermissionInfo, Role, StructureItem } from "./types";

/** Lecture tolérante : renvoie null si l'API refuse (permission absente) au lieu d'échouer. */
export async function tryApi<T>(path: string, locale: string): Promise<T | null> {
  try {
    return await api<T>(path, { locale });
  } catch (e) {
    if (e instanceof ApiError && [403, 404].includes(e.status)) return null;
    throw e;
  }
}

export async function listRoles(locale: string): Promise<Role[]> {
  return (await api<{ data: Role[] }>("/roles", { locale })).data;
}

export async function listPermissions(locale: string): Promise<PermissionInfo[]> {
  return (await api<{ data: PermissionInfo[] }>("/permissions", { locale })).data;
}

/** Sites et unités pour les périmètres de rôle (vide si l'organigramme n'est pas consultable). */
export async function scopeOptions(locale: string): Promise<{ sites: StructureItem[]; departments: StructureItem[] }> {
  const [sites, departments] = await Promise.all([
    tryApi<Paginated<StructureItem>>("/sites?per_page=500", locale),
    tryApi<Paginated<StructureItem>>("/departments?per_page=500", locale),
  ]);
  return { sites: sites?.data ?? [], departments: departments?.data ?? [] };
}
