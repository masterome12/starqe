# STARQE on Vercel

https://starqe.vercel.app runs in a Vercel container (Apache and PHP, built from
`Dockerfile.vercel`) with a free Neon Postgres database in Singapore. WAMP keeps
using MySQL: the hosted parts switch on only when `DATABASE_URL` is set.

**It is private.** Every address asks for a Vercel sign-in and lets in only
people with access to the project. `tools/deploy-vercel.mjs` refuses to deploy
if that is turned off. To check it:
`npx vercel project protection status starqe --json` must show `"all"`.

## Put a change online

    node tools/deploy-vercel.mjs

Never run `vercel deploy` in the project folder; the script uploads only what
the site needs. Code changes do not touch the online data.

To put changed help articles online (`database/seed/map_knowledge.json` or
`planner_knowledge.json`), load them here first, then copy only the three article tables:

    php tools/import_map_kb.php
    php tools/expand_kb.php
    npx vercel env run -e production -- php -d extension=pdo_pgsql tools/update-kb-online.php

## How it was set up

1. `npx vercel project create starqe`, then `npx vercel link --project starqe`
2. `npx vercel project protection enable starqe --vercel-authentication --deployment-type all`
3. `npx vercel integration add neon --billing-plan free_v3 --meta region=sin1 --meta auth=false`
4. `php tools/export-online.php` writes `storage/online/data.sql`: stations,
   barangays, help articles and settings. Drivers, bookings, chats, reports and
   history stay on this computer. The administrator gets a new password, saved
   in `storage/online/account.json`. Running it again replaces that file.
5. `npx vercel env run -e production -- php -d extension=pdo_pgsql tools/load-online.php`
   loads it, only into an empty database.
6. `node tools/deploy-vercel.mjs`

When a MySQL table changes, run step 4 to rebuild `database/postgres/schema.sql`
and make the same change in the online database before deploying.

## Test the hosted setup on this computer

Start a Postgres with an empty database, and an Apache with `pdo_pgsql` whose
DocumentRoot is `C:/wamp64/www/starqe_qa`. Then:

    QA_PG="postgres://user@127.0.0.1:5432/qa?sslmode=disable" QA_PORT=8099 node tools/qa/run.mjs unit functional system uat
