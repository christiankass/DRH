import { notFound } from "next/navigation";
import { getTranslations, setRequestLocale } from "next-intl/server";
import { findNavItem } from "@/lib/navigation";

/** Modules prévus dans les lots suivants : page d'attente traduite. */
export default async function ComingSoonPage({ params }: { params: Promise<{ locale: string; module: string }> }) {
  const { locale, module } = await params;
  setRequestLocale(locale);
  const item = findNavItem(module);
  if (!item || item.available) notFound();
  const t = await getTranslations();

  return (
    <section className="card">
      <h1>{t(`nav.items.${item.key}`)}</h1>
      <p className="badge">{t("coming_soon.title")}</p>
      <p>{t("coming_soon.body", { module: `${t(`nav.items.${item.key}`)} (${item.module})`, lot: item.lot })}</p>
      <a className="button secondary" href={`/${locale}`}>{t("coming_soon.back")}</a>
    </section>
  );
}
