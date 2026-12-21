# Working on the code

> **Work on a spare Linux server or virtual machine.** The panel runs real system commands as root. A local
> web server doesn't protect your computer from them.

## What is where

```text
backend/                 Laravel API, server operations and Pest tests
frontend/                Next.js interface and its tests
install.sh               the installer
SUPPORTED_PLATFORMS.md   what differs per Ubuntu version
```

## Backend

PHP 8.4, Laravel 13 and SQLite. [backend/README.md](backend/README.md) explains the setup: Composer, database,
queue and scheduler. Don't use the `composer setup` and `composer dev` scripts of the Laravel skeleton for this.

The backend also builds a few small assets with Vite: `npm ci && npm run build` inside `backend/`.

## Frontend

Node.js 24 or newer, Next.js 16, React 19 and Tailwind 4.

```bash
cd frontend
npm ci
```

Create `frontend/.env.local`:

```dotenv
NEXT_PUBLIC_API_URL=http://localhost:8000
NEXT_PUBLIC_APP_URL=http://localhost:3000
```

Then run `npm run dev`, with the backend running next to it. Use the same host name in both addresses, or the
login won't work. The backend's CORS and Sanctum settings must allow the frontend's address.

## Before you open a pull request

```bash
# in backend/
composer test
vendor/bin/pint --test
vendor/bin/phpstan analyse --no-progress

# in frontend/
npm run lint
npm test
npm run build
```

- Never change a database migration that has been released. Add a new one that can be undone.
- Write Pest tests for backend changes. For a changed endpoint, also test the validation and the permissions.
- Put every text users see in the translation files, in all eight languages.
- Follow the existing structure: services, form requests, resources and policies. Server commands don't belong
  in controllers.
- Don't commit secrets or generated files.

We can only accept code from outside with a signed contributor agreement. We'll publish it here before we
accept the first contribution.
