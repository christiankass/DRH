import { proxyDownload } from "@/lib/download";

/** Fichier d'un export de données (CSV), relayé depuis l'API ; lien à usage unique. */
export async function GET(req: Request, { params }: { params: Promise<{ id: string }> }) {
  const { id } = await params;
  return proxyDownload(req, `/data-exports/${encodeURIComponent(id)}/download`);
}
