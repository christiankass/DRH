/** Noms et options des cookies de session (utilisables dans le middleware et côté serveur). */
export const TOKEN_COOKIE = "sigrh_token";
export const ORG_COOKIE = "sigrh_org";
export const SEEN_COOKIE = "sigrh_seen";

export const IDLE_MINUTES = Number(process.env.SESSION_IDLE_MINUTES ?? 30);

export const cookieOptions = {
  httpOnly: true,
  secure: process.env.NODE_ENV === "production",
  sameSite: "lax" as const,
  path: "/",
};
