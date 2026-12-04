# SIGRH · User guide

*Integrated human resources management system for public health institutions in the DRC.*
[Version française](../fr/guide-utilisateur.md)

> **About the screenshots.** Every screenshot in this guide was taken in the real application,
> with a demonstration institution (INSP) and **fictitious** employees. Amounts, rates, salary
> scales, leave entitlements and decisions shown are **examples** and labelled as such: official
> rules (payroll, tax, leave, retirement) are never pre-filled and are configured by each institution.
> Some demonstration data (people's names, example labels) was entered in French and stays in
> French in the English interface.

## Contents

1. [Sign-in, security and navigation](#1-sign-in-security-and-navigation)
2. [Institution structure, users and roles](#2-institution-structure-users-and-roles)
3. [Staff: employee files](#3-staff-employee-files)
4. [Documents](#4-documents)
5. [Contracts and statuses](#5-contracts-and-statuses)
6. [Careers](#6-careers)
7. [Attendance and time](#7-attendance-and-time)
8. [Leave, permissions and approval workflows](#8-leave-permissions-and-approval-workflows)
9. [Payroll](#9-payroll)
10. [Benefits](#10-benefits)
11. [Recruitment](#11-recruitment)
12. [Training and competencies](#12-training-and-competencies)
13. [Performance reviews](#13-performance-reviews)
14. [Discipline and awards](#14-discipline-and-awards)
15. [Missions](#15-missions)
16. [Retirement and exits](#16-retirement-and-exits)
17. [Dashboards and reports](#17-dashboards-and-reports)
18. [Audit and synchronisation (Edge)](#18-audit-and-synchronisation-edge)
19. [Settings](#19-settings)
20. [Appendix: demonstration accounts and roles](#20-appendix-demonstration-accounts-and-roles)

---

## 1. Sign-in, security and navigation

### Signing in

Open the SIGRH address given by your administrator, enter your email address and password, then
click **Sign in**. Below the form you can choose the language (**Français** / **English**) and the
display theme (**Light**, **Dark** or **System**; light by default).

![Sign-in page](../captures/en/01-connexion.png)

On error, the message is deliberately generic ("incorrect email or password") so that it does not
reveal whether an account exists. After several failures the account is temporarily locked; an
administrator can unlock it from **Users**. The **Forgot password?** link sends a reset link by email.

![Sign-in error](../captures/en/01-connexion-erreur.png)

### Dashboard and menu

After signing in, the **dashboard** shows the modules your permissions give you access to. The
left-hand menu is grouped into sections:

- **My space**: your account, file, requests, approvals, attendance, payslips, reviews and missions
  (employee self-service portal);
- **HR management**, **Payroll**, **Steering**, **Administration**: management modules, depending on your roles.

The top bar lets you **switch institution** (if your account belongs to several), change language
(**FR** / **EN**) and theme, and sign out. The session closes automatically after a period of inactivity.

![Dashboard](../captures/en/01-tableau-de-bord.png)

### My account

**My account** shows your name, email address, two-step verification status, your **preferred
language** (used for the interface, notifications and your documents), the institutions you
belong to and your permissions in the active institution.

![My account](../captures/en/01-mon-compte.png)

### Two-step verification (MFA) and password

In **Account security**, click the button to enable two-step verification, scan the QR code with
an authenticator app (Google Authenticator, Microsoft Authenticator, FreeOTP…), then enter the
6-digit code to confirm. Keep the **recovery codes** shown: they let you sign in if you lose your phone.

> **Important.** Sensitive permissions (payroll, discipline, access-rights administration…) stay
> **inactive** until two-step verification is enabled on the account.

The same screen lets you change your password (at least 12 characters, with upper-case,
lower-case letters and digits). Your other sessions are closed after the change.

![Account security](../captures/en/01-securite-mfa.png)

---

## 2. Institution structure, users and roles

Menu **Administration → Institutions and org chart**.

### Overview

The institution record summarises its type, default language, payroll currency and time zone,
together with structure indicators (units, sites, positions, vacant positions, grades). The tabs
open each reference list.

![Institution overview](../captures/en/02-institution.png)

### Organisation chart

The chart is dated: pick a date and click to display the structure in force at that moment. Each
unit shows its head and how many of its positions are filled.

![Organisation chart](../captures/en/02-organigramme.png)

### Units, structure levels, sites

- **Structure levels**: unit types and their hierarchy level (Directorate general, Directorate, Unit…).
- **Units**: each unit has a parent unit and a start date; a deleted unit is **closed at a date**
  and its history is kept. Loops in the chart are refused.
- **Sites**: head office, provincial branches, laboratories…, attached to one of the 26 provinces.

![Units](../captures/en/02-unites.png)

![Sites](../captures/en/02-sites.png)

### Positions, grades and categories

**Positions** are budgeted per unit: the list shows budgeted, filled and vacant headcount (filter
for vacant positions only). **Grades** and **categories** follow the institution's own nomenclature
(the one shown is an example).

![Positions](../captures/en/02-postes.png)

### Users

Menu **Administration → Users**. Click **Invite a user**: the person receives an email to choose
a password. The list shows roles, status, two-step verification and last sign-in. From a user's
record you can change their roles, link them to an employee file (for the **My space** portal),
unlock them or reset their two-step verification.

![Users](../captures/en/02-utilisateurs.png)

### Roles and permissions

**National template roles** (HR director, HR officer, Payroll officer, Payroll approver, Director
general, Head of unit, Auditor, Employee) are shared by all institutions. To adapt one, copy it
for your institution, then tick or untick permissions, grouped by module (M01 to M18).

![Role and permissions](../captures/en/02-role.png)

---

## 3. Staff: employee files

Menu **HR management → Staff**.

### Staff list

Search by name or employee number and filter by unit, site, status and sex. Click a name to open the file.

![Staff list](../captures/en/03-personnel.png)

### Hiring an employee

**Hire an employee** opens the creation form: identity (last name, middle name, first name, sex,
birth, nationality, identity document), administrative situation (employee number, left empty for
automatic numbering, hire date, language of the employee's documents) and initial assignment
(unit, position, site, line manager, grade and step).

> If the identity document matches a person already known (an employee of another institution),
> the new file is linked to that person without duplicating their identity.

![Hire an employee](../captures/en/03-engager-agent.png)

### The employee file

The file groups, in tabs: identity, contact details, documents (with missing mandatory documents),
status history and the sections brought by the other modules (career, training, reviews,
discipline, missions, exit), depending on your permissions.

![Employee file](../captures/en/03-dossier-agent.png)

---

## 4. Documents

Menu **HR management → Documents**.

- **Library**: all the institution's documents, with search, category and status filters and the
  **expired or expiring soon** option. Each document has **versions** (a new version does not
  erase the previous one), an optional expiry date and a confidentiality level that decides who
  can see it. Uploading a document attaches it to an employee.
- **Missing documents**: mandatory documents missing or expired in the files of active employees.
- **Document types**: category, mandatory or not, expiry, confidentiality, retention period.

![Document library](../captures/en/04-documents.png)

![Missing documents](../captures/en/04-documents-manquants.png)

---

## 5. Contracts and statuses

Menu **HR management → Contracts and statuses**.

A contract follows the cycle **draft → submitted → approved (active) → ended or renewed**. HR
enters it, then another authorised person approves it. An approved contract is never deleted. The
**ending soon** option lists contracts close to expiry.

![Contract list](../captures/en/05-contrats.png)

On an active contract, the available actions are **Renew** (new reference and dates),
**Suspend**, **End** or **Terminate**. The contract types tab defines the types (permanent,
fixed-term…) and whether they have an end date.

![Contract record](../captures/en/05-contrat.png)

---

## 6. Careers

Menu **HR management → Careers**.

**Career events** (appointment, promotion, step advancement, transfer, secondment…) are entered
with their effective date and decision reference, then submitted and approved by someone other
than the author. Once approved, the event is **applied**: the previous assignment or grade is
closed the day before and the history is kept.

![Career events](../captures/en/06-carrieres.png)

---

## 7. Attendance and time

Menu **HR management → Attendance and time**.

### Summary

The **Summary** tab lets you **calculate days** for a period (62 days at most) from clock-ins,
the roster, leave, missions and corrections, **import clock-ins** from a CSV file (re-importing the
same file creates no duplicates) and view the monthly summary by unit.

![Attendance summary](../captures/en/07-presences.png)

### Days, clock-ins and corrections

- **Days**: one row per employee per day, with the day status (present, absent, on leave, on
  mission…), first in and last out, minutes worked, late and overtime.
- **Clock-ins**: raw events (terminals, web check-in, justified manual entry); they are never changed.
- **Corrections**: forgotten clock-in, cancellation, time change or excuse; each correction is
  justified, then approved by someone other than the requester.
- Other tabs: overtime (to approve), absences, roster, work schedules and shifts, employee
  schedules, teams, public holidays, terminals and badge enrolments.

![Days](../captures/en/07-presences-jours.png)

![Corrections](../captures/en/07-presences-corrections.png)

### My attendance (employee portal)

Each employee sees their days and clock-ins for the month and can **request a correction**
(forgotten clock-in, absence to excuse); another person reviews the request.

![My attendance](../captures/en/07-mes-presences.png)

---

## 8. Leave, permissions and approval workflows

Menu **HR management → Leave and permissions**.

### Balances

Balances are **calculated** from the movement register (grants, usage, carry-overs, adjustments):
no balance is typed in directly. Actions on the page grant the year's entitlement and carry over
remaining days according to the leave type's rules.

![Leave balances](../captures/en/08-conges-soldes.png)

### Requests

A submitted request follows the **approval workflow** of its type; the balance is only debited on
approval and credited back if the leave is cancelled or the employee is recalled. HR can enter a
request on behalf of an employee, cancel it, interrupt it (recall) or record the return.

![Leave requests](../captures/en/08-conges-demandes.png)

### My requests (employee portal)

The employee sees their balances, files a **new request** (public holidays are excluded from the
count, half days possible) and follows the status of their requests.

![My requests](../captures/en/08-mes-demandes.png)

### My approvals

Each approver finds in **My approvals** the requests awaiting their opinion or decision (leave,
missions…). They can **Approve**, **Send back for more information** or **Reject** (reason
required). A requester never approves their own request.

![My approvals](../captures/en/08-mes-validations.png)

### Approval workflows

Workflows are configured in **Settings → Approval workflows**, and their steps in **Workflow steps**: for each subject (leave,
mission…), a series of steps, each assigned to the line manager, a role or a person, as an
**opinion** or a **decision**. In the example: line manager opinion, then decision by the
Directorate general.

![Leave approval workflow](../captures/en/08-circuit.png)

---

## 9. Payroll

Menu **Payroll → Payroll**. This module requires two-step verification.

> **Official rules.** The components, rates, scales and tax brackets in this guide are
> **examples**. Each institution enters its own rules from the texts in force; nothing is pre-filled.

### Configuration

- **Components**: earnings, deductions, employee and employer contributions, taxes; taxable or
  not, contributory or not, payslip section.
- **Calculation rules**: fixed amount, percentage, salary grid, bracket scale, quantity, formula
  or manual entry. A rule is **versioned**; it must be approved by someone other than its author
  and can no longer be edited afterwards: you create a new version.
- **Salary grids** and **Scales**: base salary per grade and step.
- **Exchange rates** (payroll in CDF, items in USD) and employees' **payment methods** (bank
  transfer, mobile money; account number masked, verified by another person).

![Calculation rules](../captures/en/09-paie-regles.png)

![Salary scales](../captures/en/09-paie-grilles.png)

### Payroll cycle

1. **Periods**: create the period (for example 2026-11) with its payment date.
2. **Adjustments**: arrears, corrections, recoveries, exceptional bonuses or advances attached to
   a period, approved by another person.
3. **Runs**: the payroll officer creates the run and **calculates** it (approved absences prorate
   the salary), checks the anomalies, then **submits** it.
4. **Approval**: an approver other than the preparer approves it (the number of approval levels is
   an institution setting) or sends it back.
5. **Closing**: pre-closing checks confirm in particular that every Edge server has sent its
   clock-ins. A closed payroll can no longer be recalculated.
6. **Payments**: payment batches are generated per method (bank, mobile money), approved, then confirmed.

![Payroll runs](../captures/en/09-paie-calculs.png)

![Payroll run under review](../captures/en/09-paie-calcul-detail.png)

![Payment batches](../captures/en/09-paie-virements.png)

### My payslips (employee portal)

Employees view the payslips of closed payrolls and can **print or save them as PDF**. The payslip
details earnings, deductions and employer charges, with the version of each rule used. The
payslip is a frozen record of the payroll run: its labels (position, grade, components) are those
recorded at calculation time, as entered by the institution.

![My payslips](../captures/en/09-mes-bulletins.png)

![Payslip](../captures/en/09-bulletin.png)

---

## 10. Benefits

Menu **Payroll → Benefits**.

**Individual items** (bonuses, allowances, benefits in kind, deductions) are granted to an
employee by decision, with a component, an amount (in CDF or another currency converted at the
day's rate), a validity period and the decision reference. They enter payroll once **approved by
someone other than their author**; two items of the same component cannot overlap.

![Benefits](../captures/en/10-avantages.png)

---

## 11. Recruitment

Menu **HR management → Recruitment**.

Recruitment follows the chain **plan → need → offer → applications → assessments → ranking → hiring**:

1. **Recruitment plans** per year, then **Needs** per unit and position, approved by someone other
   than the requester.
2. Bilingual **Offers** (French and English), created from an approved need, then published.
3. **Candidates** and **Applications**: candidates give consent to the processing of their data.
4. **Assessments**: screening, written test, interview…; ranking computes the consolidated score
   out of 100 and the rank.
5. **Hiring**: the selected candidate becomes an employee; the file is created from their
   identity without re-typing, optionally with a draft contract.

![Job offers](../captures/en/11-recrutement-offres.png)

![Offer record](../captures/en/11-offre.png)

![Ranked applications](../captures/en/11-candidatures.png)

---

## 12. Training and competencies

Menu **HR management → Training**.

- **Competency map**: the latest assessed level of each employee per competency, with coverage per unit.
- **Catalogue** (programmes and target competencies), **Sessions** (dates, venue, capacity,
  trainer, cost), **Participants** (enrolments and results), **Certifications** (with expiry
  date), **Competency assessments**, training **Needs**, competency **Framework**.

When a session ends, results update the participants' competency levels (never lowering them) and
the related needs are marked as addressed.

![Competency map](../captures/en/12-formations-matrice.png)

![Training sessions](../captures/en/12-sessions.png)

---

## 13. Performance reviews

Menu **HR management → Performance reviews**.

1. **Campaigns**: period, rating scale (for example out of 20) and rating bands (Very good, Good…).
2. **Criteria** and individual **Objectives** (indicator, target, weight), agreed with the employee.
3. **Reviews**: once the campaign is started, the line manager scores each criterion and
   objective; the overall score is the weighted average. Reviewers cannot review themselves.
4. After submission, the employee reads the review in **My reviews** and may contest it; the
   **final** version no longer changes.

![Reviews list](../captures/en/13-evaluations.png)

![Review record](../captures/en/13-evaluation.png)

---

## 14. Discipline and awards

Menu **HR management → Discipline and awards**. Sensitive data: every view is logged.

- **Disciplinary cases**: in a **procedure**, the employee is heard (**hearing**), then the case
  is **deliberated** before any sanction. Warnings and observations can be decided directly.
  Sanction types come from the "Sanction types" list in the settings.
- **Awards**: decorations, commendations; types come from the "Award types" list.

![Disciplinary cases](../captures/en/14-discipline.png)

![Awards](../captures/en/14-distinctions.png)

---

## 15. Missions

Menu **HR management → Missions**.

A **mission order** goes through: preparation (purpose, destination, dates, funding) → adding
**participants** (role, daily allowance) → submission → approval (configured workflow or holder of
the approval permission) → departure → return → **report** → closing. Requesters and participants
never approve their own mission; an employee cannot be on two missions at once, nor on mission
during approved leave. Mission days appear automatically in attendance ("on mission").

![Mission orders](../captures/en/15-missions.png)

The mission record shows participants, their allowances and expenses, reports and the approval
workflow, and offers a **printable mission order**.

![Mission record](../captures/en/15-mission.png)

In **My missions**, employees see their missions and **submit their report**.

![My missions](../captures/en/15-mes-missions.png)

---

## 16. Retirement and exits

Menu **HR management → Retirement and exit**.

- **Retirement forecast**: employees reaching the retirement age set by the institution within the
  chosen horizon. Until the retirement age is configured, no forecast is calculated (as in the
  screenshot: the official rule is deliberately not pre-filled).
- **Exits**: resignation, end of contract, dismissal, retirement, death, transfer out. On
  approval, the exit takes effect on its date (status "exited", assignment, grade and contract
  closed); an exit with a future date is applied automatically on that day. Final settlement,
  employment certificate and archiving follow.

![Retirement forecast](../captures/en/16-departs-previsions.png)

![Exits](../captures/en/16-departs.png)

---

## 17. Dashboards and reports

Menu **Steering → Dashboards and reports**.

- **Dashboard**: key indicators computed in real time (headcount, women, vacant positions, leave
  and missions to approve, missing documents…).
- **Workforce**: breakdown by unit, province, category, contract type, sex, status, and age pyramid.
- **Positions**, **Attendance** and **Exits**: dedicated reports.
- **Exports**: CSV files downloadable for 15 minutes; every export is recorded in the register and
  in the audit log. The nominative staff list requires a reason.

![HR dashboard](../captures/en/17-rapports.png)

![Workforce](../captures/en/17-effectifs.png)

![Planned retirements](../captures/en/17-retraites.png)

![Exports](../captures/en/17-exports.png)

---

## 18. Audit and synchronisation (Edge)

Menu **Administration → Audit and synchronisation**.

- **Audit log**: every operation in the institution (changes, views and exports of sensitive
  data, sign-ins, synchronisations), filterable by action, object, origin and period. The log is
  append-only and viewing it is itself logged.
- **Edge servers**: servers installed on sites that collect clock-ins from terminals even without
  Internet and send them to the Cloud. A server stays "in preparation" until its first
  synchronisation; its access key is generated from its record.
- **Sync batches**: each upload from an Edge server, processed only once even if sent again.

![Audit log](../captures/en/18-journal-audit.png)

![Edge servers](../captures/en/18-edge.png)

---

## 19. Settings

Menu **Administration → Settings**.

- **Settings**: values specific to the institution, grouped by module (retirement age, late
  tolerance, default hours, web check-in, maximum leave carry-over, payroll approval levels,
  contract expiry alert, mission allowance currency…). They are **versioned over time**: a new
  value applies from its date and the previous one stays in the history. No official value is pre-filled.
- **Value lists**: bilingual lists used in forms (administrative situations, sanction types,
  award types…). National values are shared and cannot be changed here.
- **Approval workflows** and **Workflow steps**: see [section 8](#approval-workflows).

![Settings](../captures/en/19-parametres.png)

![Value lists](../captures/en/19-listes-valeurs.png)

---

## 20. Appendix: demonstration accounts and roles

In a local installation (`APP_ENV=local`) the following accounts exist; password:
`DEMO_PASSWORD` from `backend/.env`, or `Sigrh-Demo-2026!` by default.

| Account | Role | Note |
|---|---|---|
| `admin@sigrh.test` | National administrator | All institutions |
| `drh@insp.test` | HR director | INSP and COUSP |
| `agent@cousp.test` | Employee | COUSP |

The screenshots also use example accounts created by the scripts in
[`docs/guide/outils`](../outils/README.md): `dg@insp.test` (Director general),
`paie@insp.test` (Payroll officer), `adjoint@insp.test` (second HR director, for approvals "by
another person"), `chef.epi@insp.test` (Head of unit) and `agent@insp.test` (employee linked to
file INSP-0005).

**Four-eyes principle.** In SIGRH, the author of a sensitive operation (contract, career event,
payroll rule, individual item, attendance correction, recruitment need, payroll…) never approves
it themselves: a second authorised person must step in.
