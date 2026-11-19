import { getTranslations } from "next-intl/server";

/** Page affichée quand le compte n'a pas la permission requise (l'API refuserait aussi). */
export async function forbidden(locale: string) {
  const t = await getTranslations("errors");
  return (
    <section className="card">
      <h1>{t("forbidden_title")}</h1>
      <p>{t("forbidden_body")}</p>
      <a className="button secondary" href={`/${locale}`}>{t("back_home")}</a>
    </section>
  );
}
