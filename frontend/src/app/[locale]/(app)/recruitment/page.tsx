import { redirect } from "next/navigation";
import { modules } from "@/lib/resources/registry";

/** Le module s'ouvre sur sa première ressource. */
export default async function Page({ params }: { params: Promise<{ locale: string }> }) {
  const { locale } = await params;
  redirect(`/${locale}/recruitment/${modules["recruitment"].resources[0].key}`);
}
