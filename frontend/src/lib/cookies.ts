/** Noms et options des cookies de session (utilisables dans le middleware et côté serveur). */
export const TOKEN_COOKIE = "sigrh_token";
export const ORG_COOKIE = "sigrh_org";
export const SEEN_COOKIE = "sigrh_seen";
/** Étape « code de vérification » de la connexion en deux étapes (jeton chiffré par l'API). */
export const MFA_COOKIE = "sigrh_mfa";

export const IDLE_MINUTES = Number(process.env.SESSION_IDLE_MINUTES ?? 30);

export const cookieOptions = {
  httpOnly: true,
  // Secure en production ; COOKIE_SECURE=false uniquement pour un essai local en HTTP.
  secure: process.env.COOKIE_SECURE ? process.env.COOKIE_SECURE === "true" : process.env.NODE_ENV === "production",
  sameSite: "lax" as const,
  path: "/",
};
