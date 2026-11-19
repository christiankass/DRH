import type { Me } from "./types";

/** Affichage conditionnel du menu ; l'API reste juge en dernier ressort. */
export function can(me: Me, permission?: string): boolean {
  return !permission || me.permissions.includes(permission);
}
