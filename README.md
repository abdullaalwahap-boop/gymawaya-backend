# GYMAWAYA API

Backend for the GYMAWAYA site (Suez gyms directory + equipment store).
Plain PHP + PDO. No composer, no framework — it runs on shared hosting.

## Live

Base URL: `https://tabiby.page.gd/gymawaya-api`

| Method | Path | What it does |
| --- | --- | --- |
| GET | `/api/v1/health` | service status and row counts |
| GET | `/api/v1/gyms?search=&area=` | gyms list, ordered by live crowd |
| GET | `/api/v1/gyms/{slug}` | one gym with gallery, payments, trainers |
| POST | `/api/v1/gyms/{slug}/checkin` | registers a check-in and returns the new live count |
| GET | `/api/v1/products` | store products |
| POST | `/api/v1/orders` | `{product_id, customer_name, phone, notes}` creates an order |

## Storage

`db.php` uses SQLite (`data/gymawaya.sqlite`) by default and creates + seeds the
tables on first request. Set `GYMA_DB_HOST`, `GYMA_DB_NAME`, `GYMA_DB_USER`,
`GYMA_DB_PASS` in the environment to switch to MySQL — the same schema is used.

Tables: `gyms`, `products`, `orders`, `checkins`.

## Deploy

Upload `index.php`, `db.php` and `.htaccess` into a folder on the host
(for example `htdocs/gymawaya-api/`). The `.htaccess` sends every request to
`index.php`. Make sure the folder (or its `data/` subfolder) is writable for the
SQLite file, or point the MySQL environment variables at a database.

## Frontend

The static site reads this API when `window.GYMAWAYA_API` is set:

```html
<script>window.GYMAWAYA_API = "/gymawaya-api";</script>
```

With no API configured the site falls back to its built-in local data.
