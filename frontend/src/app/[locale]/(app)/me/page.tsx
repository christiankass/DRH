import { getTranslations, setRequestLocale } from "next-intl/server";
import { routing } from "@/i18n/routing";
import { updateLocale } from "@/lib/actions";
import { getSession } from "@/lib/session";

export async function generateMetadata({ params }: { params: Promise<{ locale: string }> }) {
  const { locale } = await params;
  return { title: (await getTranslations({ locale, namespace: "me" }))("title") };
}

export default async function MePage({ params }: { params: Promise<{ locale: string }> }) {
  const { locale } = await params;
  setRequestLocale(locale);
  const session = await getSession(locale);
  if (session.status !== "ok") return null;
  const { me } = session;
  const t = await getTranslations();

  return (
    <>
      <h1>{t("me.title")}</h1>
      <section className="card">
        <dl className="props">
          <dt>{t("me.display_name")}</dt>
          <dd>{me.user.display_name}</dd>
          <dt>{t("me.email")}</dt>
          <dd>{me.user.email}</dd>
          <dt>{t("me.mfa")}</dt>
          <dd>
            {me.user.mfa_enabled ? <span className="badge ok">{t("me.mfa_on")}</span> : <span className="badge warn">{t("me.mfa_off")}</span>}{" "}
            <a href={`/${locale}/me/security`}>{t("me.security_link")}</a>
          </dd>
        </dl>
      </section>

      <h2>{t("me.preferred_language")}</h2>
      <form action={updateLocale} className="card" style={{ maxWidth: 420 }}>
        <input type="hidden" name="path" value="/me" />
        <div className="field">
          <label htmlFor="locale">{t("me.preferred_language")}</label>
          <select id="locale" name="locale" defaultValue={me.user.locale} aria-describedby="locale-help">
            {routing.locales.map((l) => (
              <option key={l} value={l} lang={l}>{t(`locales.${l}`)}</option>
            ))}
          </select>
          <p id="locale-help" className="muted">{t("me.preferred_language_help")}</p>
        </div>
        <button className="button" type="submit">{t("me.save")}</button>
      </form>

      <h2>{t("me.organizations")}</h2>
      <ul>
        {me.organizations.map((o) => (
          <li key={o.id}>
            {o.name_display} ({o.acronym}){o.is_default && <> · <span className="badge">{t("me.default")}</span></>}
          </li>
        ))}
      </ul>

      <h2>{t("me.permissions")}</h2>
      {me.permissions.length === 0 ? (
        <p className="muted">{t("me.no_permissions")}</p>
      ) : (
        <ul>{me.permissions.map((p) => <li key={p}><code>{p}</code></li>)}</ul>
      )}
    </>
  );
}
