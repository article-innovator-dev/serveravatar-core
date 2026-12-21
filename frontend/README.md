# ServerAvatar Core: the interface

The web interface of the panel. It only shows data and sends requests. All real work happens in the
[backend](../backend/README.md).

It's written in JavaScript (no TypeScript) with Next.js 16, React 19, Tailwind CSS 4, shadcn/ui, next-intl,
Axios, Zod, react-hook-form and TanStack Table.

## Start it

```bash
npm ci
cp .env.example .env.local   # then set both addresses, see below
npm run dev
```

In `.env.local`, `NEXT_PUBLIC_API_URL` is the address of the backend, without `/api` at the end.
`NEXT_PUBLIC_APP_URL` is the address of the interface. On your own machine these are
`http://localhost:8000` and `http://localhost:3000`.

## Commands

| Command | What it does |
|---|---|
| `npm run dev` | starts the development server |
| `npm run lint` | checks the code, the translations and our own interface rules |
| `npm test` | runs the tests |
| `npm run build` | makes the production build |

## Where to find what

```text
app/(auth)/    login and registration
app/(setup)/   the first steps after the installation
app/(app)/     the panel itself
app/admin/     pages for administrators
components/    ui/ holds the shadcn/ui building blocks, the other folders belong to one part of the panel
lib/           requests to the backend, form checks and helpers
i18n/          which languages there are and how one is chosen
messages/      the translations, one file per language
tests/         the tests
```
