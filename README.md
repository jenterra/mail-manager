# Email Rule Engine

A plain PHP web application that lets users log in with IMAP email credentials, configure up to 3 inbox rules (conditions + actions), and process matching emails on demand.

Built with **PHP, HTML, CSS, and JavaScript only** — no frameworks.

---

## Features

- **IMAP login** — credentials validated against the user's real mail server
- **3 rule slots** — Rule A (required), Rules B & C (optional)
- **7 conditions** — sender, body, subject, date, attachments, size
- **7 actions** — move, delete, forward, auto-reply, mark read/unread, download TXT
- **Dynamic form fields** — inputs change based on selected condition/action
- **AJAX rule execution** — results shown without page reload
- **Portable host discovery** — IMAP/SMTP hosts derived from the email domain at runtime

---

## Requirements

### Server

| Requirement | Notes |
|-------------|-------|
| PHP 7.4+ (8.x recommended) | |
| PHP **IMAP** extension | Required — enable in cPanel or `php.ini` |
| PHP **OpenSSL** extension | Required for SSL/TLS mail connections |
| Outbound port **993** or **143** | IMAP |
| Outbound port **587** or **465** | SMTP (forward & auto-reply) |

### Client

- Modern web browser
- Valid email account with IMAP access enabled

---

## Project Structure

```
├── index.php              # Login page
├── rules.php              # Rules form (after login)
├── run.php                # Backend: executes rules, returns JSON
├── logout.php             # Clears session
├── style.css              # Shared styles
├── start-server.bat       # Local dev server (Windows/XAMPP)
├── server-check.php       # Diagnostic tool (remove after testing)
├── includes/
│   ├── helpers.php        # Host discovery, conditions/actions config
│   └── imap_helpers.php   # IMAP matching, actions, SMTP sending
└── lib/
    ├── PHPMailer.php      # SMTP library
    ├── SMTP.php
    └── Exception.php
```

---

## Deployment

### Option 1: Shared hosting (cPanel / Apache)

1. Upload all files to your web root, e.g. `public_html/emailrules/`
2. Enable the **PHP IMAP extension** in cPanel → **Select PHP Version** → **Extensions**
3. Open `https://yourdomain.com/emailrules/`
4. Log in with a real IMAP email account

### Option 2: PHP built-in server (local development)

**Windows (XAMPP):**

```bat
D:\xampp\php\php.exe -S 127.0.0.1:8080
```

Or double-click `start-server.bat` (update the PHP path inside if needed).

Then open: **http://127.0.0.1:8080**

**Linux / macOS:**

```bash
php -S 127.0.0.1:8080
```

### Enable IMAP in XAMPP

Edit `php.ini` and uncomment:

```ini
extension=imap
```

Restart Apache or use the built-in PHP server.

---

## How Login Works

No database or hardcoded credentials. On login, the app:

1. Extracts the domain from the email address (e.g. `user@example.com` → `example.com`)
2. Tries IMAP hosts in order:
   - `imap.example.com`
   - `mail.example.com`
   - `example.com`
3. Tries ports **993** (SSL), then **143** (STARTTLS)
4. On success, stores credentials in `$_SESSION` and redirects to the rules page

SMTP for forward/auto-reply uses the same domain-based discovery (`mail.`, `smtp.`, bare domain).

---

## Rules Overview

### Conditions

| Condition | Input |
|-----------|-------|
| Sender's name contains | Text |
| Email body contains | Text |
| Subject contains | Text |
| Received before date | DD-MM-YYYY |
| Received after date | DD-MM-YYYY |
| Email has attachments | None |
| Email size is larger than (MB) | Number |

### Actions

| Action | Input |
|--------|-------|
| Move to folder | Folder dropdown (from IMAP) |
| Delete the email | None |
| Forward to address | Email address |
| Send auto-reply to sender | Textarea |
| Mark as read | None |
| Mark as unread | None |
| Download as .TXT file | None (triggers download) |

---

## Server Diagnostics

Upload `server-check.php` temporarily to verify the server environment:

```
https://yourdomain.com/emailrules/server-check.php
```

Optional login + SMTP test:

```
https://yourdomain.com/emailrules/server-check.php?test=1&email=user@domain.com&pass=yourpassword
```

**Delete `server-check.php` after testing** — it exposes server information.

### Expected results

| Check | Should show |
|-------|-------------|
| IMAP extension | YES |
| Port 993 or 143 | REACHABLE |
| Port 587 or 465 | REACHABLE (for forward/reply) |
| `discoverAndConnectImap` | YES |

---

## Troubleshooting

### Login failed

| Cause | Fix |
|-------|-----|
| IMAP extension disabled | Enable in cPanel / `php.ini` |
| Outbound port 993 blocked | Ask host to open ports 993, 143 |
| Wrong credentials | Verify email + password in webmail first |
| Domain uses non-standard mail host | App supports `imap.`, `mail.`, and bare domain only |

### Forward / auto-reply not working

| Cause | Fix |
|-------|-----|
| SMTP ports 587/465 blocked | Ask host to open outbound SMTP |
| SSL certificate mismatch | Already handled in code via `novalidate-cert` / `SMTPOptions` |
| Re-upload latest `includes/imap_helpers.php` | |

### Request failed / timeout

| Cause | Fix |
|-------|-----|
| Large inbox + attachment rules | Normal — can take 1–2 minutes |
| PHP fatal error | Check server error logs |
| Session expired | Log in again |

### Enable rule B / C not clickable

Ensure you have the latest `rules.php` and `style.css` — the Enable checkbox must stay outside the disabled form area.

---

## Security Notes

- Credentials stored in **PHP session only** (server memory)
- No credentials written to files or database
- No hardcoded domains or hosts
- Use HTTPS in production
- Remove `server-check.php` from live servers
- Do not commit real credentials to Git

---

## Tested Domains

| Domain | IMAP host | Pattern |
|--------|-----------|---------|
| teach4good.com | mail.teach4good.com | `mail.{domain}` |
| game-b.com | game-b.com | bare domain |

Works on any domain where mail is served via `imap.`, `mail.`, or the bare domain.

---

## License

Private project — all rights reserved by the client.
