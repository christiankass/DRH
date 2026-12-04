import { getTranslations } from "next-intl/server";
import { CheckboxField, I18nField, SelectField, TextAreaField, TextField } from "@/components/forms/Fields";
import type { FieldDef, Item, RefOptions } from "@/lib/resources/types";

/** Valeur initiale d'un champ : l'objet lié {id} est ramené à son identifiant. */
function initial(item: Item | undefined, name: string): unknown {
  const v = item?.[name];
  if (v && typeof v === "object" && !Array.isArray(v) && "id" in (v as object) && !("fr" in (v as object)) && !("en" in (v as object))) {
    return (v as { id: string }).id;
  }
  if (v === undefined && name.endsWith("_id")) {
    const rel = item?.[name.slice(0, -3)];
    if (rel && typeof rel === "object" && "id" in (rel as object)) return (rel as { id: string }).id;
  }
  return v;
}

/** Champs d'un formulaire de ressource, d'après sa description. */
export async function ResourceFields({ fields, item, refs, creating = !item }: { fields: FieldDef[]; item?: Item; refs: RefOptions; creating?: boolean }) {
  const t = await getTranslations();
  const label = (name: string) => t(`res.fields.${name}`);
  const help = (f: FieldDef) => (f.help ? t(`res.help.${f.name}`) : undefined);
  const labels = { fr: t("forms.label_fr"), en: t("forms.label_en") };

  return (
    <div className="row2">
      {fields.filter((f) => creating || !("createOnly" in f && f.createOnly)).map((f) => {
        const wide = f.type === "i18n" || f.type === "i18n_textarea" || f.type === "textarea";
        const value = initial(item, f.name);
        const node = (() => {
          switch (f.type) {
            case "i18n":
            case "i18n_textarea":
              return <I18nField name={f.name} label={label(f.name)} labels={labels} required={f.required} multiline={f.type === "i18n_textarea"}
                defaultValue={value as { fr?: string; en?: string } | null} help={help(f)} />;
            case "textarea":
              return <TextAreaField name={f.name} label={label(f.name)} required={f.required} defaultValue={value as string | null} help={help(f)} />;
            case "checkbox":
              return (
                <div className="field">
                  <CheckboxField name={f.name} label={label(f.name)} defaultChecked={item ? Boolean(value) : f.defaultValue} />
                  {f.help && <p className="muted" style={{ margin: "0.25rem 0 0", fontSize: "0.9rem" }}>{help(f)}</p>}
                </div>
              );
            case "number":
              return <TextField name={f.name} type="number" label={label(f.name)} required={f.required} min={f.min} max={f.max} step={f.step}
                defaultValue={(value as number | undefined) ?? f.defaultValue} help={help(f)} />;
            case "date":
              return <TextField name={f.name} type="date" label={label(f.name)} required={f.required} defaultValue={value ? String(value).slice(0, 10) : undefined} help={help(f)} />;
            case "time":
              return <TextField name={f.name} type="time" label={label(f.name)} required={f.required} defaultValue={value ? String(value).slice(0, 5) : undefined} help={help(f)} />;
            case "datetime":
              return <TextField name={f.name} type="datetime-local" label={label(f.name)} required={f.required} defaultValue={value ? String(value).slice(0, 16) : undefined} help={help(f)} />;
            case "select":
              return <SelectField name={f.name} label={label(f.name)} required={f.required} help={help(f)}
                defaultValue={(value as string | undefined) ?? f.defaultValue}
                emptyLabel={f.required ? undefined : t("forms.none")}
                options={f.values.map((v) => ({ value: v, label: t(`res.options.${f.options}.${v}`) }))} />;
            case "reference": {
              const options = (refs[f.source] ?? []).filter((o) => !(f.exclude === "self" && o.value === item?.id));
              return <SelectField name={f.name} label={label(f.name)} required={f.required} defaultValue={value as string | null} help={help(f)}
                options={options} emptyLabel={f.required ? t("forms.choose") : t("forms.none")} />;
            }
            case "file":
              return (
                <div className="field">
                  <label htmlFor={`f-${f.name}`}>{label(f.name)}{f.required && <span aria-hidden="true"> *</span>}</label>
                  <input id={`f-${f.name}`} name={f.name} type="file" required={f.required} />
                </div>
              );
            default:
              return <TextField name={f.name} type={f.type === "email" ? "email" : "text"} label={label(f.name)} required={f.required} maxLength={f.max}
                defaultValue={value as string | null} help={help(f)} />;
          }
        })();
        return <div key={f.name} style={wide ? { gridColumn: "1 / -1" } : undefined}>{node}</div>;
      })}
    </div>
  );
}
