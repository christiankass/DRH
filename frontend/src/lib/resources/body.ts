import type { FieldDef, ResourceDef } from "./types";

const str = (form: FormData, n: string) => {
  const v = form.get(n);
  return typeof v === "string" && v.trim() !== "" ? v.trim() : null;
};

/** Valeur d'un champ du formulaire, au format attendu par l'API (undefined : non envoyé). */
export function fieldValue(f: FieldDef, form: FormData, creating: boolean): unknown {
  if ("createOnly" in f && f.createOnly && !creating) return undefined;
  switch (f.type) {
    case "i18n":
    case "i18n_textarea": {
      const fr = str(form, `${f.name}.fr`);
      const en = str(form, `${f.name}.en`);
      return fr || en ? { ...(fr ? { fr } : {}), ...(en ? { en } : {}) } : null;
    }
    case "checkbox":
      return form.get(f.name) === "1";
    case "number": {
      const v = str(form, f.name);
      return v === null ? (creating ? undefined : null) : Number(v.replace(",", "."));
    }
    case "datetime": {
      const v = str(form, f.name);
      // Heure locale sans fuseau : l'API l'interprète dans le fuseau de l'institution.
      return v;
    }
    case "file":
      return undefined;
    default:
      return str(form, f.name);
  }
}

/** Corps JSON envoyé à l'API à partir des champs du formulaire. */
export function bodyFromFields(fields: FieldDef[], form: FormData, creating: boolean): Record<string, unknown> {
  const out: Record<string, unknown> = {};
  for (const f of fields) {
    const v = fieldValue(f, form, creating);
    if (v !== undefined) out[f.name] = v;
  }
  return out;
}

export function bodyFrom(def: ResourceDef, form: FormData, creating: boolean) {
  return bodyFromFields(def.fields, form, creating);
}
