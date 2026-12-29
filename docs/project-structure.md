# Laravel project layout

| Folder | What to edit |
| --- | --- |
| `app/Http/Controllers` and `app/Actions` | Request handling, validation and account actions |
| `app/Services` | Business rules, database access, backup and recovery |
| `app/View/Composers` | Data for the homepage, portal layouts and forms |
| `resources/views` | Blade pages, layouts and reusable partials |
| `public/js` | Browser scripts for Blade pages, including `portal/` |
| `resources/js` | Vue and Inertia application sources |
| `resources/css/design` and `public/css` | Tailwind component sources and standalone styles |
| `database/migrations` | Laravel schema migrations |
| `database/migrations/care` | Optional changes for the existing care database |
| `database/factories` and `database/seeders` | Factories and seed data |
| `routes` | URL and middleware definitions |
| `public/images` | Gallery images. Site icons live in `public/` |
| `public` | Web entry point, generated assets and user uploads |

Run `node scripts/build-design.mjs` after editing Tailwind sources. Edit the Blade page scripts in `public/js` and gallery images in `public/images`. Run `node --test tests/js/*.test.cjs` to test the browser scripts.

The care database must already have a Child table. The existing `php artisan care:enable-child-photos` command applies the optional photo migration on the configured default connection. It does not drop existing photo paths. The main migrations do not recreate all external databases. Check the target connection before running any migration.
