# Limbaga’s Hitoan: Food Ordering System (full stack)

The same system as before, now split into two parts that talk to each other over HTTP:

```
api/        PHP REST API  +  MongoDB   (all the rules, data, and security)
frontend/   React (Vite) single-page app (everything people see and click)
```

Same features as before: customers register, browse the menu, and place pickup or dine-in orders; staff
(Admin, Cashier, Manager) take counter orders, bill and print receipts, manage the menu, read sales
reports, and manage users.

## Run it on your computer

You need PHP 8.1+ with the `mongodb` extension, Composer, MongoDB, and Node 18+.

**1. API**

```bash
cd api
composer install
cp .env.example .env          # then open .env and set JWT_SECRET (see the comment inside)
php bin/seed.php --demo-menu  # creates indexes, an admin user, and a few sample dishes
php -S localhost:8000 -t public
```

`seed.php` prints the admin username and password once. Change the password after your first login.
If MongoDB already has your old data, you can skip `--demo-menu`. Nothing existing is overwritten.

**2. Frontend** (in a second terminal)

```bash
cd frontend
npm install
npm run dev
```

Open <http://localhost:5173>. Staff log in at <http://localhost:5173/staff/login>.

In development, Vite forwards `/api` and `/uploads` to `localhost:8000`, so you do not need to touch CORS.

## How the pieces talk

The browser keeps a signed login token (JWT) and sends it as `Authorization: Bearer …` on every call.
The API checks the token **and re-reads the user from MongoDB** each time, so deleting a user or
changing a role takes effect immediately. Prices are always re-read from the database when an order is
placed; the browser is never trusted for them.

| Who | Method and path | What it does |
|---|---|---|
| anyone | `GET /api/menu` | Available menu items |
| anyone | `POST /api/auth/customer/register`, `/auth/customer/login` | Customer sign-up / log in |
| anyone | `POST /api/auth/staff/login` | Staff log in (`username`, `password`, `role`) |
| logged in | `GET /api/auth/me` | Who the token belongs to |
| customer | `POST /api/customer/orders`, `GET /api/customer/orders` | Place and list own orders |
| any staff | `GET /api/staff/dashboard` | Today's numbers and recent orders |
| Admin, Cashier | `POST /api/staff/orders` | Create a counter order |
| Admin, Cashier | `GET /api/staff/orders?status=Pending`, `GET /api/staff/orders/{id}` | List / one order |
| Admin, Cashier | `POST /api/staff/orders/{id}/pay` | Confirm payment (`method`, `received`) |
| Admin, Manager | `GET/POST /api/staff/menu`, `POST /api/staff/menu/{id}`, `DELETE /api/staff/menu/{id}` | Manage menu (photos via multipart) |
| Admin, Manager | `GET /api/staff/sales?range=today\|week\|month\|custom` | Sales report |
| Admin | `GET/POST /api/staff/users`, `PUT/DELETE /api/staff/users/{id}` | Manage staff accounts |

Errors always look like `{ "error": "message" }` with a matching HTTP status (401 log in, 403 wrong role,
404, 409 conflict, 422 invalid input).

## Putting it online

* **API:** point your web server's document root at `api/public/` (the included `.htaccess` is for Apache;
  for nginx send everything that is not a real file to `index.php`). Set `JWT_SECRET`, `MONGO_URI`
  (for example a MongoDB Atlas string), and `CORS_ORIGIN=https://your-frontend-domain` in `api/.env`.
  Make `api/public/uploads/menu/` writable.
* **Frontend:** set `VITE_API_URL=https://your-api-domain` in `frontend/.env`, run `npm run build`, and upload
  `frontend/dist/`. The `_redirects` and `.htaccess` files in `public/` make page refreshes work on
  Netlify and Apache. On nginx use `try_files $uri /index.html;`.
* Use HTTPS for both. Tokens are kept in the browser's `localStorage`, which is standard for a
  single-page app but means you should keep the site free of third-party scripts.

## What changed from the PHP-pages version

* The old server-rendered pages (`pages/`, `customer/`, `includes/`) are replaced by `api/` and `frontend/`.
  The business rules were ported as they were: 3 pending online orders per customer, login lockout after
  5 wrong passwords, no deleting a user who processed orders, paying an order only once, and so on.
* Browser sessions + CSRF tokens are replaced by JWT tokens (no cookies means no CSRF to worry about).
* The database layout is unchanged, so existing MongoDB data keeps working. Payments now also store
  `received_by_id`. The old "can this user be deleted?" check compared against a field that was never saved,
  so it could never find a user's orders; it now checks the fields that are really stored.
* New small touches: the customer's "My orders" page and the cashier's billing list refresh themselves, so an
  online order shows up at the counter, and "Paid" shows up for the customer, without reloading.
