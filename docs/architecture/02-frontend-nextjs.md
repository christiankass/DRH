# Architecture du frontend Next.js

Étape 6 du cahier des charges (§14) : pages, composants, tableaux de bord, formulaires et
navigation. Le frontend se trouve dans [`frontend/`](../../frontend).

## 1. Choix techniques

| Sujet | Choix | Raison |
|---|---|---|
| Cadre | Next.js 15, App Router, TypeScript strict | Rendu serveur, routes imbriquées par espace (RH, agent, administration). |
| Langues | `next-intl`, segment `[locale]` dans l'URL (`/fr/...`, `/en/...`) | Chaque page existe dans les deux langues ; l'URL partagée garde la langue. |
| Appels API | Uniquement depuis le serveur Next.js (composants serveur, actions serveur, gestionnaires de routes) | Le jeton Sanctum reste dans un cookie `httpOnly` ; le navigateur ne parle qu'à Next.js. |
| État serveur | Rendu serveur + `revalidatePath` ; TanStack Query pour les écrans très interactifs (plannings, saisie de paie) au besoin | Pas de magasin global côté client. |
| Formulaires | Actions serveur + validation `zod` partagée, messages traduits ; les erreurs de champ de l'API (`errors`) sont affichées telles quelles | Double validation : Next.js pour le confort, Laravel pour la règle. |
| Style | CSS Modules et variables CSS ; thème clair par défaut, sombre ou « système » au choix (cookie `sigrh_theme`, attribut `data-theme` sur `<html>`), composants maison accessibles | Pas de dépendance lourde ; contraste et navigation clavier (WCAG 2.1 AA). |
| Responsive | Mise en page fluide, menu repliable sous 960 px | Ordinateur, tablette et smartphone (§9). |

## 2. Arborescence

```
frontend/src/
├── app/
│   ├── [locale]/
│   │   ├── layout.tsx                 fournisseur de traductions, <html lang>
│   │   ├── login/page.tsx             connexion
│   │   └── (app)/                     espace authentifié
│   │       ├── layout.tsx             barre latérale, sélecteur d'institution et de langue
│   │       ├── page.tsx               tableau de bord
│   │       ├── me/page.tsx            portail agent : mon espace
│   │       └── [module]/page.tsx      modules à venir (page d'attente traduite)

├── components/                        Sidebar, OrgSwitcher, LocaleSwitcher, ComingSoon...
├── i18n/                              routing.ts, request.ts, navigation.ts
├── lib/actions.ts                     actions serveur : connexion, déconnexion, institution, langue
├── lib/api.ts                         client serveur de l'API Laravel
├── lib/session.ts                     lecture des cookies, utilisateur courant
├── lib/navigation.ts                  définition du menu (modules, permissions requises)
├── messages/{fr,en}.json              textes de l'interface
└── middleware.ts                      langue + redirection vers la connexion
```

## 3. Espaces et navigation

Le menu est construit à partir de `lib/navigation.ts` : chaque entrée déclare son module, son
libellé (clé de traduction) et la permission requise. Une entrée n'apparaît que si
`/auth/me` renvoie cette permission pour l'institution active ; l'API reste juge en dernier
ressort.

| Groupe | Entrées (module du cahier) |
|---|---|
| Mon espace (portail agent, §4) | Mon dossier, Mes demandes, Mes présences, Mes bulletins, Notifications |
| Gestion RH | Personnel (M03), Recrutement (M04), Contrats (M05), Carrières (M06), Présences (M07), Congés (M08), Formations (M11), Évaluations (M12), Missions (M13), Discipline (M14), Départs (M15), Documents (M16) |
| Paie | Paie (M09), Avantages (M10) |
| Pilotage | Tableaux de bord et rapports (M17) |
| Administration | Institutions et organigramme (M02), Utilisateurs et rôles (M01), Paramètres, Audit et synchronisation (M18) |

Au lot L01, la connexion, le tableau de bord, « Mon espace », le sélecteur d'institution et le
sélecteur de langue fonctionnent ; les autres entrées ouvrent une page « module à venir »
traduite qui indique le lot prévu.

## 4. Sessions et sécurité

1. Formulaire de connexion -> action serveur `login` -> `POST /api/v1/auth/login`.
2. Le jeton est posé dans le cookie `sigrh_token` (`httpOnly`, `Secure` en production,
   `SameSite=Lax`, durée alignée sur Sanctum). L'institution active est dans `sigrh_org`.
3. `lib/api.ts` ajoute à chaque appel `Authorization: Bearer`, `X-Organization-Id`,
   `Accept-Language` (langue de l'URL) et `X-Request-Id`.
4. Une réponse `401` efface les cookies et renvoie vers la connexion ; `403
   organization_forbidden` renvoie vers le choix d'institution.
5. `middleware.ts` refuse l'accès à l'espace authentifié sans cookie et applique la
   déconnexion après inactivité (`SESSION_IDLE_MINUTES`, 30 min par défaut, §8.10).
6. En-têtes de sécurité : CSP stricte, `X-Frame-Options: DENY`, `Referrer-Policy`.

## 5. Langues

- `messages/fr.json` et `messages/en.json` ont exactement les mêmes clés (vérifié par
  `npm run i18n:check` dans la CI).
- Les messages d'erreur de l'API arrivent déjà traduits (`Accept-Language` = langue de l'URL).
- Les libellés métier (`i18n_text`) arrivent de l'API déjà résolus (`name_display`) ; les
  écrans d'administration éditent les deux langues côte à côte.
- Dates, nombres et montants : `Intl` avec la langue de l'URL et le fuseau de l'institution
  (`Africa/Kinshasa` par défaut), devises CDF/USD selon la paie.
- Le changement de langue met à jour l'URL et, pour un utilisateur connecté, sa préférence
  (`PUT /api/v1/me/locale`), utilisée ensuite pour ses notifications et ses documents.

## 6. Composants de base (à étoffer à partir du lot L02)

`DataTable` (pagination serveur, tri, filtres liés à l'URL), `FormField` (libellé, aide,
erreur traduite), `I18nTextInput` (saisie FR/EN), `StatusBadge` (codes de statut traduits),
`ApprovalTimeline` (étapes de workflow), `MoneyAmount`, `DateRange`, `EmptyState`,
`ConfirmDialog`. Les tableaux de bord (M17) s'appuient sur les vues SQL `v_*` exposées par
`/api/v1/reports/*`.
