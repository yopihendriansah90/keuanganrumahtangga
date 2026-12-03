# Repository Guidelines

## Project Structure

Harmoni Kas is a Laravel household finance application.

- Laravel code is in [app/](app/), [routes/](routes/), and [database/migrations/](database/migrations/). Blade templates and Vite assets are in [resources/](resources/). PHPUnit and Vibium checks are in [tests/](tests/).

- `SPEC.md` defines product behavior, acceptance criteria (`AC-xx`), and technical constraints.
- `TASKS.md` tracks implementation tasks (`T-xx`) and their dependencies. `CHECKLIST.md` maps them to QA scenarios (`U-xx`). Keep these references in sync when behavior changes.
- `referensi desain/` contains `code.html` prototypes and `screen.png` screenshots. Use `referensi desain/harmoni_kas/DESIGN.md` for the design system.

## Build and Development

Open a reference `code.html` directly in a browser. Follow README.md for local configuration, then use these commands from the application root.

- `php artisan serve` starts the local Laravel server.
- `npm run dev` watches frontend assets and serves them through Vite.
- `npm run build` builds production assets. Verify the app serves them with the Vite dev server stopped.
- `php artisan test` runs the Laravel test suite against the configured test database.

## Coding Style

For new PHP code, follow Laravel conventions with four-space indentation, `PascalCase` classes, and `camelCase` methods. Use Bahasa Indonesia for user-facing copy, whole rupiah amounts, and `Asia/Jakarta` for application dates. Share transaction logic across web and Telegram, and use database transactions to keep balances and ledger entries consistent.

## Testing

Use Laravel feature tests for backend behavior and a separate MySQL test database for balance and concurrency checks. Cover permissions with at least two households. Use Vibium for end-to-end browser checks and attach evidence to the relevant `U-xx` scenario. Use integration fakes locally and verify Telegram receipt processing through Groq in staging.

## Commits and Pull Requests

Git history is unavailable in this checkout. Use short, imperative commit subjects such as `Add wallet ownership checks`. In pull requests, summarize the change, reference relevant `T-xx` and `AC-xx` IDs or issues, report verification results, and attach screenshots for UI changes.

## Agent Instructions

<!-- codebase-memory-mcp:start -->
For structural codebase exploration, use the installed `codebase-memory` skill.
<!-- codebase-memory-mcp:end -->
