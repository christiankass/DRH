import "server-only";
import { apiDownload } from "./api";

/** Relaie un fichier de l'API vers le navigateur (en-têtes de téléchargement conservés). */
export async function proxyDownload(req: Request, path: string): Promise<Response> {
  const locale = new URL(req.url).searchParams.get("locale") === "en" ? "en" : "fr";
  const res = await apiDownload(path, locale);
  if (!res.ok || !res.body) {
    return new Response(res.status === 403 ? "Forbidden" : res.status === 404 ? "Not found" : "Error", { status: res.status || 502 });
  }
  const headers = new Headers({ "Cache-Control": "private, no-store" });
  for (const h of ["content-type", "content-disposition", "content-length", "x-checksum-sha256"]) {
    const v = res.headers.get(h);
    if (v) headers.set(h, v);
  }
  return new Response(res.body, { status: 200, headers });
}
