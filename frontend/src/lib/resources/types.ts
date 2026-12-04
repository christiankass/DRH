/**
 * Description déclarative des ressources simples des modules métier (référentiels, fiches) :
 * champs des formulaires, colonnes des listes, filtres et corps envoyés à l'API.
 * Les libellés sont des clés de traduction partagées : res.fields.<name>, res.options.<set>.<value>,
 * res.tabs.<module>.<resource>, res.intro.<module>.<resource>.
 */
export type OptionSource =
  | "departments" | "sites" | "positions" | "job-grades" | "job-categories" | "unit-types" | "provinces"
  | "employees" | "document-types" | "contract-types" | "work-schedules" | "work-shifts" | "teams" | "leave-types"
  | "salary-grids" | "payroll-components" | "payroll-periods" | "benefit-plans" | "recruitment-offers" | "recruitment-plans" | "recruitment-needs" | "candidates" | "applications" | "competencies"
  | "training-programs" | "training-sessions" | "performance-cycles" | "missions" | "mission-participants" | "attendance-devices" | "edge-nodes" | "roles" | "currencies" | "workflow-definitions"
  | `ref:${string}` | `code:${string}`;

export type FieldDef =
  | { name: string; type: "text" | "textarea" | "email"; required?: boolean; max?: number; createOnly?: boolean; help?: boolean }
  | { name: string; type: "date" | "time" | "datetime"; required?: boolean; createOnly?: boolean; help?: boolean }
  | { name: string; type: "number"; required?: boolean; min?: number; max?: number; step?: number; defaultValue?: number; createOnly?: boolean; help?: boolean }
  | { name: string; type: "i18n" | "i18n_textarea"; required?: boolean; help?: boolean }
  | { name: string; type: "checkbox"; defaultValue?: boolean; help?: boolean }
  /** Liste fixe : valeurs traduites par res.options.<options>.<valeur>. */
  | { name: string; type: "select"; options: string; values: readonly string[]; required?: boolean; defaultValue?: string; createOnly?: boolean; help?: boolean }
  /** Liste issue d'une autre ressource (ou d'une liste de valeurs « ref:<domaine> »). */
  | { name: string; type: "reference"; source: OptionSource; required?: boolean; createOnly?: boolean; exclude?: "self"; help?: boolean }
  /** Fichier (multipart) : création seulement. */
  | { name: string; type: "file"; required?: boolean; help?: boolean };

export type ColumnDef = {
  key: string;
  kind?: "text" | "i18n" | "badge" | "bool" | "number" | "money" | "ref" | "date" | "datetime" | "employee";
  options?: string;
  /** Libellé : res.fields.<label ?? key>. */
  label?: string;
};

export type FilterDef =
  | { name: string; type: "select"; options: string; values: readonly string[] }
  | { name: string; type: "reference"; source: OptionSource }
  | { name: string; type: "text" | "date" }
  | { name: string; type: "checkbox" };

/** Action métier sur une fiche (POST <api>/<id>/<path>), visible selon le statut. */
export type ItemAction = {
  key: string;
  path: string;
  permission: string;
  /** Statuts (champ status) pour lesquels l'action est proposée. */
  when?: readonly string[];
  danger?: boolean;
  confirm?: boolean;
  fields?: FieldDef[];
};

export type ResourceDef = {
  key: string;
  api: string;
  /** Champ portant le libellé affiché (name, title, label...). */
  label: string;
  view: string;
  manage: string;
  fields: FieldDef[];
  columns: ColumnDef[];
  filters?: FilterDef[];
  actions?: ItemAction[];
  /** Création possible depuis la liste (false : ressource alimentée par une autre action). */
  creatable?: boolean;
  /** Modification après création (false : fiche en lecture seule, actions uniquement). */
  editable?: boolean;
  deletable?: boolean;
  /** Corps envoyé en multipart (dépôt de fichier). */
  multipart?: boolean;
  perPage?: number;
};

export type ModuleDef = {
  /** Segment d'URL du module (/<key>). */
  key: string;
  view: string;
  /** Onglets propres au module, avant les ressources génériques ({key, href relatif, permission}). */
  pages?: { key: string; href: string; permission?: string }[];
  resources: ResourceDef[];
};

export type Option = { value: string; label: string };
export type RefOptions = Partial<Record<string, Option[]>>;
export type Item = Record<string, unknown> & { id: string };
