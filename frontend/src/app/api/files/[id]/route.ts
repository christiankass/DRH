import { proxyDownload } from "@/lib/download";

/** Téléchargement d'un document : relais de l'API (le jeton ne quitte pas le serveur). */
export async function GET(req: Request, { params }: { params: Promise<{ id: string }> }) {
  const { id } = await params;
  return proxyDownload(req, `/documents/${encodeURIComponent(id)}/download`);
}
