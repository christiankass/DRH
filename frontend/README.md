# SIGRH — Interface Next.js

Interface Web bilingue (`/fr`, `/en`) du SIGRH. Architecture :
[docs/architecture/02-frontend-nextjs.md](../docs/architecture/02-frontend-nextjs.md).

```bash
cp .env.example .env.local   # SIGRH_API_URL vers l'API Laravel
npm install
npm run dev                  # http://localhost:3000
```

| Commande | Rôle |
|---|---|
| `npm run i18n:check` | vérifie que `messages/fr.json` et `messages/en.json` ont les mêmes clés |
| `npm run lint`, `npm run typecheck`, `npm run build` | contrôles de la CI |

Le jeton de l'API reste côté serveur (cookie `httpOnly`) ; le navigateur ne parle qu'à Next.js.
En HTTP local avec `next start`, définir `COOKIE_SECURE=false`.
