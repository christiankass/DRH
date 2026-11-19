import { defineRouting } from "next-intl/routing";

/** Langues de l'interface. Le français est la langue par défaut et la langue de repli. */
export const routing = defineRouting({
  locales: ["fr", "en"],
  defaultLocale: "fr",
  localePrefix: "always",
});

export type Locale = (typeof routing.locales)[number];
