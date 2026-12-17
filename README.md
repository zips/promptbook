# promptbook

[![CI](https://github.com/zips/promptbook/actions/workflows/ci.yml/badge.svg)](https://github.com/zips/promptbook/actions/workflows/ci.yml)

A self-hosted library for the prompts you and your team reuse. Write a prompt once with `{{ variables }}`, then fill them in from a form and copy the result, or fetch it from a script. Every edit is kept as a version you can compare and restore.

PHP and SQLite, no framework and no dependencies. Runs on your own computer with one command, or on any PHP host.

```console
$ php bin/promptbook serve
promptbook is running at http://127.0.0.1:8080/ (Ctrl-C to stop)
```

## What it does

- **Fill in and copy.** Each `{{ name }}` in a prompt becomes a field. The preview fills in as you type, highlights what is still empty, and the Copy button copies the finished prompt.
- **Versions.** Saving a changed text makes a new version, with an optional note about what changed. See the history, compare any two versions line by line, and restore an old one.
- **Search and tags.** Find prompts by any word in the title, description, tags or text.
- **From scripts.** `promptbook get` and a JSON API give you a filled-in prompt from the same library, so the prompt your app sends is the one your team edits.
- **Export and import** everything, with history, as one JSON file.
- A new library starts with three example prompts (a summary, a code review and a customer reply) to show how variables work. Set `PROMPTBOOK_EXAMPLES=0` to start empty.

## Install

You need PHP 8.1 or newer with the `pdo_sqlite` and `mbstring` extensions, which most PHP installs have.

```bash
git clone https://github.com/zips/promptbook
cd promptbook
php bin/promptbook serve
```

Then open http://127.0.0.1:8080/. The library is saved in `data/promptbook.sqlite`; set `PROMPTBOOK_DB` to keep it somewhere else.

To share it with your team, run it on a server behind HTTPS and set a password:

```bash
PROMPTBOOK_PASSWORD='a long passphrase' php bin/promptbook serve --host 0.0.0.0 --port 8080
```

On Apache or nginx, point the site at the `public` folder and send requests that are not files to `public/index.php` (the included `.htaccess` does this on Apache). PHP's built-in server is fine for one person or a small team.

## Writing prompts

Put `{{ name }}` wherever a value goes. Names are letters, digits and underscores. The same name can appear several times and is filled in everywhere.

```text
Summarize the text below for {{ audience }}.

<text>
{{ text }}
</text>
```

Values are filled in once and not read again, so a value that itself contains `{{ something }}` is copied as typed. An empty field leaves its `{{ name }}` in place and is reported as missing.

## Command line

```bash
php bin/promptbook list                     # slug, version, variables and title of each prompt
php bin/promptbook list review              # search
php bin/promptbook get code-review --var language=Go --var-file diff=change.patch
git diff | php bin/promptbook get code-review --var language=Go --var-file diff=-
php bin/promptbook get code-review --version 3 --allow-missing
php bin/promptbook export backup.json
php bin/promptbook import backup.json
```

`get` prints the filled-in prompt. It exits with 1 when a variable is left empty, so a script cannot send a half-finished prompt by mistake, unless you pass `--allow-missing`.

## JSON API

| Request | Returns |
| --- | --- |
| `GET /api/prompts?q=&tag=` | Every prompt with its slug, title, tags, version and variables |
| `GET /api/prompts/{slug}?version=` | One prompt with its text |
| `POST /api/prompts/{slug}/render` | The filled-in text and any missing variables |

```bash
curl -X POST http://127.0.0.1:8080/api/prompts/code-review/render \
  -H 'Authorization: Bearer a long passphrase' \
  -d '{"variables": {"language": "Go", "diff": "..."}, "version": 2}'
```

```json
{ "slug": "code-review", "version": 2, "text": "Review this Go change ...", "missing": [] }
```

When a password is set, send it as a Bearer token. Leave out `version` to use the latest.

## Security

- With no password, anyone who can reach the server can read and change the prompts. It listens on 127.0.0.1 unless you choose another address.
- Forms carry a per-session token against cross-site requests; the session cookie is `HttpOnly` and `SameSite=Strict`.
- Pages send a Content Security Policy that allows only promptbook's own script and styles, and everything shown is escaped.
- There is one shared password, not separate accounts, and no limit on sign-in attempts beyond a short delay: put it behind HTTPS, and behind your own sign-in if it faces the internet.

## Develop

```bash
php tests/run.php
```

The tests cover the template engine, the diff, the library on an in-memory database, the pages and API (run in-process, including the password and form tokens), and the command line.

MIT licensed.
