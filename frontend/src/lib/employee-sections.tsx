import type { EmployeeDetail } from "./employees";
import type { Me } from "./types";

/**
 * Sections du dossier agent apportées par les autres modules (contrats, carrière, congés,
 * présences, formations...). Chaque lot ajoute la sienne ici.
 */
export type EmployeeSection = {
  key: string;
  permission: string;
  render: (ctx: { employee: EmployeeDetail; locale: string; me: Me }) => Promise<React.ReactNode>;
};

export const employeeSections: EmployeeSection[] = [];
