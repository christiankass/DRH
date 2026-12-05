<?php

namespace App\Modules\Organization\Reference;

/**
 * Paramétrage de référence tiré des textes officiels de la RDC (paie, congés, retraite).
 *
 * Chaque valeur cite sa source (texte, article, date) et un statut :
 *  - « confirmed » : valeur lue dans le texte officiel ou sur le site de l'organisme public concerné ;
 *  - « to_verify » : valeur trouvée seulement dans une source secondaire, ou texte ambigu ;
 *    elle est chargée en brouillon (paie) ou signalée, jamais appliquée en silence.
 *
 * Les règles de paie sont toujours créées en BROUILLON : une personne de l'institution doit
 * les relire, préciser à quels agents elles s'appliquent (CNSSAP pour les agents de carrière,
 * CNSS pour les agents sous Code du travail) puis les valider (une règle n'est jamais validée
 * par son auteur). Rien n'est écrasé : une valeur déjà saisie par l'institution est conservée.
 *
 * Recherche documentaire du 5 décembre 2026 ; voir docs/reglementation/regles-officielles-rdc.md.
 */
final class RdcOfficialRules
{
    /** Date de la recherche documentaire. */
    public const CHECKED_ON = '2026-12-05';

    /**
     * Textes de référence.
     *
     * @var array<string, array{title: string, date: string, urls: list<string>}>
     */
    public const SOURCES = [
        'LOI_16_013' => [
            'title' => 'Loi n° 16/013 du 15 juillet 2016 portant statut des agents de carrière des services publics de l\'État',
            'date' => '2016-07-15',
            'urls' => ['http://www.droitcongolais.info/files/143.07.16-Loi-du-15-juillet-2016_Statut-du-personnel.pdf'],
        ],
        'CODE_TRAVAIL' => [
            'title' => 'Loi n° 015/2002 du 16 octobre 2002 portant Code du travail, modifiée et complétée par la loi n° 16/010 du 15 juillet 2016',
            'date' => '2016-07-15',
            'urls' => [
                'https://www.legavox.fr/blog/maxencekiyana/conge-droit-pour-travailleur-32101.htm',
                'https://wageindicator.org/fr-cd/travail-au-congo/droit-du-travail/maternite-et-travail',
                'https://wageindicator.org/fr-cd/travail-au-congo/droit-du-travail/responsabilites-familiales',
            ],
        ],
        'CNSSAP_2022' => [
            'title' => 'Arrêté interministériel n° 002/CAB.VMPIN/FP-MA-ISP/MINETAT/BUDGET/MIN.FINANCES du 30 décembre 2022 fixant les modalités de perception des cotisations sociales dues à la CNSSAP',
            'date' => '2023-01-01',
            'urls' => [
                'https://www.leganet.be/Legislation/DroitSocial/Secu/AI.002.CNSSAP.30.12.2022.html',
                'https://www.cnssap.cd/cotisation/',
            ],
        ],
        'CNSS_2018' => [
            'title' => 'Loi n° 16/009 du 15 juillet 2016 (régime général de sécurité sociale) ; décret n° 18/041 du 24 novembre 2018 fixant les taux de cotisation CNSS',
            'date' => '2018-11-24',
            'urls' => ['https://www.issa.int/sites/default/files/documents/2024-07/Congo,%20Democratic%20Republic%20of_0.pdf'],
        ],
        'IPR_IRPP' => [
            'title' => 'Ordonnance-loi n° 69/009 du 10 février 1969, art. 84 (barème modifié par la loi de finances n° 19/005 du 31 décembre 2019) ; loi n° 23/053 du 30 novembre 2023 (IRPP, en vigueur le 1er janvier 2026)',
            'date' => '2026-01-01',
            'urls' => [
                'https://business.monrespro.com/guides/ipr-impot-professionnel-remunerations-rdc',
                'https://taxsummaries.pwc.com/democratic-republic-of-the-congo/individual/significant-developments',
                'https://avocats.cd/blog/la-reforme-fiscale-2026-en-rdc',
            ],
        ],
        'FERIES_2023' => [
            'title' => 'Ordonnance n° 23/042 du 30 mars 2023 fixant la liste des jours fériés légaux',
            'date' => '2023-03-30',
            'urls' => [
                'http://www.droitcongolais.info/files/143.03.23_Ordonnance-du-30-mars-2023_jours-feries.pdf',
                'https://presidentrdc.cd/societe/jours-feries-rdc/',
            ],
        ],
        'DECISION_2026_12_05' => [
            'title' => 'Décision de l\'institution du 5 décembre 2026 (deux niveaux de validation de la paie)',
            'date' => '2026-12-05',
            'urls' => [],
        ],
    ];

    /**
     * Paramètres de l'institution (organization_settings).
     *
     * @return list<array{key: string, value: mixed, valid_from: string, source: string, articles: string, status: string}>
     */
    public static function settings(): array
    {
        return [
            ['key' => 'retirement.age_limit', 'value' => 65, 'valid_from' => '2016-07-15', 'source' => 'LOI_16_013', 'articles' => 'art. 80', 'status' => 'confirmed'],
            ['key' => 'retirement.max_service_years', 'value' => 35, 'valid_from' => '2016-07-15', 'source' => 'LOI_16_013', 'articles' => 'art. 80', 'status' => 'confirmed'],
            ['key' => 'payroll.approval_levels', 'value' => 2, 'valid_from' => '2026-12-05', 'source' => 'DECISION_2026_12_05', 'articles' => 'D-PAIE-5', 'status' => 'confirmed'],
        ];
    }

    /**
     * Types de congé. Le statut des agents de carrière (loi 16/013) est actif par défaut ; les
     * types du Code du travail (agents contractuels) sont chargés inactifs, à activer au besoin.
     *
     * @return list<array<string, mixed>>
     */
    public static function leaveTypes(): array
    {
        $statut = ['source' => 'LOI_16_013', 'is_active' => true, 'status' => 'confirmed'];
        // Code du travail : texte lu dans des sources secondaires seulement.
        $code = ['source' => 'CODE_TRAVAIL', 'is_active' => false, 'status' => 'to_verify'];
        $circ = ['category' => 'circumstantial', 'tracks_balance' => false, 'accrual_method' => 'per_event', 'day_count_method' => 'working_days',
            'allows_half_day' => false, 'requires_document' => true];

        return [
            // --- Agents de carrière des services publics de l'État (loi 16/013) ---
            $statut + ['code' => 'RECONST', 'name' => ['fr' => 'Congé de reconstitution', 'en' => 'Annual rest leave'], 'category' => 'annual',
                'tracks_balance' => true, 'accrual_method' => 'annual_grant', 'entitlement_days' => 30, 'day_count_method' => 'working_days',
                'min_service_months' => 12, 'articles' => 'art. 26-27', 'status' => 'confirmed',
                'note' => '30 jours ouvrables par année entière de service ; cumul possible sur deux années (art. 27, règle du report à préciser) ; majoré du délai de route.'],
            $statut + ['code' => 'MATERNITE', 'name' => ['fr' => 'Congé de maternité', 'en' => 'Maternity leave'], 'category' => 'maternity',
                'tracks_balance' => false, 'accrual_method' => 'per_event', 'entitlement_days' => 98, 'day_count_method' => 'calendar_days',
                'max_consecutive_days' => 98, 'eligible_sex' => 'F', 'requires_document' => true, 'allows_half_day' => false,
                'articles' => 'art. 30', 'status' => 'confirmed', 'note' => '14 semaines consécutives dont 8 au moins après l\'accouchement ; certificat médical.'],
            $statut + ['code' => 'MALADIE', 'name' => ['fr' => 'Congé de maladie', 'en' => 'Sick leave'], 'category' => 'sick',
                'tracks_balance' => false, 'accrual_method' => 'none', 'day_count_method' => 'calendar_days', 'requires_document' => true,
                'articles' => 'art. 28 et 36', 'status' => 'confirmed', 'note' => 'Durée fixée par le médecin ; 6 mois sur 12 mois consécutifs peuvent entraîner la disponibilité d\'office (art. 36).'],
            $statut + $circ + ['code' => 'CIRC_MARIAGE', 'name' => ['fr' => 'Congé de circonstance : mariage de l\'agent', 'en' => 'Special leave: own marriage'],
                'entitlement_days' => 3, 'max_consecutive_days' => 3, 'articles' => 'art. 29'],
            $statut + $circ + ['code' => 'CIRC_ACCOUCH', 'name' => ['fr' => 'Congé de circonstance : accouchement de l\'épouse', 'en' => 'Special leave: wife giving birth'],
                'entitlement_days' => 4, 'max_consecutive_days' => 4, 'eligible_sex' => 'M', 'articles' => 'art. 29'],
            $statut + $circ + ['code' => 'CIRC_DECES_1', 'name' => ['fr' => 'Congé de circonstance : décès du conjoint ou d\'un parent au 1er degré', 'en' => 'Special leave: death of spouse or first-degree relative'],
                'entitlement_days' => 6, 'max_consecutive_days' => 6, 'articles' => 'art. 29'],
            $statut + $circ + ['code' => 'CIRC_DECES_2', 'name' => ['fr' => 'Congé de circonstance : décès d\'un parent ou allié au 2e degré', 'en' => 'Special leave: death of second-degree relative or in-law'],
                'entitlement_days' => 3, 'max_consecutive_days' => 3, 'articles' => 'art. 29'],
            $statut + $circ + ['code' => 'CIRC_DEMENAG', 'name' => ['fr' => 'Congé de circonstance : déménagement', 'en' => 'Special leave: moving house'],
                'entitlement_days' => 2, 'max_consecutive_days' => 2, 'articles' => 'art. 29'],
            $statut + $circ + ['code' => 'CIRC_MARIAGE_ENF', 'name' => ['fr' => 'Congé de circonstance : mariage d\'un enfant', 'en' => 'Special leave: marriage of a child'],
                'entitlement_days' => 2, 'max_consecutive_days' => 2, 'articles' => 'art. 29'],

            // --- Agents sous Code du travail (contractuels) : chargés inactifs ---
            $code + ['code' => 'CT_ANNUEL', 'name' => ['fr' => 'Congé annuel (Code du travail)', 'en' => 'Annual leave (Labour Code)'], 'category' => 'annual',
                'tracks_balance' => true, 'accrual_method' => 'annual_grant', 'entitlement_days' => 12, 'day_count_method' => 'working_days',
                'min_service_months' => 12, 'articles' => 'art. 140-141', 'status' => 'to_verify',
                'note' => '1 jour ouvrable par mois de service (1,5 pour les moins de 18 ans), + 1 jour par tranche de 5 ans d\'ancienneté : majoration à attribuer par ajustement. Texte lu dans une source secondaire.'],
            $code + ['code' => 'CT_MATERNITE', 'name' => ['fr' => 'Congé de maternité (Code du travail)', 'en' => 'Maternity leave (Labour Code)'], 'category' => 'maternity',
                'tracks_balance' => false, 'accrual_method' => 'per_event', 'entitlement_days' => 98, 'day_count_method' => 'calendar_days',
                'max_consecutive_days' => 98, 'eligible_sex' => 'F', 'requires_document' => true, 'allows_half_day' => false,
                'articles' => 'art. 130', 'status' => 'to_verify', 'note' => '14 semaines (6 avant, 8 après) ; deux tiers de la rémunération à charge de l\'employeur.'],
            $code + $circ + ['code' => 'CT_CIRC_MARIAGE', 'name' => ['fr' => 'Congé de circonstance : mariage du travailleur (Code du travail)', 'en' => 'Special leave: own marriage (Labour Code)'],
                'entitlement_days' => 2, 'max_consecutive_days' => 2, 'articles' => 'art. 146', 'status' => 'to_verify'],
            $code + $circ + ['code' => 'CT_CIRC_ACCOUCH', 'name' => ['fr' => 'Congé de circonstance : accouchement de l\'épouse (Code du travail)', 'en' => 'Special leave: wife giving birth (Labour Code)'],
                'entitlement_days' => 2, 'max_consecutive_days' => 2, 'eligible_sex' => 'M', 'articles' => 'art. 146', 'status' => 'to_verify'],
            $code + $circ + ['code' => 'CT_CIRC_DECES_1', 'name' => ['fr' => 'Congé de circonstance : décès du conjoint ou d\'un parent au 1er degré (Code du travail)', 'en' => 'Special leave: death of spouse or first-degree relative (Labour Code)'],
                'entitlement_days' => 4, 'max_consecutive_days' => 4, 'articles' => 'art. 146', 'status' => 'to_verify'],
            $code + $circ + ['code' => 'CT_CIRC_DECES_2', 'name' => ['fr' => 'Congé de circonstance : décès d\'un parent au 2e degré (Code du travail)', 'en' => 'Special leave: death of second-degree relative (Labour Code)'],
                'entitlement_days' => 2, 'max_consecutive_days' => 2, 'articles' => 'art. 146', 'status' => 'to_verify'],
            $code + $circ + ['code' => 'CT_CIRC_MARIAGE_ENF', 'name' => ['fr' => 'Congé de circonstance : mariage d\'un enfant (Code du travail)', 'en' => 'Special leave: marriage of a child (Labour Code)'],
                'entitlement_days' => 1, 'max_consecutive_days' => 1, 'articles' => 'art. 146', 'status' => 'to_verify'],
        ];
    }

    /**
     * Barème mensuel de retenue IPR/IRPP (CDF) : tranches annuelles de l'art. 84 divisées par 12,
     * impôt plafonné à 30 % de la base et au minimum 2 000 FC par mois.
     */
    public const IPR_EXPRESSION = 'if(IPR_BASE > 0, max(min(0.03 * min(IPR_BASE, 162000) + 0.15 * max(min(IPR_BASE, 1800000) - 162000, 0)'
        .' + 0.30 * max(min(IPR_BASE, 3600000) - 1800000, 0) + 0.40 * max(IPR_BASE - 3600000, 0), 0.30 * IPR_BASE), 2000), 0)';

    /**
     * Rubriques de paie et leur règle (version 1, en brouillon).
     *
     * @return list<array<string, mixed>>
     */
    public static function payroll(): array
    {
        $employee = ['component_type' => 'employee_contribution', 'payslip_section' => 'deductions', 'affects_net' => true];
        $employer = ['component_type' => 'employer_contribution', 'payslip_section' => 'employer', 'affects_net' => false];

        return [
            // --- CNSSAP : agents de carrière (base : traitement de base) ---
            $employee + ['code' => 'CNSSAP_PENS_AG', 'name' => ['fr' => 'CNSSAP pension, part agent (4 %)', 'en' => 'CNSSAP pension, employee share (4%)'], 'display_order' => 200,
                'rule' => ['calculation_method' => 'formula', 'parameters' => ['expression' => 'BASE_SALARY * 4 / 100'], 'calculation_sequence' => 200],
                'source' => 'CNSSAP_2022', 'articles' => 'art. 3', 'valid_from' => '2023-01-01', 'status' => 'confirmed'],
            $employer + ['code' => 'CNSSAP_PENS_ET', 'name' => ['fr' => 'CNSSAP pension, part État (8 %)', 'en' => 'CNSSAP pension, State share (8%)'], 'display_order' => 210,
                'rule' => ['calculation_method' => 'formula', 'parameters' => ['expression' => 'BASE_SALARY * 8 / 100'], 'calculation_sequence' => 200],
                'source' => 'CNSSAP_2022', 'articles' => 'art. 3', 'valid_from' => '2023-01-01', 'status' => 'confirmed'],
            $employer + ['code' => 'CNSSAP_RISQ_ET', 'name' => ['fr' => 'CNSSAP risques professionnels, part État (1 %)', 'en' => 'CNSSAP occupational risks, State share (1%)'], 'display_order' => 220,
                'rule' => ['calculation_method' => 'formula', 'parameters' => ['expression' => 'BASE_SALARY * 1 / 100'], 'calculation_sequence' => 200],
                'source' => 'CNSSAP_2022', 'articles' => 'art. 4', 'valid_from' => '2023-01-01', 'status' => 'confirmed'],

            // --- CNSS : agents sous Code du travail (base : rémunérations soumises à cotisation) ---
            $employee + ['code' => 'CNSS_PENS_SAL', 'name' => ['fr' => 'CNSS pension, part salarié (5 %)', 'en' => 'CNSS pension, employee share (5%)'], 'display_order' => 230,
                'rule' => ['calculation_method' => 'percentage', 'parameters' => ['rate' => 5], 'base_component_codes' => ['CONTRIBUTORY'], 'calculation_sequence' => 200],
                'source' => 'CNSS_2018', 'articles' => 'décret 18/041', 'valid_from' => '2019-01-01', 'status' => 'to_verify'],
            $employer + ['code' => 'CNSS_PENS_PAT', 'name' => ['fr' => 'CNSS pension, part employeur (5 %)', 'en' => 'CNSS pension, employer share (5%)'], 'display_order' => 240,
                'rule' => ['calculation_method' => 'percentage', 'parameters' => ['rate' => 5], 'base_component_codes' => ['CONTRIBUTORY'], 'calculation_sequence' => 200],
                'source' => 'CNSS_2018', 'articles' => 'décret 18/041', 'valid_from' => '2019-01-01', 'status' => 'to_verify'],
            $employer + ['code' => 'CNSS_RISQ_PAT', 'name' => ['fr' => 'CNSS risques professionnels (1,5 %)', 'en' => 'CNSS occupational risks (1.5%)'], 'display_order' => 250,
                'rule' => ['calculation_method' => 'percentage', 'parameters' => ['rate' => 1.5], 'base_component_codes' => ['CONTRIBUTORY'], 'calculation_sequence' => 200],
                'source' => 'CNSS_2018', 'articles' => 'décret 18/041', 'valid_from' => '2019-01-01', 'status' => 'to_verify'],
            $employer + ['code' => 'CNSS_PF_PAT', 'name' => ['fr' => 'CNSS prestations familiales (6,5 %)', 'en' => 'CNSS family benefits (6.5%)'], 'display_order' => 260,
                'rule' => ['calculation_method' => 'percentage', 'parameters' => ['rate' => 6.5], 'base_component_codes' => ['CONTRIBUTORY'], 'calculation_sequence' => 200],
                'source' => 'CNSS_2018', 'articles' => 'décret 18/041', 'valid_from' => '2019-01-01', 'status' => 'to_verify'],

            // --- Impôt sur les rémunérations (IPR, devenu IRPP au 1er janvier 2026), en CDF ---
            ['code' => 'IPR_BASE', 'name' => ['fr' => 'Base imposable IPR/IRPP', 'en' => 'IPR/IRPP taxable base'], 'component_type' => 'informational',
                'payslip_section' => 'info', 'affects_net' => false, 'display_order' => 300,
                'rule' => ['calculation_method' => 'formula', 'parameters' => ['expression' => 'max(TAXABLE - CNSSAP_PENS_AG - CNSS_PENS_SAL, 0)'], 'calculation_sequence' => 300],
                'source' => 'IPR_IRPP', 'articles' => 'art. 84 OL 69/009', 'valid_from' => '2026-01-01', 'status' => 'to_verify'],
            ['code' => 'IPR', 'name' => ['fr' => 'Impôt sur les rémunérations (IPR/IRPP)', 'en' => 'Tax on employment income (IPR/IRPP)'], 'component_type' => 'tax',
                'payslip_section' => 'deductions', 'affects_net' => true, 'display_order' => 310,
                'rule' => ['calculation_method' => 'formula', 'parameters' => ['expression' => self::IPR_EXPRESSION], 'calculation_sequence' => 310],
                'source' => 'IPR_IRPP', 'articles' => 'art. 84 OL 69/009 ; LF 19/005 ; loi 23/053', 'valid_from' => '2026-01-01', 'status' => 'to_verify'],
        ];
    }

    /**
     * Jours fériés légaux (ordonnance n° 23/042 du 30 mars 2023) : [mois-jour, nom FR, nom EN].
     *
     * @var list<array{string, string, string}>
     */
    public const PUBLIC_HOLIDAYS = [
        ['01-01', 'Nouvel An', 'New Year\'s Day'],
        ['01-04', 'Journée des martyrs de l\'indépendance', 'Independence Martyrs\' Day'],
        ['01-16', 'Journée du héros national Laurent-Désiré Kabila', 'National Hero Laurent-Désiré Kabila Day'],
        ['01-17', 'Journée du héros national Patrice Emery Lumumba', 'National Hero Patrice Emery Lumumba Day'],
        ['04-06', 'Journée du combat de Simon Kimbangu et de la conscience africaine', 'Simon Kimbangu and African Consciousness Day'],
        ['05-01', 'Fête du travail', 'Labour Day'],
        ['05-17', 'Journée des forces armées', 'Armed Forces Day'],
        ['06-30', 'Journée de l\'indépendance', 'Independence Day'],
        ['08-01', 'Fête des parents', 'Parents\' Day'],
        ['12-25', 'Noël', 'Christmas Day'],
    ];

    /** Années pour lesquelles le calendrier national est chargé. */
    public const HOLIDAY_YEARS = [2026, 2027, 2028, 2029, 2030];

    /** Référence courte (≤ 255 caractères) pour les colonnes legal_reference et description. */
    public static function reference(string $source, string $articles): string
    {
        $s = self::SOURCES[$source];

        return mb_substr(sprintf('%s — %s (consulté le %s)', $s['title'], $articles, self::CHECKED_ON), 0, 255);
    }

    /** Catalogue complet, pour l'écran des paramètres et la documentation. */
    public static function catalog(): array
    {
        $strip = fn (array $row) => array_diff_key($row, array_flip(['rule']));

        return [
            'checked_on' => self::CHECKED_ON,
            'sources' => self::SOURCES,
            'settings' => self::settings(),
            'leave_types' => self::leaveTypes(),
            'payroll' => array_map(fn ($r) => $strip($r) + ['method' => $r['rule']['calculation_method'],
                'parameters' => $r['rule']['parameters'], 'base' => $r['rule']['base_component_codes'] ?? null], self::payroll()),
            'public_holidays' => ['source' => 'FERIES_2023', 'years' => self::HOLIDAY_YEARS,
                'days' => array_map(fn ($h) => ['date' => $h[0], 'name' => ['fr' => $h[1], 'en' => $h[2]]], self::PUBLIC_HOLIDAYS)],
        ];
    }
}
