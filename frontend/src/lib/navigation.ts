/**
 * Menu de l'application. Chaque entrée déclare son module du cahier des charges, le lot qui
 * la livre et la permission requise (l'API reste juge en dernier ressort).
 * Les libellés sont des clés de traduction : nav.items.<key>.
 */
export type NavItem = {
  key: string;
  href: string;
  module?: string;
  lot: string;
  permission?: string;
  available?: boolean;
};

export type NavGroup = { key: string; items: NavItem[] };

export const navigation: NavGroup[] = [
  {
    key: "overview",
    items: [{ key: "dashboard", href: "/", lot: "L01", available: true }],
  },
  {
    key: "self",
    items: [
      { key: "me", href: "/me", lot: "L01", available: true },
      { key: "security", href: "/me/security", lot: "L01", available: true },
      { key: "my_file", href: "/my-file", module: "M03", lot: "L03", available: true },
      { key: "my_requests", href: "/my-requests", module: "M08", lot: "L06", available: true },
      { key: "my_approvals", href: "/my-approvals", lot: "L06", available: true },
      { key: "my_attendance", href: "/my-attendance", module: "M07", lot: "L05", available: true },
      { key: "my_payslips", href: "/my-payslips", module: "M09", lot: "L07", available: true },
      { key: "my_reviews", href: "/my-reviews", module: "M12", lot: "L11", available: true },
      { key: "my_missions", href: "/my-missions", module: "M13", lot: "L12", available: true },
    ],
  },
  {
    key: "hr",
    items: [
      { key: "employees", href: "/employees", module: "M03", lot: "L03", permission: "employees.view", available: true },
      { key: "recruitment", href: "/recruitment", module: "M04", lot: "L09", permission: "recruitment.view", available: true },
      { key: "contracts", href: "/contracts", module: "M05", lot: "L04", permission: "contracts.view", available: true },
      { key: "careers", href: "/careers", module: "M06", lot: "L04", permission: "careers.view", available: true },
      { key: "attendance", href: "/attendance", module: "M07", lot: "L05", permission: "attendance.view", available: true },
      { key: "leave", href: "/leave", module: "M08", lot: "L06", permission: "leave.view", available: true },
      { key: "training", href: "/training", module: "M11", lot: "L10", permission: "training.view", available: true },
      { key: "performance", href: "/performance", module: "M12", lot: "L11", permission: "performance.view", available: true },
      { key: "missions", href: "/missions", module: "M13", lot: "L12", permission: "missions.view", available: true },
      { key: "discipline", href: "/discipline", module: "M14", lot: "L11", permission: "discipline.view", available: true },
      { key: "exits", href: "/exits", module: "M15", lot: "L12", permission: "exits.view", available: true },
      { key: "documents", href: "/documents", module: "M16", lot: "L03", permission: "documents.view", available: true },
    ],
  },
  {
    key: "payroll",
    items: [
      { key: "payroll", href: "/payroll", module: "M09", lot: "L07", permission: "payroll.view", available: true },
      { key: "benefits", href: "/benefits", module: "M10", lot: "L07", permission: "benefits.view", available: true },
    ],
  },
  {
    key: "steering",
    items: [{ key: "reports", href: "/reports", module: "M17", lot: "L13", permission: "reports.view", available: true }],
  },
  {
    key: "admin",
    items: [
      { key: "organization", href: "/organization", module: "M02", lot: "L02", permission: "organizations.view", available: true },
      { key: "users", href: "/users", module: "M01", lot: "L01", permission: "users.view", available: true },
      { key: "roles", href: "/roles", module: "M01", lot: "L01", permission: "users.view", available: true },
      { key: "settings", href: "/settings", module: "M01", lot: "L03", permission: "settings.manage", available: true },
      { key: "audit", href: "/audit", module: "M18", lot: "L14", permission: "audit.view", available: true },
    ],
  },
];

/** Entrée de menu correspondant à un segment d'URL (pages « module à venir »). */
export function findNavItem(slug: string): NavItem | undefined {
  return navigation.flatMap((g) => g.items).find((i) => i.href === `/${slug}`);
}
