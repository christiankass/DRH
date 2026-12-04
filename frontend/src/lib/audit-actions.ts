"use server";

import { mutate } from "./mutate";
import type { FormState } from "./types";

/** Nouvelle clé de synchronisation d'un serveur Edge : renvoyée une seule fois. */
export async function issueEdgeKey(locale: string, id: string): Promise<FormState> {
  const res = await mutate<{ data: { key: string } }>(locale, "POST", `/edge-nodes/${id}/key`, {});
  if (!res.ok) return res.state;
  return { ok: true, data: { key: res.data.data.key } };
}
