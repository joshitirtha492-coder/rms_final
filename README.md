# Rehabilitation Management System

Multi-rehab web app: a platform owner creates rehabs; each rehab's staff only see their own rehab's
data, and only the sections their role allows.

- `backend/` — Laravel 12 API (PHP 8.3), Sanctum cookie auth, spatie roles per rehab, MySQL/MariaDB.
- `frontend/` — Vue 3 + PrimeVue + Tailwind (Vite 4, works on Node 14).

## Run (development)

Database: MariaDB from XAMPP on 127.0.0.1:3307, database `rms` (see `backend/.env`).

```powershell
cd C:\Users\ASUS\arc-rehab\backend
C:\Users\ASUS\Downloads\xampp\php\php.exe artisan serve --host=127.0.0.1 --port=8000
```

```powershell
cd C:\Users\ASUS\arc-rehab\frontend
npx vite --port 5173
```

Open http://127.0.0.1:5173 (use 127.0.0.1, not localhost, so the sign-in cookie matches).

First-time setup on a new machine: `composer install`, `php artisan key:generate`,
`php artisan migrate`, `php artisan platform:create-admin`, then `npm install` in `frontend/`.

## Production build

`npx vite build` in `frontend/` writes to `backend/public/app`, served by Laravel at `/app/`.
# rms_pushpa
