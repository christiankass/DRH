"use client";

/** Impression du bulletin (ou enregistrement en PDF depuis la boîte d'impression du navigateur). */
export function PrintButton({ label }: { label: string }) {
  return <button type="button" className="button secondary no-print" onClick={() => window.print()}>{label}</button>;
}
