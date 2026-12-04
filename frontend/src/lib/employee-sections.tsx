import { CareerSection } from "@/components/CareerSection";
import { TrainingSection } from "@/components/TrainingSection";
import { ExitSection, MissionsSection } from "@/components/missions/EmployeeSections";
import { DisciplineSection, PerformanceSection } from "@/components/performance/EmployeeSections";
import type { EmployeeDetail } from "./employees";
import { can } from "./session-utils";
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

export const employeeSections: EmployeeSection[] = [
  {
    key: "career",
    permission: "employees.view",
    render: async ({ employee, locale, me }) => (
      <CareerSection employeeId={employee.id} locale={locale} withContracts={can(me, "contracts.view")} withEvents={can(me, "careers.view")} />
    ),
  },
  {
    key: "training",
    permission: "training.view",
    render: async ({ employee, locale }) => <TrainingSection employeeId={employee.id} locale={locale} />,
  },
  {
    key: "performance",
    permission: "performance.view",
    render: async ({ employee, locale }) => <PerformanceSection employeeId={employee.id} locale={locale} />,
  },
  {
    key: "discipline",
    permission: "discipline.view",
    render: async ({ employee, locale }) => <DisciplineSection employeeId={employee.id} locale={locale} />,
  },
  {
    key: "missions",
    permission: "missions.view",
    render: async ({ employee, locale }) => <MissionsSection employeeId={employee.id} locale={locale} />,
  },
  {
    key: "exits",
    permission: "exits.view",
    render: async ({ employee, locale }) => <ExitSection employeeId={employee.id} locale={locale} />,
  },
];
