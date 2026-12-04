import { proxyDownload } from "@/lib/download";

/** Fichier de paiement d'un lot (CSV pour la banque ou l'opérateur), relayé depuis l'API. */
export async function GET(req: Request, { params }: { params: Promise<{ id: string }> }) {
  const { id } = await params;
  return proxyDownload(req, `/payment-batches/${encodeURIComponent(id)}/export`);
}
