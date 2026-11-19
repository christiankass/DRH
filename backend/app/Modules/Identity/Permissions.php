<?php

namespace App\Modules\Identity;

/**
 * Catalogue des permissions, défini par le code (les rôles qui les regroupent sont, eux,
 * configurables en base, §10 du cahier des charges). Synchronisé par PermissionSeeder.
 *
 * Format : code => [module, libellé FR, libellé EN, sensible]
 * « sensible » : paie, discipline, données personnelles (MFA exigée, consultation journalisée).
 */
final class Permissions
{
    /** @return array<string, array{0: string, 1: string, 2: string, 3: bool}> */
    public static function catalog(): array
    {
        return [
            // M01 Administration
            'users.view' => ['M01', 'Consulter les utilisateurs', 'View users', false],
            'users.manage' => ['M01', 'Gérer les utilisateurs et leurs rôles', 'Manage users and their roles', true],
            'roles.manage' => ['M01', 'Gérer les rôles et permissions', 'Manage roles and permissions', true],
            'settings.manage' => ['M01', 'Gérer les paramètres de l\'institution', 'Manage institution settings', false],
            // M02 Organisations
            'organizations.view' => ['M02', 'Consulter l\'institution et son organigramme', 'View the institution and its org chart', false],
            'organizations.manage' => ['M02', 'Gérer l\'organigramme, les sites et les postes', 'Manage the org chart, sites and positions', false],
            // M03 Personnel
            'employees.view' => ['M03', 'Consulter les dossiers agents', 'View staff records', false],
            'employees.manage' => ['M03', 'Créer et modifier les dossiers agents', 'Create and update staff records', false],
            'employees.view_sensitive' => ['M03', 'Consulter les données personnelles sensibles', 'View sensitive personal data', true],
            // M04 Recrutement
            'recruitment.view' => ['M04', 'Consulter le recrutement', 'View recruitment', false],
            'recruitment.manage' => ['M04', 'Gérer le recrutement', 'Manage recruitment', false],
            // M05-M06 Contrats et carrières
            'contracts.view' => ['M05', 'Consulter les contrats et statuts', 'View contracts and statuses', false],
            'contracts.manage' => ['M05', 'Gérer les contrats et statuts', 'Manage contracts and statuses', false],
            'careers.view' => ['M06', 'Consulter les carrières', 'View careers', false],
            'careers.manage' => ['M06', 'Gérer affectations, mutations et promotions', 'Manage assignments, transfers and promotions', false],
            'careers.approve' => ['M06', 'Valider les actes de carrière', 'Approve career events', false],
            // M07 Présences
            'attendance.view' => ['M07', 'Consulter les présences', 'View attendance', false],
            'attendance.manage' => ['M07', 'Gérer horaires et plannings', 'Manage schedules and rosters', false],
            'attendance.adjust' => ['M07', 'Saisir et valider les corrections de présence', 'Enter and approve attendance adjustments', false],
            // M08 Congés
            'leave.view' => ['M08', 'Consulter les congés', 'View leave', false],
            'leave.manage' => ['M08', 'Gérer les types et soldes de congés', 'Manage leave types and balances', false],
            'leave.approve' => ['M08', 'Valider les demandes de congé', 'Approve leave requests', false],
            // M09-M10 Paie et avantages
            'payroll.view' => ['M09', 'Consulter la paie', 'View payroll', true],
            'payroll.prepare' => ['M09', 'Préparer et calculer la paie', 'Prepare and calculate payroll', true],
            'payroll.approve' => ['M09', 'Valider la paie', 'Approve payroll', true],
            'payroll.close' => ['M09', 'Clôturer la paie et lancer les paiements', 'Close payroll and issue payments', true],
            'payroll.configure' => ['M09', 'Paramétrer grilles, rubriques et règles', 'Configure grids, components and rules', true],
            'benefits.view' => ['M10', 'Consulter les avantages sociaux', 'View benefits', true],
            'benefits.manage' => ['M10', 'Gérer les avantages sociaux', 'Manage benefits', true],
            // M11-M15
            'training.view' => ['M11', 'Consulter les formations', 'View training', false],
            'training.manage' => ['M11', 'Gérer les formations et compétences', 'Manage training and skills', false],
            'performance.view' => ['M12', 'Consulter les évaluations', 'View performance reviews', false],
            'performance.manage' => ['M12', 'Gérer les campagnes d\'évaluation', 'Manage review cycles', false],
            'missions.view' => ['M13', 'Consulter les missions', 'View missions', false],
            'missions.manage' => ['M13', 'Gérer les ordres de mission', 'Manage mission orders', false],
            'missions.approve' => ['M13', 'Valider les missions', 'Approve missions', false],
            'discipline.view' => ['M14', 'Consulter les dossiers disciplinaires', 'View disciplinary cases', true],
            'discipline.manage' => ['M14', 'Gérer la discipline et les distinctions', 'Manage discipline and awards', true],
            'exits.view' => ['M15', 'Consulter les départs et retraites', 'View exits and retirements', false],
            'exits.manage' => ['M15', 'Gérer les départs et retraites', 'Manage exits and retirements', false],
            // M16-M18
            'documents.view' => ['M16', 'Consulter les documents', 'View documents', false],
            'documents.manage' => ['M16', 'Gérer les documents et modèles', 'Manage documents and templates', false],
            'reports.view' => ['M17', 'Consulter les tableaux de bord', 'View dashboards', false],
            'reports.export' => ['M17', 'Exporter des données', 'Export data', true],
            'audit.view' => ['M18', 'Consulter le journal d\'audit', 'View the audit log', true],
            'edge.manage' => ['M18', 'Gérer les serveurs Edge et terminaux', 'Manage Edge servers and devices', false],
        ];
    }

    /**
     * Rôles modèles nationaux (organization_id NULL), d'après le tableau §10 du cahier des
     * charges. Ce sont des points de départ : chaque institution peut créer ses propres rôles.
     *
     * @return array<string, array{fr: string, en: string, permissions: list<string>|string}>
     */
    public static function systemRoles(): array
    {
        $all = array_keys(self::catalog());
        $views = array_values(array_filter($all, fn ($p) => str_ends_with($p, '.view')));

        $roles = [
            'hr_director' => ['fr' => 'Directeur RH', 'en' => 'HR director', 'permissions' => array_values(array_diff($all, ['payroll.prepare']))],
            'hr_officer' => ['fr' => 'Gestionnaire RH', 'en' => 'HR officer', 'permissions' => [
                'organizations.view', 'employees.view', 'employees.manage', 'contracts.view', 'contracts.manage',
                'careers.view', 'careers.manage', 'attendance.view', 'attendance.manage', 'attendance.adjust',
                'leave.view', 'leave.manage', 'training.view', 'training.manage', 'performance.view',
                'missions.view', 'missions.manage', 'exits.view', 'exits.manage', 'documents.view',
                'documents.manage', 'recruitment.view', 'recruitment.manage', 'reports.view',
            ]],
            'payroll_officer' => ['fr' => 'Gestionnaire de paie', 'en' => 'Payroll officer', 'permissions' => [
                'organizations.view', 'employees.view', 'payroll.view', 'payroll.prepare', 'benefits.view', 'benefits.manage', 'reports.view',
            ]],
            'payroll_approver' => ['fr' => 'Valideur de paie', 'en' => 'Payroll approver', 'permissions' => [
                'organizations.view', 'employees.view', 'payroll.view', 'payroll.approve', 'payroll.close', 'benefits.view', 'reports.view',
            ]],
            'general_director' => ['fr' => 'Directeur général', 'en' => 'Director general', 'permissions' => [
                ...$views, 'careers.approve', 'leave.approve', 'missions.approve', 'payroll.approve',
            ]],
            'unit_head' => ['fr' => 'Chef de service', 'en' => 'Head of unit', 'permissions' => [
                'organizations.view', 'employees.view', 'attendance.view', 'leave.view', 'leave.approve',
                'missions.view', 'performance.view',
            ]],
            'auditor' => ['fr' => 'Auditeur', 'en' => 'Auditor', 'permissions' => $views],
            'employee' => ['fr' => 'Agent', 'en' => 'Employee', 'permissions' => []],
        ];

        foreach ($roles as &$role) {
            $role['permissions'] = array_values(array_unique($role['permissions']));
        }

        return $roles;
    }
}
