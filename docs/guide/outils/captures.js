// Captures d'écran du guide : node captures.js <ids.json> <dossier de sortie> [fr|en]
// Nécessite l'interface sur http://localhost:3000 et les données d'exemple (seed_0*.py).
const { chromium } = require('playwright');
const fs = require('fs');
const [idsFile, outDir, only] = process.argv.slice(2);
const ids = JSON.parse(fs.readFileSync(idsFile, 'utf8'));
const BASE = process.env.SIGRH_WEB || 'http://localhost:3000';
const PASSWORD = process.env.DEMO_PASSWORD || 'Sigrh-Demo-2026!';

// [fichier, compte, chemin, options]
const SHOTS = [
  ['01-connexion', null, '/login'],
  ['01-connexion-erreur', null, '/login', { badLogin: true }],
  ['01-tableau-de-bord', 'drh@insp.test', ''],
  ['01-mon-compte', 'drh@insp.test', '/me'],
  ['01-securite-mfa', 'drh@insp.test', '/me/security'],
  ['02-institution', 'drh@insp.test', '/organization'],
  ['02-organigramme', 'drh@insp.test', '/organization/chart'],
  ['02-unites', 'drh@insp.test', '/organization/departments'],
  ['02-sites', 'drh@insp.test', '/organization/sites'],
  ['02-postes', 'drh@insp.test', '/organization/positions'],
  ['02-utilisateurs', 'drh@insp.test', '/users'],
  ['02-role', 'drh@insp.test', `/roles/${ids.role}`],
  ['03-personnel', 'drh@insp.test', '/employees'],
  ['03-dossier-agent', 'drh@insp.test', `/employees/${ids.employee}`],
  ['03-engager-agent', 'drh@insp.test', '/employees/new'],
  ['04-documents', 'drh@insp.test', '/documents'],
  ['04-documents-manquants', 'drh@insp.test', '/documents/missing'],
  ['05-contrats', 'drh@insp.test', '/contracts'],
  ['05-contrat', 'drh@insp.test', `/contracts/list/${ids.contract}`],
  ['06-carrieres', 'drh@insp.test', '/careers'],
  ['07-presences', 'drh@insp.test', '/attendance?month=2026-11'],
  ['07-presences-jours', 'drh@insp.test', '/attendance/days?from=2026-11-27&to=2026-11-27'],
  ['07-presences-corrections', 'drh@insp.test', '/attendance/adjustments'],
  ['07-mes-presences', 'agent@insp.test', '/my-attendance?month=2026-11'],
  ['08-conges-soldes', 'drh@insp.test', '/leave'],
  ['08-conges-demandes', 'drh@insp.test', '/leave/requests'],
  ['08-circuit', 'drh@insp.test', '/settings/workflow-steps'],
  ['08-mes-demandes', 'agent@insp.test', '/my-requests'],
  ['08-mes-validations', 'dg@insp.test', '/my-approvals'],
  ['09-paie-calculs', 'drh@insp.test', '/payroll'],
  ['09-paie-calcul-detail', 'drh@insp.test', `/payroll/runs/${ids.run}`],
  ['09-paie-regles', 'drh@insp.test', '/payroll/rules'],
  ['09-paie-grilles', 'drh@insp.test', '/payroll/scales'],
  ['09-paie-virements', 'drh@insp.test', '/payroll/batches'],
  ['09-mes-bulletins', 'agent@insp.test', '/my-payslips'],
  ['09-bulletin', 'agent@insp.test', `/my-payslips/${ids.payslip}`],
  ['10-avantages', 'drh@insp.test', '/benefits'],
  ['11-recrutement-offres', 'drh@insp.test', '/recruitment'],
  ['11-offre', 'drh@insp.test', `/recruitment/offers/${ids.offer}`],
  ['11-candidatures', 'drh@insp.test', '/recruitment/applications'],
  ['12-formations-matrice', 'drh@insp.test', '/training'],
  ['12-sessions', 'drh@insp.test', '/training/sessions'],
  ['13-evaluations', 'drh@insp.test', '/performance'],
  ['13-evaluation', 'drh@insp.test', `/performance/reviews/${ids.review}`],
  ['14-discipline', 'drh@insp.test', '/discipline'],
  ['14-distinctions', 'drh@insp.test', '/discipline/awards'],
  ['15-missions', 'drh@insp.test', '/missions'],
  ['15-mission', 'drh@insp.test', `/missions/orders/${ids.mission}`],
  ['15-mes-missions', 'agent@insp.test', '/my-missions'],
  ['16-departs-previsions', 'drh@insp.test', '/exits'],
  ['16-departs', 'drh@insp.test', '/exits/records'],
  ['17-rapports', 'drh@insp.test', '/reports'],
  ['17-effectifs', 'drh@insp.test', '/reports/workforce'],
  ['17-retraites', 'drh@insp.test', '/reports/retirements'],
  ['17-exports', 'drh@insp.test', '/reports/exports'],
  ['18-journal-audit', 'drh@insp.test', '/audit'],
  ['18-edge', 'drh@insp.test', '/audit/nodes'],
  ['19-parametres', 'drh@insp.test', '/settings'],
  ['19-listes-valeurs', 'drh@insp.test', '/settings/reference-values'],
];

const LABELS = { fr: { email: 'Adresse e-mail', password: 'Mot de passe', submit: 'Se connecter' },
                 en: { email: 'Email address', password: 'Password', submit: 'Sign in' } };

async function login(browser, locale, email) {
  const ctx = await browser.newContext({ viewport: { width: 1440, height: 1000 }, locale: locale === 'fr' ? 'fr-FR' : 'en-GB' });
  if (!email) return ctx;
  const page = await ctx.newPage();
  await page.goto(`${BASE}/${locale}/login`);
  await page.getByLabel(LABELS[locale].email).fill(email);
  await page.getByLabel(LABELS[locale].password, { exact: true }).fill(PASSWORD);
  await page.getByRole('button', { name: LABELS[locale].submit }).click();
  await page.waitForURL(u => !u.pathname.endsWith('/login'), { timeout: 20000 });
  await page.close();
  return ctx;
}

(async () => {
  const browser = await chromium.launch();
  for (const locale of only ? [only] : ['fr', 'en']) {
    fs.mkdirSync(`${outDir}/${locale}`, { recursive: true });
    const contexts = {};
    for (const [name, user, path, opts = {}] of SHOTS) {
      if (process.env.ONLY && !process.env.ONLY.split(',').includes(name)) continue;
      const key = user || 'anon';
      contexts[key] ||= await login(browser, locale, user);
      const page = await contexts[key].newPage();
      try {
        await page.goto(`${BASE}/${locale}${path}`, { waitUntil: 'networkidle', timeout: 60000 });
        if (opts.badLogin) {
          await page.getByLabel(LABELS[locale].email).fill('drh@insp.test');
          await page.getByLabel(LABELS[locale].password, { exact: true }).fill('mauvais-mot-de-passe');
          await page.getByRole('button', { name: LABELS[locale].submit }).click();
          await page.waitForTimeout(1500);
        }
        const h = await page.evaluate(() => document.documentElement.scrollHeight);
        await page.screenshot({ path: `${outDir}/${locale}/${name}.png`, fullPage: h <= 1800,
                                clip: h > 1800 ? { x: 0, y: 0, width: 1440, height: 1800 } : undefined });
        console.log(locale, name, page.url().replace(BASE, ''), h);
      } catch (e) {
        console.log('ERREUR', locale, name, e.message.split('\n')[0]);
      }
      await page.close();
    }
    for (const c of Object.values(contexts)) await c.close();
  }
  await browser.close();
})();
