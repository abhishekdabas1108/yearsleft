# Years Left · yearsleft.sthyr.in

A free lifespan-habit calculator by STHYR.

- `index.html` – the whole page (questions, live gauge, results, PDF report, forms)
- `submit.php` – receives feedback and email sign-ups; saves them to `domains/sthyr.in/yearsleft-data/*.csv` on the server, outside the website (not in this repo) and emails a copy

Hostinger deploys this repository to `public_html/yearsleft`. The CSV data lives only on the server, outside the deployed folder, so deploys never touch it.

Updates: push to `main` and Hostinger deploys automatically.
