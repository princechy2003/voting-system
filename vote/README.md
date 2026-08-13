# IT Club Election 2026 — Voting System (Phase 1)

A simple, secure voting system for a college IT Club election: ~100 members
each get a login, vote once for 5 positions, and the admin can watch turnout
and view results. Built with plain PHP, PDO/MySQL, HTML/CSS/JS and Chart.js —
no frameworks, no external services.

## How it works, in one paragraph

Each voter has an account in the `voters` table with a `has_voted` flag.
Votes are stored in a separate `votes` table that has **no voter_id column at
all** — so once a vote is recorded, nothing in the database links it back to
who cast it. Submitting a vote is a single database transaction that locks
the voter's row, re-checks `has_voted`, validates every selection against the
`candidates` table, inserts the vote, flips `has_voted` to 1, and commits (or
rolls back entirely on any error). That row lock is what actually stops
double-clicks, page refreshes, back-button resubmits, and two tabs racing
each other — not JavaScript.

## Project structure

```
it-club-voting/
├── config/database.php        PDO connection settings
├── includes/
│   ├── auth.php                voter session + login guard
│   ├── admin_auth.php          admin session + login guard
│   ├── admin_header.php        shared admin nav bar
│   ├── csrf.php                CSRF token helpers
│   ├── functions.php           shared helpers, POSITIONS, photo upload
│   └── spreadsheet_reader.php  minimal CSV/XLSX reader for import
├── assets/
│   ├── css/style.css
│   ├── js/app.js                ballot confirmation modal + double-submit guard
│   └── uploads/candidates/      candidate photo storage (PHP execution blocked)
├── admin/
│   ├── login.php / logout.php
│   ├── index.php               dashboard (stats + Chart.js results)
│   ├── voters.php               list/add/edit/disable voters, select-all + bulk delete
│   ├── generate_voters.php      bulk-generate accounts, streams CSV once
│   ├── import_voters.php        CSV/XLSX voter import
│   ├── candidates.php           add/edit/remove candidates + photo upload
│   ├── results.php              results table + bars, grouped by position
│   └── export.php               CSV export (voter list / results)
├── login.php / logout.php
├── vote.php                     the ballot
├── submit-vote.php              transactional vote handler (POST only)
├── success.php
├── database/
│   ├── schema.sql
│   └── migration_002_profile_photo_import.sql
└── exports/                     scratch folder if you save CSVs to disk
```

**One deliberate deviation from a literal file-by-file spec:** the ballot
confirmation ("Confirm Your Vote" screen with Go Back / Confirm Vote) is
implemented as an in-page modal on `vote.php` (see `assets/js/app.js`)
rather than a separate `confirm-vote.php` page. This keeps the voter on one
page with no extra reload, but the requirement — show the reviewed
selections and require an explicit second confirmation before the real POST
fires — is met exactly. The actual submission still goes through
`submit-vote.php`, which is the only place a vote is ever written, and it
re-validates everything server-side regardless of what the browser sent.

## Installation

1. Install XAMPP, WAMP, or Laragon and start **Apache** and **MySQL**.
2. Open phpMyAdmin (or any MySQL client) and run `database/schema.sql`.
   This creates the `it_club_voting` database, all four tables, one seed
   admin account, and a few sample candidates.
3. **Change the admin password immediately.** The seed hash in
   `schema.sql` is a placeholder. Generate a real one:
   ```
   php -r "echo password_hash('YourNewPassword', PASSWORD_DEFAULT);"
   ```
   Then in phpMyAdmin/SQL:
   ```sql
   UPDATE admins SET password_hash = '<paste the hash>' WHERE username = 'admin';
   ```
4. Copy the `it-club-voting/` folder into your server's web root
   (e.g. `htdocs/` for XAMPP, `www/` for Laragon).
5. Edit `config/database.php` with your MySQL host/user/password if they
   differ from the defaults (`localhost` / `root` / empty password).
6. No Composer install is required to run the site — it's plain PHP with
   no third-party packages. `composer.json` is included only to document
   the PHP/PDO requirements.
7. Open the site in a browser, e.g. `http://localhost/it-club-voting/`.

## URLs

| Purpose | URL |
|---|---|
| Voter login | `/login.php` |
| Voter ballot | `/vote.php` (redirects here after login) |
| Admin login | `/admin/login.php` |
| Admin dashboard | `/admin/index.php` |

## Running the election

1. **Add candidates.** Admin → Manage Candidates → add each candidate under
   President, Vice-President, Secretary, Treasurer, and PR.
2. **Create voter accounts.** Admin → Manage Voters →
   "Generate Voter Accounts": set a Member ID prefix (e.g. `KITC`) and a
   count (e.g. `100`). This creates the accounts and immediately downloads
   a CSV with each member's Member ID, Name, Username, and one-time
   temporary password. **This CSV is the only place the plaintext password
   ever exists — the database only ever stores a bcrypt hash.** Distribute
   it to members over a private channel (in person, sealed handout, etc.)
   and delete the file afterward. You can also add individual voters one
   at a time from the same page.
3. **Share the voter login URL** with members and let the election run.
   Each member logs in, selects one candidate per position, reviews their
   choices in the confirmation screen, and confirms. They cannot vote
   again from that account afterward.
4. **Watch turnout** on the admin dashboard (`Total Members`, `Votes Cast`,
   `Not Voted`, `Turnout %`) at any time — refresh the page for the latest
   numbers, live updates aren't needed for Phase 1.
5. **View results** on Admin → Results: a table and bar chart per position
   with vote counts and percentages. The dashboard also shows a Chart.js
   bar chart per position.
6. **Export.** Admin → Voters → "Export Voter List (CSV)" gives Member ID /
   Name / Username / Voting Status (never vote content). Admin → Results →
   "Export Results (CSV)" gives Position / Candidate / Votes / Percentage.

## Phase 1.1 additions

A few things were added on top of the original Phase 1 build:

- **Candidate photos.** Admin → Manage Candidates now has a photo upload
  (JPG/PNG/WEBP, max 3 MB) when adding or editing a candidate. Photos are
  stored in `assets/uploads/candidates/` under a random filename (never the
  original filename) and shown next to the candidate on the ballot, in
  results, and in the candidates table. If you're upgrading an existing
  database, run `database/migration_002_profile_photo_import.sql` first.
- **Extra voter profile fields.** `voters` now also has `email`, `phone`,
  `academic_level`, `section`, `primary_interest`, and `assigned_track` —
  all optional. They're editable inline in Admin → Manage Voters, included
  in the "Add a Single Voter" form, and included in the voter list CSV
  export. They have no effect on login or voting — pure record-keeping.
- **Select-all + bulk delete.** Admin → Manage Voters has a checkbox per
  row, a "Select all" checkbox, and a "Delete Selected" button. Deleting a
  voter account only removes their login — it can never affect a recorded
  vote, because votes have no `voter_id` to begin with (see the anonymity
  design above).
- **CSV / Excel import.** Admin → Manage Voters → "Import Voters" accepts a
  `.csv` or `.xlsx` file. Header names are matched loosely (e.g. "Member
  ID", "Full Name", "Active Email Address" all work), and only Member ID,
  Name, and Username are required — everything else is optional. Existing
  Member IDs are updated in place; new ones are created (with an
  auto-generated password if none is given). If two rows would end up with
  the same username, the importer appends `-2`, `-3`, etc. to keep them
  unique, and tells you exactly which ones it changed on the results page.
  XLSX import uses PHP's built-in `zip` extension (enabled by default on
  XAMPP/WAMP/Laragon) — no Composer packages required. If that extension
  isn't available, save your spreadsheet as CSV instead.

## Security notes

- Passwords (voter and admin) are stored with `password_hash()` /
  `password_verify()` — never plaintext.
- All database access uses PDO prepared statements (no string-built SQL).
- Every state-changing form includes a CSRF token, verified server-side.
- Session IDs are regenerated on login (voter and admin) to prevent
  session fixation. Voter and admin sessions use separate cookie names and
  never share state.
- All output is passed through `htmlspecialchars()` before being echoed.
- Login attempts are rate-limited: 5 failed attempts locks the account for
  10 minutes (both voter and admin logins).
- The one-time-vote guarantee is enforced with a `SELECT ... FOR UPDATE`
  row lock inside a transaction — not just a `has_voted` check in PHP —
  so it holds up even under concurrent requests.
- Admin pages all call `require_admin_login()`; voter pages all call
  `require_voter_login()`. Neither session type can access the other
  area.
- Vote content (the `votes` table) has no foreign key to `voters`, so an
  admin querying the database can see aggregate turnout and results but
  cannot join a specific voter to a specific ballot.
- Candidate photo uploads are validated by MIME type (not just extension),
  capped at 3 MB, renamed to a random filename on save (the original
  filename is discarded), and `assets/uploads/.htaccess` blocks PHP
  execution inside the uploads folder even if something slipped through.

## Testing checklist

Use `database/schema.sql`'s sample candidates, then generate a small batch
of test voters (e.g. count = 5) and walk through:

1. Log in with a valid voter account.
2. Log in with a wrong password (repeat 5x to confirm the lockout).
3. Try submitting the ballot with a position left blank — the Submit
   button stays disabled until all five are selected.
4. Submit a complete ballot, confirm in the modal, and land on the
   success page.
5. Try to vote again with the same account — you should see "You have
   already submitted your vote."
6. Refresh `vote.php` / `success.php` after voting — no duplicate vote is
   created.
7. Open the ballot in a second tab before voting and submit from both —
   only one vote is recorded (the row lock serializes the two requests).
8. Try to open any `/admin/*.php` page without an admin session — you're
   redirected to `/admin/login.php`.
9. Manipulate a candidate ID in the POSTed form to a nonexistent or
   wrong-position ID — `submit-vote.php` rejects it and the vote is not
   recorded.
10. Check `admin/results.php` and `admin/index.php` — vote counts and
    percentages per position should sum correctly, and turnout should
    match `votes cast / total members`.
11. Confirm `admin/voters.php` shows Voted/Not Voted per account but there
    is no page or query anywhere that reveals which candidate a specific
    voter chose.

Fix anything that doesn't match before opening the election to members.
