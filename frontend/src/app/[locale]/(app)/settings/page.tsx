import { getTranslations, setRequestLocale } from "next-intl/server";
import { ActionForm } from "@/components/forms/ActionForm";
import { CheckboxField, SelectField, TextField } from "@/components/forms/Fields";
import { forbidden } from "@/components/Forbidden";
import { RdcDefaults, type RdcCatalog } from "@/components/settings/RdcDefaults";
import { api } from "@/lib/api";
import { formatDate } from "@/lib/format";
import { saveSetting } from "@/lib/settings-actions";
import { can, getSession } from "@/lib/session";

type Setting = { key: string; type: string; module: string; value: unknown; valid_from: string | null; history: { value: unknown; valid_from: string; valid_to: string | null; description: string | null }[] };

export async function generateMetadata({ params }: { params: Promise<{ locale: string }> }) {
  const { locale } = await params;
  return { title: (await getTranslations({ locale, namespace: "nav.items" }))("settings") };
}

/** Paramètres versionnés de l'institution (M01) : âge de retraite, tolérance de retard... */
export default async function SettingsPage({ params }: { params: Promise<{ locale: string }> }) {
  const { locale } = await params;
  setRequestLocale(locale);
  const session = await getSession(locale);
  if (session.status !== "ok") return null;
  if (!can(session.me, "settings.manage")) return forbidden(locale);
  const t = await getTranslations();
  const [{ data }, { data: catalog }] = await Promise.all([
    api<{ data: Setting[] }>("/settings", { locale }),
    api<{ data: RdcCatalog }>("/settings/rdc-defaults", { locale }),
  ]);
  const today = new Date().toISOString().slice(0, 10);
  const groups = [...new Set(data.map((s) => s.module))];

  return (
    <div className="stack">
      <h1>{t("nav.items.settings")}</h1>
      <p className="muted">{t("settings.intro")}</p>
      <RdcDefaults locale={locale} catalog={catalog} />
      {groups.map((module) => (
        <section key={module} className="stack">
          <h2>{t(`settings.modules.${module}`)}</h2>
          {data.filter((s) => s.module === module).map((s) => (
            <details key={s.key} className="panel">
              <summary>
                <strong>{t(`settings.keys.${s.key.replace(/\./g, "_")}.label`)}</strong>{" — "}
                {s.value === null ? <span className="muted">{t("settings.not_set")}</span> : <span>{String(s.value)} <span className="muted">({t("settings.since", { date: formatDate(s.valid_from, locale) })})</span></span>}
              </summary>
              <p className="muted">{t(`settings.keys.${s.key.replace(/\./g, "_")}.help`)}</p>
              <ActionForm action={saveSetting.bind(null, locale, s.key, s.type)} submitLabel={t("forms.save")} successMessage={t("forms.saved")}>
                <div className="row2">
                  {s.type === "boolean" ? (
                    <div className="field"><CheckboxField name="value" label={t("settings.value")} defaultChecked={Boolean(s.value)} /></div>
                  ) : s.type === "locale" ? (
                    <SelectField name="value" label={t("settings.value")} defaultValue={s.value as string | null} emptyLabel={t("forms.none")}
                      options={["fr", "en"].map((l) => ({ value: l, label: t(`locales.${l}`) }))} />
                  ) : (
                    <TextField name="value" label={t("settings.value")} type={s.type === "integer" || s.type === "decimal" ? "number" : s.type === "time" ? "time" : "text"}
                      step={s.type === "decimal" ? 0.01 : undefined} defaultValue={s.value as string | number | null} />
                  )}
                  <TextField name="valid_from" type="date" label={t("settings.valid_from")} defaultValue={today} required />
                </div>
              </ActionForm>
              {s.history.length > 0 && (
                <table className="data" style={{ marginTop: "1rem" }}>
                  <thead><tr><th scope="col">{t("settings.value")}</th><th scope="col">{t("settings.valid_from")}</th><th scope="col">{t("settings.valid_to")}</th><th scope="col">{t("settings.description")}</th></tr></thead>
                  <tbody>
                    {s.history.map((h) => (
                      <tr key={h.valid_from}><td>{String(h.value)}</td><td>{formatDate(h.valid_from, locale)}</td><td>{formatDate(h.valid_to, locale)}</td><td>{h.description ?? "—"}</td></tr>
                    ))}
                  </tbody>
                </table>
              )}
            </details>
          ))}
        </section>
      ))}
      <p><a className="button secondary" href={`/${locale}/settings/reference-values`}>{t("res.tabs.settings.reference-values")}</a></p>
    </div>
  );
}
