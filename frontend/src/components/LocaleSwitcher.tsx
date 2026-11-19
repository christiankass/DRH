import { routing } from "@/i18n/routing";
import { getTranslations } from "next-intl/server";
import { updateLocale } from "@/lib/actions";

/** Liens de langue (pages publiques) : seule l'URL change. */
export async function LocaleLinks({ current, path }: { current: string; path: string }) {
  const t = await getTranslations("locales");
  return (
    <>
      {routing.locales.map((l) =>
        l === current ? (
          <strong key={l} aria-current="true">{t(l)}</strong>
        ) : (
          <a key={l} href={`/${l}${path}`} hrefLang={l} lang={l}>{t(l)}</a>
        ),
      )}
    </>
  );
}

/** Sélecteur de langue de l'espace connecté : enregistre aussi la préférence du compte. */
export async function LocaleSwitcher({ current }: { current: string }) {
  const t = await getTranslations();
  return (
    <form action={updateLocale} style={{ display: "flex", gap: "0.4rem" }}>
      <input type="hidden" name="path" value="/" />
      {routing.locales.map((l) => (
        <button key={l} name="locale" value={l} className={`button ${l === current ? "" : "secondary"}`}
          aria-pressed={l === current} lang={l} title={t(`locales.${l}`)}>
          {l.toUpperCase()}
        </button>
      ))}
    </form>
  );
}
