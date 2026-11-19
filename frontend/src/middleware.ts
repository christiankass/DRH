import createMiddleware from "next-intl/middleware";
import { NextResponse, type NextRequest } from "next/server";
import { routing } from "./i18n/routing";
import { cookieOptions, IDLE_MINUTES, ORG_COOKIE, SEEN_COOKIE, TOKEN_COOKIE } from "./lib/cookies";

const intl = createMiddleware(routing);
const PUBLIC_PATHS = ["/login", "/forgot-password", "/reset-password"];

/**
 * 1. Langue dans l'URL (/fr, /en).
 * 2. Espace authentifié : redirection vers la connexion sans jeton.
 * 3. Déconnexion automatique après inactivité (§8.10 du cahier des charges).
 */
export default function middleware(req: NextRequest) {
  const [, first, ...rest] = req.nextUrl.pathname.split("/");
  const locale = (routing.locales as readonly string[]).includes(first) ? first : null;

  if (locale) {
    const path = `/${rest.join("/")}`;
    const isPublic = PUBLIC_PATHS.some((p) => path === p || path.startsWith(`${p}/`));

    if (!isPublic) {
      const token = req.cookies.get(TOKEN_COOKIE)?.value;
      const seen = Number(req.cookies.get(SEEN_COOKIE)?.value ?? 0);
      const idle = !seen || Date.now() - seen > IDLE_MINUTES * 60_000;

      if (!token || idle) {
        const url = new URL(`/${locale}/login`, req.url);
        if (token) url.searchParams.set("reason", "idle");
        const res = NextResponse.redirect(url);
        [TOKEN_COOKIE, ORG_COOKIE, SEEN_COOKIE].forEach((c) => res.cookies.delete(c));
        return res;
      }

      const res = intl(req);
      res.cookies.set(SEEN_COOKIE, String(Date.now()), cookieOptions);
      return res;
    }
  }

  return intl(req);
}

export const config = {
  // Ni les routes internes, ni les fichiers statiques.
  matcher: "/((?!api|_next|_vercel|.*\\..*).*)",
};
