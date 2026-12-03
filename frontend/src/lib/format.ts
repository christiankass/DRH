/** Formats d'affichage selon la langue de l'interface. */
export function formatDateTime(value: string | null | undefined, locale: string): string {
  if (!value) return "—";
  return new Intl.DateTimeFormat(locale === "en" ? "en-GB" : "fr-FR", { dateStyle: "medium", timeStyle: "short", timeZone: "Africa/Kinshasa" }).format(new Date(value));
}

export function formatDate(value: string | null | undefined, locale: string): string {
  if (!value) return "—";
  return new Intl.DateTimeFormat(locale === "en" ? "en-GB" : "fr-FR", { dateStyle: "medium", timeZone: "UTC" }).format(new Date(value.slice(0, 10)));
}

export function formatNumber(value: number, locale: string): string {
  return new Intl.NumberFormat(locale === "en" ? "en-GB" : "fr-FR").format(value);
}

/** Montant dans sa devise (CDF, USD...). */
export function formatMoney(value: number, currency: string, locale: string): string {
  const loc = locale === "en" ? "en-GB" : "fr-FR";
  if (!currency) return new Intl.NumberFormat(loc, { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(value);
  try {
    return new Intl.NumberFormat(loc, { style: "currency", currency }).format(value);
  } catch {
    return `${new Intl.NumberFormat(loc, { minimumFractionDigits: 2 }).format(value)} ${currency}`;
  }
}

/** Taille de fichier lisible. */
export function formatBytes(bytes: number, locale: string): string {
  const units = ["o", "Ko", "Mo", "Go"];
  const unitsEn = ["B", "KB", "MB", "GB"];
  let v = bytes;
  let i = 0;
  while (v >= 1024 && i < units.length - 1) { v /= 1024; i++; }
  return `${formatNumber(Math.round(v * 10) / 10, locale)} ${(locale === "en" ? unitsEn : units)[i]}`;
}
