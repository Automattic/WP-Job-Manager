# AGENTS.md

Instructions for AI coding agents working in this repository.

## Before you open a PR

### Review before you ask for review

Do not open a PR or mark the work complete until you have reviewed the entire branch against `trunk`. Repeat the review after each round of changes. If you cannot complete the review, explain what blocked it to the contributor and stop before opening the PR.

1. Simplify first, because simplifying can introduce bugs of its own. In Claude Code, run `/simplify`.
2. Then ask a separate reviewer subagent to review the full diff if one is available. Otherwise, review it yourself. Check the change against the linked issue or, if there is none, the contributor's request. Use the `requesting-code-review` skill from [superpowers](https://github.com/obra/superpowers/tree/main), which works in Claude Code, Codex and other agents. In Claude Code, `/code-review` also works.

Without these, use your tool's equivalents: a pass for needless complexity, then a code review for correctness, security, and whether the change does what the issue asks.

Repeat both steps until only minor findings, or none, are left. Fix the bugs your change introduces. If the review finds a bug that was there before your change, open an issue for it or mention it in the PR description; don't widen the PR to fix it. The exception is a security bug that was there before: issues and PRs are public, so tell the contributor to report it through [HackerOne](https://hackerone.com/automattic/) instead, and leave it out of the PR, commits and comments.

### Test your change

Set up the site as below, then run `make lint` and `make test`. Passing tests aren't enough, so try the change on a running site before you ask for review, and again after changes from review. For a bug, reproduce it first, then check that the fix makes it go away. For a feature, go through what the issue asks for. A change that can't affect a running site, such as tests or tooling, doesn't need the site check, but still needs `make lint` and `make test`: follow steps 1 and 2 below, then run `make test-up` instead of `make up`. Only a docs-only change can skip those too. Say so in the PR description if you skip either.

To set up the site:

1. Run `make install`, then `npm run build:assets`. Built files aren't in git, and without them the plugin's scripts and styles don't load. Build again after changing anything in `assets/js` or `assets/css`, or the site keeps running the old code.
2. Check `docker ps`. All checkouts share the `wp-job-manager` Docker project names, so if `wp-job-manager` containers are already running and you didn't start them from this checkout, ask the contributor first. Otherwise `make test` can test the other checkout's code.
3. Run `make up`. The site is at http://localhost:8888 (admin/password), with this checkout as the plugin, and the PHPUnit site is on port 8889. If another project is using port 8888, run `make test-up` for the PHPUnit site and `COMPOSE_PROJECT_NAME=wp-job-manager WP_ENV_PORT=8890 npx @wordpress/env start` for the development site. Don't set `WP_ENV_PORT` for `make up`: it would put both sites on the same port.

`make test` looks for the plugin in a folder named `wp-job-manager`. If it can't find it, the checkout folder has a different name.

If the contributor asks for help testing, set up the site for them, then give them the steps to check the change, and to reproduce the bug if there is one.

### Write the PR description

`gh pr create --body` skips the PR template, so copy its sections from `.github/PULL_REQUEST_TEMPLATE.md` yourself. Under `### Release Notes`, write a line for site owners. Leave it empty only if they won't notice the change, because an empty section keeps the PR out of the changelog.

## Agent skills

### Issue tracker

GitHub Issues on `Automattic/WP-Job-Manager`. See `docs/agents/issue-tracker.md`.

### Triage labels

Two-axis mapping: `[Status] Accepted` (approved in principle) plus `ready-for-agent` / `ready-for-human` (verified current and self-contained). See `docs/agents/triage-labels.md`.

### Domain docs

Single-context (`CONTEXT.md` + `docs/adr/` at repo root). See `docs/agents/domain.md`.

## Contributor conventions

For human contributor docs that also bind agents — branch naming, PR style, coding standards, test setup, localisation — read:

- `docs/CONTRIBUTING.md` — getting started, coding guidelines, PR review
- `readme.md` — WordPress.org-facing plugin readme
- `tests/README.md` — unit test setup and conventions
- [Git Flow and PR Review wiki](https://github.com/Automattic/WP-Job-Manager/wiki/Our-Git-Flow-and-PR-Review)
