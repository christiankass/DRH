/**
 * Champs de formulaire accessibles (libellé relié, aide, saisie bilingue FR/EN).
 * Composants sans état, utilisables côté serveur comme côté client.
 */
type Base = { name: string; label: string; help?: string; required?: boolean; id?: string };

const idOf = (name: string, id?: string) => id ?? `f-${name.replace(/[^a-zA-Z0-9_-]/g, "-")}`;

export function TextField({
  name, label, help, required, id, type = "text", defaultValue, autoComplete, inputMode, min, max, step, maxLength, pattern,
}: Base & {
  type?: "text" | "email" | "password" | "number" | "date" | "time" | "datetime-local" | "month";
  defaultValue?: string | number | null;
  autoComplete?: string;
  inputMode?: "numeric" | "text" | "email";
  min?: number | string; max?: number | string; step?: number; maxLength?: number; pattern?: string;
}) {
  const fid = idOf(name, id);
  return (
    <div className="field">
      <label htmlFor={fid}>{label}{required && <span aria-hidden="true"> *</span>}</label>
      <input id={fid} name={name} type={type} required={required} defaultValue={defaultValue ?? undefined}
        autoComplete={autoComplete} inputMode={inputMode} min={min} max={max} step={step} maxLength={maxLength} pattern={pattern}
        aria-describedby={help ? `${fid}-help` : undefined} />
      {help && <p id={`${fid}-help`} className="muted" style={{ margin: "0.25rem 0 0", fontSize: "0.9rem" }}>{help}</p>}
    </div>
  );
}

export function TextAreaField({ name, label, help, required, id, defaultValue }: Base & { defaultValue?: string | null }) {
  const fid = idOf(name, id);
  return (
    <div className="field">
      <label htmlFor={fid}>{label}{required && <span aria-hidden="true"> *</span>}</label>
      <textarea id={fid} name={name} required={required} defaultValue={defaultValue ?? undefined} aria-describedby={help ? `${fid}-help` : undefined} />
      {help && <p id={`${fid}-help`} className="muted" style={{ margin: "0.25rem 0 0", fontSize: "0.9rem" }}>{help}</p>}
    </div>
  );
}

/** Libellé bilingue : deux champs <name>.fr et <name>.en ; au moins un est obligatoire. */
export function I18nField({
  name, label, labels, required, defaultValue, multiline,
}: Base & { labels: { fr: string; en: string }; defaultValue?: { fr?: string; en?: string } | null; multiline?: boolean }) {
  return (
    <fieldset>
      <legend>{label}{required && <span aria-hidden="true"> *</span>}</legend>
      <div className="row2">
        {(["fr", "en"] as const).map((lang) =>
          multiline ? (
            <TextAreaField key={lang} name={`${name}.${lang}`} label={labels[lang]} defaultValue={defaultValue?.[lang]} />
          ) : (
            <div className="field" key={lang}>
              <label htmlFor={idOf(`${name}.${lang}`)}>{labels[lang]}</label>
              <input id={idOf(`${name}.${lang}`)} name={`${name}.${lang}`} lang={lang} defaultValue={defaultValue?.[lang] ?? undefined} maxLength={255} />
            </div>
          ),
        )}
      </div>
    </fieldset>
  );
}

export function SelectField({
  name, label, help, required, id, options, defaultValue, emptyLabel,
}: Base & { options: { value: string; label: string }[]; defaultValue?: string | null; emptyLabel?: string }) {
  const fid = idOf(name, id);
  return (
    <div className="field">
      <label htmlFor={fid}>{label}{required && <span aria-hidden="true"> *</span>}</label>
      <select id={fid} name={name} required={required} defaultValue={defaultValue ?? ""} aria-describedby={help ? `${fid}-help` : undefined}>
        {emptyLabel !== undefined && <option value="">{emptyLabel}</option>}
        {options.map((o) => (
          <option key={o.value} value={o.value}>{o.label}</option>
        ))}
      </select>
      {help && <p id={`${fid}-help`} className="muted" style={{ margin: "0.25rem 0 0", fontSize: "0.9rem" }}>{help}</p>}
    </div>
  );
}

export function CheckboxField({ name, label, defaultChecked, id, value = "1" }: Base & { defaultChecked?: boolean; value?: string }) {
  const fid = idOf(`${name}-${value}`, id);
  return (
    <label className="inline" htmlFor={fid}>
      <input type="checkbox" id={fid} name={name} value={value} defaultChecked={defaultChecked} />
      {label}
    </label>
  );
}
