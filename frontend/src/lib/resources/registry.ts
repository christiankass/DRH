import type { ModuleDef, ResourceDef } from "./types";
import { auditModules } from "./modules/audit";
import { attendanceModules } from "./modules/attendance";
import { careerModules } from "./modules/career";
import { leaveModules } from "./modules/leave";
import { missionModules } from "./modules/missions";
import { payrollModules } from "./modules/payroll";
import { performanceModules } from "./modules/performance";
import { personnelModules } from "./modules/personnel";
import { recruitmentModules } from "./modules/recruitment";
import { reportingModules } from "./modules/reporting";
import { trainingModules } from "./modules/training";

/**
 * Modules métier décrits de façon déclarative. Chaque lot ajoute son fichier dans ./modules.
 * L'URL d'une ressource générique est /<module>/<ressource> ; d'une fiche /<module>/<ressource>/<id>.
 */
export const modules: Record<string, ModuleDef> = Object.fromEntries(
  [...personnelModules, ...careerModules, ...attendanceModules, ...leaveModules, ...payrollModules, ...recruitmentModules, ...trainingModules, ...performanceModules, ...missionModules, ...reportingModules, ...auditModules].map((m) => [m.key, m]),
);

export function findModule(key: string): ModuleDef | undefined {
  return modules[key];
}

export function findResource(moduleKey: string, resourceKey: string): ResourceDef | undefined {
  return modules[moduleKey]?.resources.find((r) => r.key === resourceKey);
}
