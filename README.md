# SIGRH — Système Intégré de Gestion des Ressources Humaines

Plateforme Web multi-institutions de gestion des ressources humaines pour les établissements
publics de santé de la République Démocratique du Congo (INSP, COUSP, directions du ministère,
divisions provinciales, hôpitaux, programmes).

*Integrated HR management platform for public-health institutions in the DRC. The application
is bilingual (French and English).*

## Pile technique

Next.js + TypeScript (interface), Laravel (API et règles métier), PostgreSQL (données, RLS),
Redis (cache, files), MinIO/S3 (documents), Docker. Hébergement hybride : Cloud central et
serveurs locaux (Edge) pour la collecte des pointages hors connexion.

## État

| Phase | Statut |
|---|---|
| Cahier des charges | [docs/cahier-des-charges.md](docs/cahier-des-charges.md) |
| Conception de la base de données (MCD, MLD, MPD, dictionnaire) | [docs/database](docs/database/README.md) |
| Architecture Laravel, Next.js, API | À venir |
