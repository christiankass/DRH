import { notFound } from "next/navigation";
import { getTranslations, setRequestLocale } from "next-intl/server";
import { DocumentTable, type DocumentRow } from "@/components/DocumentTable";
import { ActionForm } from "@/components/forms/ActionForm";
import { CheckboxField, SelectField, TextField } from "@/components/forms/Fields";
import { forbidden } from "@/components/Forbidden";
import { tryApi } from "@/lib/data";
import { formatBytes, formatDate, formatDateTime } from "@/lib/format";
import { postTo, uploadTo } from "@/lib/resource-actions";
import { can, getSession } from "@/lib/session";

type Detail = DocumentRow & { checksum_sha256: string; language: string | null; archived_at: string | null; previous_versions: DocumentRow[] };

/** Fiche d'un document : versions, nouvelle version, métadonnées, archivage. */
export default async function DocumentPage({ params }: { params: Promise<{ locale: string; id: string }> }) {
  const { locale, id } = await params;
  setRequestLocale(locale);
  const session = await getSession(locale);
  if (session.status !== "ok") return null;
  if (!can(session.me, "documents.view")) return forbidden(locale);
  const t = await getTranslations();
  const res = await tryApi<{ data: Detail }>(`/documents/${encodeURIComponent(id)}`, locale);
  if (!res) notFound();
  const d = res.data;
  const manage = can(session.me, "documents.manage");
  const path = `/${locale}/documents`;
  const metaFields = JSON.stringify([
    { name: "title", type: "text" }, { name: "issued_on", type: "date" }, { name: "expires_on", type: "date" },
    { name: "is_visible_to_employee", type: "checkbox" }, { name: "language", type: "text" },
  ]);

  return (
    <div className="stack" style={{ maxWidth: 1000 }}>
      <p><a href={path}>← {t("nav.items.documents")}</a></p>
      <div className="page-head">
        <h1>{d.title} <span className="muted">v{d.version}</span></h1>
        <span className="badge">{t(`documents.status.${d.status}`)}</span>
      </div>
      <section className="card">
        <dl className="props">
          <dt>{t("documents.type")}</dt><dd>{d.document_type?.name_display ?? "—"}</dd>
          <dt>{t("documents.employee")}</dt><dd>{d.employee ? <a href={`/${locale}/employees/${d.employee.id}`}>{d.employee.full_name} ({d.employee.employee_number})</a> : "—"}</dd>
          <dt>{t("documents.file")}</dt><dd>{d.original_filename} · {formatBytes(d.size_bytes, locale)} · <a href={`/api/files/${d.id}?locale=${locale}`} download>{t("documents.download")}</a></dd>
          <dt>{t("documents.issued_on")}</dt><dd>{formatDate(d.issued_on, locale)}</dd>
          <dt>{t("documents.expires_on")}</dt><dd>{formatDate(d.expires_on, locale)}</dd>
          <dt>{t("documents.confidentiality_label")}</dt><dd>{t(`documents.confidentiality.${d.confidentiality}`)}</dd>
          <dt>{t("documents.visible_to_employee")}</dt><dd>{d.is_visible_to_employee ? t("res.yes") : t("res.no")}</dd>
          <dt>{t("documents.checksum")}</dt><dd><code style={{ wordBreak: "break-all" }}>{d.checksum_sha256}</code></dd>
          <dt>{t("documents.uploaded_at")}</dt><dd>{formatDateTime(d.created_at, locale)}</dd>
        </dl>
      </section>

      {manage && d.status === "active" && (
        <>
          <details className="panel">
            <summary>{t("documents.new_version")}</summary>
            <p className="muted">{t("documents.new_version_intro")}</p>
            <ActionForm action={uploadTo.bind(null, locale, `/documents/${d.id}/versions`, path)} submitLabel={t("documents.upload")} successMessage={t("documents.uploaded")}>
              <div className="row2">
                <div className="field"><label htmlFor="v-file">{t("documents.file")} *</label><input id="v-file" name="file" type="file" required /></div>
                <TextField name="issued_on" type="date" label={t("documents.issued_on")} />
                <TextField name="expires_on" type="date" label={t("documents.expires_on")} />
              </div>
            </ActionForm>
          </details>
          <details className="panel">
            <summary>{t("res.edit")}</summary>
            <ActionForm action={postTo.bind(null, locale, "PATCH", `/documents/${d.id}`, metaFields, path)} submitLabel={t("forms.save")} successMessage={t("forms.saved")}>
              <div className="row2">
                <TextField name="title" label={t("documents.title_col")} defaultValue={d.title} required />
                <TextField name="issued_on" type="date" label={t("documents.issued_on")} defaultValue={d.issued_on} />
                <TextField name="expires_on" type="date" label={t("documents.expires_on")} defaultValue={d.expires_on} />
                <SelectField name="language" label={t("documents.language")} emptyLabel={t("forms.none")} defaultValue={d.language} options={["fr", "en"].map((l) => ({ value: l, label: t(`locales.${l}`) }))} />
                <div className="field"><CheckboxField name="is_visible_to_employee" label={t("documents.visible_to_employee")} defaultChecked={d.is_visible_to_employee} /></div>
              </div>
            </ActionForm>
          </details>
          <section>
            <h2>{t("documents.archive")}</h2>
            <p className="muted">{t("documents.archive_intro")}</p>
            <ActionForm action={postTo.bind(null, locale, "POST", `/documents/${d.id}/archive`, "[]", path)} submitLabel={t("documents.archive")} confirm={t("res.confirm")} danger />
          </section>
        </>
      )}

      {d.previous_versions.length > 0 && (
        <section>
          <h2>{t("documents.previous_versions")}</h2>
          <DocumentTable docs={d.previous_versions} locale={locale} showEmployee={false} />
        </section>
      )}
    </div>
  );
}
