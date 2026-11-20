"use server";

import { cookies } from "next/headers";
import { cookieOptions, isTheme, THEME_COOKIE } from "./cookies";

/** Enregistre le thème choisi (un an). La page courante est re-rendue par Next.js. */
export async function updateTheme(form: FormData): Promise<void> {
  const theme = form.get("theme");
  if (!isTheme(theme)) return;
  (await cookies()).set(THEME_COOKIE, theme, { ...cookieOptions, maxAge: 60 * 60 * 24 * 365 });
}
