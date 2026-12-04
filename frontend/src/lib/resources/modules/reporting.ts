import type { ModuleDef } from "../types";

/** Lot L13 : tableaux de bord et exports contrôlés (M17). Pages propres, sans ressource générique. */
export const reportingModules: ModuleDef[] = [
  {
    key: "reports",
    view: "reports.view",
    pages: [
      { key: "overview", href: "" },
      { key: "workforce", href: "workforce" },
      { key: "positions", href: "positions" },
      { key: "attendance", href: "attendance" },
      { key: "retirements", href: "retirements" },
      { key: "exports", href: "exports", permission: "reports.export" },
    ],
    resources: [],
  },
];
