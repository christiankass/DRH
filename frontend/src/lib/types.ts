export type I18nText = { fr?: string; en?: string };

export type User = {
  id: string;
  email: string;
  display_name: string;
  locale: "fr" | "en";
  is_platform_admin: boolean;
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
  organization: OrganizationSummary;
  organizations: OrganizationSummary[];
  permissions: string[];
};
