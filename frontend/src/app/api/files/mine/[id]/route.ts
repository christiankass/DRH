import { proxyDownload } from "@/lib/download";

/** Téléchargement d'un de mes documents (portail agent). */
export async function GET(req: Request, { params }: { params: Promise<{ id: string }> }) {
  const { id } = await params;
  return proxyDownload(req, `/me/documents/${encodeURIComponent(id)}/download`);
}
