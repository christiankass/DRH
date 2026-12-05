export type I18nText = { fr?: string; en?: string };

export type User = {
  id: string;
  email: string;
  display_name: string;
  locale: "fr" | "en";
  is_platform_admin: boolean;
  mfa_enabled?: boolean;
};

export type OrganizationSummary = {
  id: string;
  code: string;
  acronym: string;
  name: I18nText;
  name_display: string;
  is_default?: boolean;
};

export type Me = {
  user: User;
  /** null : compte sans institution active (administrateur national sans rattachement). */
  organization: OrganizationSummary | null;
  organizations: OrganizationSummary[];
  permissions: string[];
  /** Permissions sensibles accordées mais inactives tant que la vérification en deux étapes n'est pas activée. */
  permissions_pending_mfa?: string[];
  mfa_setup_required?: boolean;
};

/** Réponse paginée de l'API. */
export type Paginated<T> = {
  data: T[];
  meta: { current_page: number; last_page: number; per_page: number; total: number };
};

/** État renvoyé par une action de formulaire. */
export type FormState = {
  ok?: boolean;
  code?: string;
  message?: string;
  errors?: Record<string, string[]>;
  /** Données propres à l'action (ex. codes de secours). */
  data?: Record<string, unknown>;
};

export type RoleAssignment = {
  id: string;
  role_id: string;
  role_code: string;
  role_name_display: string;
  scope_type: "organization" | "site" | "department" | "self";
  scope_id: string | null;
  valid_from: string | null;
  valid_to: string | null;
};

export type AdminUser = {
  id: string;
  email: string;
  display_name: string;
  locale: "fr" | "en";
  status: "invited" | "active" | "locked" | "disabled";
  membership_status: "active" | "suspended" | "revoked";
  member_since: string | null;
  mfa_enabled: boolean;
  is_platform_admin: boolean;
  last_login_at: string | null;
  assignments: RoleAssignment[];
  recent_logins?: { occurred_at: string; success: boolean; failure_reason: string | null; ip_address: string | null; mfa_used: boolean }[];
};

export type Role = {
  id: string;
  code: string;
  name: I18nText;
  name_display: string;
  is_template: boolean;
  is_system: boolean;
  permissions: string[];
  sensitive_permissions: string[];
  assignments_count: number;
};

export type PermissionInfo = { code: string; module: string; name: I18nText; name_display: string; is_sensitive: boolean };

/** Élément générique d'un référentiel de structure (sites, unités, grades, postes...). */
export type StructureItem = Record<string, unknown> & { id: string; code: string };

export type DepartmentNode = StructureItem & {
  name_display: string;
  org_unit_type: { id: string; code: string; name_display: string; hierarchy_level: number } | null;
  is_active: boolean;
  positions_count: number;
  budgeted_headcount: number;
  occupied_headcount: number;
  head_position: { id: string; title_display: string } | null;
  children: DepartmentNode[];
};
