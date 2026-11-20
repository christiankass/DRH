import { getTranslations } from "next-intl/server";
import { THEMES } from "@/lib/cookies";
import { getTheme } from "@/lib/theme";
import { updateTheme } from "@/lib/theme-actions";

/** Sélecteur clair / sombre / système, utilisable sans JavaScript (formulaire + action serveur). */
export async function ThemeSwitcher() {
  const t = await getTranslations("theme");
  const current = await getTheme();
  return (
    <form action={updateTheme}>
      <fieldset className="theme-switcher">
        <legend>{t("label")}</legend>
        {THEMES.map((theme) => (
          <button key={theme} type="submit" name="theme" value={theme}
            className={`button small ${theme === current ? "" : "secondary"}`}
            aria-pressed={theme === current}
            title={theme === "system" ? t("system_hint") : `${t("label")} : ${t(theme)}`}>
            {t(theme)}
          </button>
        ))}
      </fieldset>
    </form>
  );
}
