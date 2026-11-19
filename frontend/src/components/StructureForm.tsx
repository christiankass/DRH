import { getTranslations } from "next-intl/server";
import { CheckboxField, I18nField, SelectField, TextAreaField, TextField } from "@/components/forms/Fields";
import type { ResourceDef } from "@/lib/structure";
import type { StructureItem } from "@/lib/types";

export type RefOptions = Partial<Record<string, { value: string; label: string }[]>>;

/** Champs d'un référentiel de structure, d'après sa description (lib/structure.ts). */
export async function StructureFields({ def, item, refs }: { def: ResourceDef; item?: StructureItem; refs: RefOptions }) {
  const t = await getTranslations();
  const label = (name: string) => t(`structure.fields.${name}`);
  const labels = { fr: t("forms.label_fr"), en: t("forms.label_en") };
  const value = (name: string) => item?.[name];

  return (
    <div className="row2">
      {def.fields.map((f) => {
        const wide = f.type === "i18n" || f.type === "i18n_textarea" || f.type === "textarea";
        const node = (() => {
          switch (f.type) {
            case "i18n":
            case "i18n_textarea":
              return <I18nField name={f.name} label={label(f.name)} labels={labels} required={f.required} multiline={f.type === "i18n_textarea"}
                defaultValue={value(f.name) as { fr?: string; en?: string } | null} />;
            case "textarea":
              return <TextAreaField name={f.name} label={label(f.name)} defaultValue={value(f.name) as string | null} />;
            case "checkbox":
              return (
                <div className="field">
                  <CheckboxField name={f.name} label={label(f.name)} defaultChecked={item ? Boolean(value(f.name)) : f.defaultValue} />
                </div>
              );
            case "number":
              return <TextField name={f.name} type="number" label={label(f.name)} required={f.required} min={f.min} max={f.max}
                defaultValue={(value(f.name) as number | undefined) ?? f.defaultValue} />;
            case "date":
              return <TextField name={f.name} type="date" label={label(f.name)} defaultValue={(value(f.name) as string | undefined) ?? undefined} />;
            case "select":
              return <SelectField name={f.name} label={label(f.name)} required={f.required}
                defaultValue={(value(f.name) as string | undefined) ?? f.defaultValue}
                options={f.values.map((v) => ({ value: v, label: t(`structure.options.${f.options}.${v}`) }))} />;
            case "reference": {
              const options = (refs[f.resource] ?? []).filter((o) => !(f.exclude === "self" && o.value === item?.id));
              return <SelectField name={f.name} label={label(f.name)} required={f.required} defaultValue={value(f.name) as string | null}
                options={options} emptyLabel={f.required ? t("forms.choose") : t("forms.none")} />;
            }
            default:
              return <TextField name={f.name} label={label(f.name)} required={f.required} maxLength={f.max}
                defaultValue={value(f.name) as string | null} />;
          }
        })();
        return <div key={f.name} style={wide ? { gridColumn: "1 / -1" } : undefined}>{node}</div>;
      })}
    </div>
  );
}
