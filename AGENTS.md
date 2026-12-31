## Project Conventions

```yaml
schema-version: 1
github:
  owner: SanderMuller
  repo: dipcatch
  default_base_branch: main
testing:
  backend_framework: pest
quality:
  rector: true
  pipeline: closeout
```

## Always Capture Command Output

Append `|| true` to all verification commands (tests, linting, type checks) so the output is always captured, even on failure. Without it, a non-zero exit code can hide the output, forcing an expensive second run just to read the errors.

```bash
# CORRECT — output always visible
vendor/bin/pest --filter=testName || true
vendor/bin/pint --dirty --format agent || true

# WRONG — output lost on failure, wastes time re-running
vendor/bin/pest --filter=testName
```

---

## In-App Changelog — Check Before Every Push to Main

Before you push to `main`, run the `changelog` skill over the commits you are about to push. It decides whether they earn an entry in `config/changelog.php`, the "What's new" page users read, and writes the entry if they do.

- Add an entry only for a change a user notices: a new feature, a new or dropped shop, a Pro change, or a fix to something users hit. Skip refactors, tests, tooling, review follow-ups and small polish. Most pushes add nothing.
- Write every entry in three passes: draft, simplify, then the `humanizer` skill. English only.
- Say what the user gets, not how it works: "shops now load faster and come in one by one", not which step starts first or what a progress bar replaced.
- Commit the entry with the change, or as its own commit in the same push.

---

## Parallel Agents — Per-Clone Test Database

`phpunit.xml.dist` pins `DB_DATABASE=dipcatch_test`, and every clone of this repository on one machine shares it. Two agents running the suite at once both `migrate:fresh`-wipe that database, and each corrupts the other mid-run. The signature is errors that walk the schema as it is rebuilt — `relation "users" does not exist`, then a missing column, then a different missing column — with a different set of tests failing every run. It is not a defect in the code under test.

When you work in a **Polyscope clone or git worktree**, name the test database after the clone. The `<env>` entry carries no `force` attribute, so an exported `DB_DATABASE` wins over it:

```bash
DB_DATABASE="dipcatch_test_$(basename "$(git rev-parse --show-toplevel)" | tr '[:upper:]' '[:lower:]' | sed 's/[^a-z0-9]/_/g')" vendor/bin/pest --compact || true
```

- A **serial** run creates its own database: `migrate:fresh` passes `--force` to `migrate`, which issues `CREATE DATABASE` when it is missing. Running the *whole* suite serially needs `php -d memory_limit=1G` in front of `vendor/bin/pest` and `--no-tia` after it. Without the limit, the default 128M runs out partway through and reads like a test failure. Without `--no-tia`, Pest's local test impact analysis can replay cached results instead of running a test, and it leaks memory while it records (pestphp/pest#2035).
- A **parallel** run (`composer test`) does not. Laravel's parallel-testing support connects to the base database to recreate its per-worker ones, so create the base once per clone first: `psql -h 127.0.0.1 -U postgres -c 'CREATE DATABASE "dipcatch_test_<slug>"'`.
- `--parallel` is **not** a substitute — it isolates workers inside one run, not across checkouts.
- The name is derived from the clone, never the run, so it is reused rather than multiplied. In the primary checkout keep the bare `dipcatch_test`.

Two other resources are shared and are **not** covered by this: the Herd site (a clone's `.env` still says `APP_URL=http://dipcatch.test`, so eye-verify drives the main checkout) and the `dipcatch` dev database, which carries the cache, sessions and queue as well as the app's data. Browser setup, what not to run against dev data, and teardown including an orphan sweep: **`.ai/docs/worktree-clone-isolation.md`**.

---

# Verification pipelines

This project declares three pipelines in `.config/pipeline.php`. Run
`php artisan pipeline:list` for the question each one answers, the steps it
walks, and the values `--only` accepts. It reads the config, so it cannot drift
from what runs — which a table here would.

Drive them with the `pipeline` MCP server: `open_run(pipeline: "<name>")`, then
`next_step` until the walk finishes. Name the pipeline on every call. Do not
commit, amend or check out while a walk is open — the fingerprint covers `HEAD`.

After a failed step, fix the cause and call `open_run` again, not `next_step`.

`php artisan pipeline:verify --pipeline=closeout` is the pre-PR gate. A green
`change` receipt does not answer a closeout question.

Scope with `only: "backend"` or `only: "frontend"` only when exactly one side of
the diff has something to say. Pass the same `--only=` to `pipeline:verify`. A
mistyped tag refuses the run rather than passing.

**For the change-level check, open a `change` run rather than running a suite by
hand.** Its test step is `tools/verify/affected-tests.sh`, so a bare
`vendor/bin/pest` over the suite answers a narrower question and records no
receipt.

This is about the gate, not about iterating. Running one file or one
`--filter=testName` while you work on that test is the narrowest set that covers
the change, and "Running Tests" below still governs it. Run
`affected-tests.sh` directly only for a richter-derived selection outside a walk,
and never as `php artisan test $(php artisan richter:affected-tests --plain)`,
because an empty selection from richter exits 0 and prints nothing, so a bare
substitution runs the whole suite.

---

## Product Scope — Any Shop, Not Just Supermarkets

DipCatch tracks prices at any webshop, in the Netherlands and abroad. When you describe it — in user copy, the changelog, outreach, a spec or a PR — never present it as a supermarket or grocery tool, and do not narrow a general feature such as "where to shop this week" to supermarkets.

- Supermarket support is deeper than elsewhere (weekly offers, upcoming deals, unit prices). Name it as a strength, not as the scope.
- Dutch shops have the best and widest support. Say so, but do not call DipCatch a Dutch price tracker.

---

## Public Repository — Everything You Push Is Published

`SanderMuller/dipcatch` is a public GitHub repository. A later commit, a force-push or a rename does not unpublish what a push already published. Treat every commit, branch name and PR body as permanent and world-readable, and remember that `.gitignore` names files, not classes of file — it is not a safety net.

- Never commit a secret — an API key, token, password, private key, signed URL, internal hostname or connection string. `.env.example` is the only `.env*` file that belongs in the repository, and it carries defaults and placeholders, never a working credential.
- A secret that reached `origin` is leaked, not fixable in place. Stop, tell the user to rotate the credential, and remove it from the code after that.
- Keep personal data out of the repository. Tests, factories, seeders, screenshots and documentation use fictional names and e-mail addresses. Strip session cookies, auth tokens and anything that identifies a person from a captured page fixture under `tests/Fixtures/` before you commit it. A real shop URL or public product page is fine.
- A browser-harness run under `.github/eye-verify/` leaves more than screenshots. Never commit its storage state, trace, HAR or network dump — a storage state holds a live session cookie.
- Commit messages, PR and issue text, code comments and TODOs are public too. Keep an internal host, a private URL and a real customer name out of them. The local `.test` host and a package this repository already depends on are fine.
- Keep an agent working file out of the commit — a plan, a review brief, a scratch note. `/internal` is gitignored and holds them.
- Give a workflow under `.github/workflows/` no more `permissions:` than its jobs need, and give a new ignore in `.github/zizmor.yml` a comment that states why.

---

## Release Notes vs CHANGELOG

`CHANGELOG.md` is **auto-populated by CI** on release. Do not hand-edit it.

When you need to document a user-facing change for a release, write it to `RELEASE_NOTES_<version>.md` at the repo root (already gitignored via the `RELEASE_NOTES*.md` pattern). The CI release job picks it up and promotes it into `CHANGELOG.md` as part of the tag flow.

If you find yourself editing `CHANGELOG.md` directly, stop — it will be overwritten.

The "What's new" page users read in the app is a separate log in `config/changelog.php`, owned by the `changelog` skill.

---

# Richter during development

Run a filtered blast-radius pass while writing backend PHP. `/richter-review` stays the full PR-time review (invoke-only). Procedure: `richter-during-dev` skill. Slash command: `/richter-during-dev`.

## When

Once after: (1) the first vertical slice that adds or changes an entry surface (controller, job, command, route, `AppServiceProvider` binding); (2) each `implement-spec` phase that writes `app/`; (3) evaluate / closeout.

Skip if this already ran in the conversation and no `app/` PHP changed since. Skip comments, Pint, assertion-only, and frontend-only diffs. If JS calls a new backend route, still run the slice (`affectedTests` in the output).

## Scope

`--base` is the **task** parent — the same range evaluate uses. Never default to `origin/main` on a stacked or mixed branch. Uncommitted task: `HEAD`. One commit: `HEAD~1`. Branch is this task: `origin/main`. Unrelated dirty files: `--head=HEAD`.

## Invoke

Artisan is the contract. Do not call `richter:detect-changes`. Do not filter `entryPoints` in the model.

```bash
php artisan richter:task-slice --base=<task-base>
php artisan richter:task-slice --base=<task-base> --head=HEAD
```

MCP `task-slice` and `detect-changes` (`head` included) exist from richter 0.63. Prefer the Artisan slice even when `GetDynamicTools` lists `richter`.

## Keep-set (already applied)

Keep a surface whose own file is in the diff, or that is not reached only through a hub (`config/richter.php` `task_slice`). Unexplained surfaces stay. Drop hub fan-out. `ownReach` is not a keep rule. Feature tokens are not a keep rule.

Zero `kept` is not “nothing to test”. A product loader or DTO is not a route. When `runImpact` is true, run `php artisan richter:impact "FQCN"` for each `runImpactOn` (MCP `impact` only if the namespace exists). A session test that hits the class counts even when Richter does not name it.

## Act

`unreferencedKept`: no test proves the surface — confirm coverage or add a test that names the route or command. Hazards: update callers and tests. Findings: read them. `affectedTests` is never narrowed by hubs. `affectedTestsDeterminable: true`: run `affectedTests`. `false`: run `affectedTests` when the list is not empty, then related tests; full suite at evaluate.

Richter does not read the spec. “No hazards” is not “the feature is correct.” Do not paste the raw detect-changes report.

## Running the selection

`tools/verify/affected-tests.sh` runs exactly the files `richter:affected-tests` names, and
falls back to the whole suite only when the selection is undeterminable. Use it rather than
`php artisan test $(php artisan richter:affected-tests --plain)` — an empty selection passes no
paths to `test`, which then runs everything without saying so. `tools/verify/affected-tests.test.sh`
covers the wrapper itself:

```bash
bash tools/verify/affected-tests.sh
bash tools/verify/affected-tests.test.sh tools/verify/affected-tests.sh
```

---

## Shared Redis — Keep the Key Prefix

Every project on this Laravel Cloud account shares one Redis instance. The key prefix is the only thing that separates them, so a lost prefix means one project reads and overwrites another project's cache, sessions and queues.

- Keep `REDIS_PREFIX` and `CACHE_PREFIX` app-specific. Never set either to an empty value, and keep the `Str::slug(APP_NAME)` defaults in `config/database.php` and `config/cache.php`.
- Every connection under `database.redis` inherits the top-level `options.prefix`. A per-connection `prefix` or `options` key overrides it — do not add one that clears the prefix.
- Do not use a database index for isolation. Managed Redis may allow index 0 only, and an index is not a namespace.
- A package or client that reaches Redis outside `Redis::connection()` never gets that prefix. Give it an app-scoped prefix in its own config — `queue-insights.key_prefix` is one such setting.

---

# Laravel Boost

## Tools
- Laravel Boost is an MCP server with tools designed specifically for this application. Prefer Boost tools over manual alternatives like shell commands or file reads.
- Use `database-query` to run read-only queries against the database instead of writing raw SQL in tinker.
- Use `database-schema` to inspect table structure before writing migrations or models.
- Use `get-absolute-url` to resolve the correct scheme, domain, and port for project URLs. Always use this before sharing a URL with the user.
- Use `browser-logs` to read browser logs, errors, and exceptions. Only recent logs are useful, ignore old entries.

## Searching Documentation (IMPORTANT)
- Use `search-docs` before changes that depend on Laravel ecosystem APIs, behavior, configuration, or version-specific syntax. Skip it for copy-only edits and other changes where package documentation is irrelevant. Reuse sufficient results already in context instead of searching again.
- Pass a `packages` array to scope results when you know which packages are relevant.
- Use multiple broad, topic-based queries: `['rate limiting', 'routing rate limiting', 'routing']`. Expect the most relevant results first.
- Do not add package names to queries because package info is already shared. Use `test resource table`, not `filament 4 test resource table`.
### Search Syntax
1. Use words for auto-stemmed AND logic: `rate limit` matches both "rate" AND "limit".
2. Use `"quoted phrases"` for exact position matching: `"infinite scroll"` requires adjacent words in order.
3. Combine words and phrases for mixed queries: `middleware "rate limit"`.
4. Use multiple queries for OR logic: `queries=["authentication", "middleware"]`.

## Project Rules
- This project contains committed, area-grouped rules in `.ai/rules` when that directory exists, including path-scoped framework guidelines under `.ai/rules/boost`. Before you enter plan mode or create/edit any file, you MUST first: open @.ai/rules/index.md (it maps file globs to rule files), read every rule file whose globs cover the path(s) in scope, and run `grep -rin 'keyword' .ai/rules` to catch what a path match alone misses. Do not write code until you have read and are following every matching rule. If `.ai/rules` does not exist, continue without it.

## Artisan
- Run Artisan commands directly via the command line (e.g., `php artisan route:list`). Use `php artisan list` to discover available commands and `php artisan [command] --help` to check parameters.
- Inspect routes with `php artisan route:list`. Filter with: `--method=GET`, `--name=users`, `--path=api`, `--except-vendor`, `--only-vendor`.
- Read configuration values using dot notation: `php artisan config:show app.name`, `php artisan config:show database.default`. Or read config files directly from the `config/` directory.

## Tinker
- Execute PHP in app context for debugging and testing code. Do not create models without user approval, prefer tests with factories instead. Prefer existing Artisan commands over custom tinker code.
- Always use single quotes to prevent shell expansion: `php artisan tinker --execute 'Your::code();'`
  - Double quotes for PHP strings inside: `php artisan tinker --execute 'User::where("active", true)->count();'`

---

# Deployment

- Laravel can be deployed using [Laravel Cloud](https://cloud.laravel.com/), which is the fastest way to deploy and scale production Laravel applications.

---

# Test Enforcement

- Add or update tests for behavior and logic changes when a test provides meaningful regression coverage.
- Pure copy, styling, and layout-only changes do not require new or updated tests.
- When test coverage applies, run the affected tests and ensure they pass.
- Test the changed behavior and its important failure modes, but do not add tests beyond them.
- Read the `testing-best-practices` skill before writing tests.

---

# Laravel Boost Guidelines

## Foundational Context
This application is a Laravel application running on PHP 8.6. Always use the APIs that match the installed major version of each package — do not assume a version.

Before relying on a package's API, confirm its installed version:
- PHP packages: run `composer show --direct` to list direct dependencies with versions, or `composer show <vendor/package>` for a single package.
- JS packages: check `package.json` for the installed versions.


## Skills Activation
This project has domain-specific skills available in `**/skills/**`. You MUST activate the relevant skill whenever you work in that domain — don't wait until you're stuck.

## Conventions
- You must follow all existing code conventions used in this application. When creating or editing a file, check sibling files for the correct structure, approach, and naming.
- Use descriptive names for variables and methods. For example, `isRegisteredForDiscounts`, not `discount()`.
- Check for existing components to reuse before writing a new one.

## Verification Scripts
- Do not create verification scripts or tinker when tests cover that functionality and prove they work. Unit and feature tests are more important.

## Application Structure & Architecture
- Stick to existing directory structure; don't create new base folders without approval.
- Do not change the application's dependencies without approval.

## Frontend Bundling
- If a frontend change doesn't show in the UI or you get a "Unable to locate file in Vite manifest" error, run `yarn run build` or ask the user to run `yarn run dev` or `composer run dev`.

## Documentation Files
- You must only create documentation files if explicitly requested by the user.

---

# Laravel Herd

- The application is served by Laravel Herd at `https?://[kebab-case-project-dir].test`. Use the `get-absolute-url` tool to generate valid URLs. Never run commands to serve the site. It is always available.
- Use the `herd` CLI to manage services, PHP versions, and sites (e.g. `herd sites`, `herd services:start <service>`, `herd php:list`). Run `herd list` to discover all available commands.

---


# Inertia

- Inertia creates fully client-side rendered SPAs without modern SPA complexity, leveraging existing server-side patterns.
- Components live in `resources/js/pages` (unless specified in `vite.config.js`). Use `Inertia::render()` for server-side routing instead of Blade views.
- Use `search-docs` for version-specific Inertia documentation and code examples before changes that depend on Inertia APIs or behavior.
- IMPORTANT: Activate `inertia-react-development` when working with Inertia client-side patterns.

# Inertia v3

- Use all Inertia features from v1, v2, and v3. Check the documentation before changes that use these features.
- New v3 features: standalone HTTP requests (`useHttp` hook), optimistic updates with automatic rollback, layout props (`useLayoutProps` hook), instant visits, simplified SSR via `@inertiajs/vite` plugin, custom exception handling for error pages.
- Carried over from v2: deferred props, infinite scroll, merging props, polling, prefetching, once props, flash data.
- When using deferred props, add an empty state with a pulsing or animated skeleton.
- Axios has been removed. Use the built-in XHR client with interceptors, or install Axios separately if needed.
- `Inertia::lazy()` / `LazyProp` has been removed. Use `Inertia::optional()` instead.
- Prop types (`Inertia::optional()`, `Inertia::defer()`, `Inertia::merge()`) work inside nested arrays with dot-notation paths.
- SSR works automatically in Vite dev mode with `@inertiajs/vite` - no separate Node.js server needed during development.
- Event renames: `invalid` is now `httpException`, `exception` is now `networkError`.
- `router.cancel()` replaced by `router.cancelAll()`.
- The `future` configuration namespace has been removed - all v2 future options are now always enabled.

---


# Inertia + React

- IMPORTANT: Activate `inertia-react-development` when working with Inertia React client-side patterns.

---

# Laravel 13
- Use `search-docs` for version-specific Laravel documentation and code examples before changes that depend on Laravel APIs or behavior.
- This project uses the streamlined Laravel 11+ structure: register middleware, exceptions, and routing in `bootstrap/app.php` and service providers in `bootstrap/providers.php`. There is no `app/Http/Kernel.php` or `app/Console/Kernel.php`, and commands in `app/Console/Commands/` auto-register.


## Database

- When modifying a column, the migration must include all of the attributes that were previously defined on the column. Otherwise, they will be dropped and lost.



- Laravel allows limiting eagerly loaded records natively, without external packages: `$query->latest()->limit(10);`.

### Models
- Casts can and likely should be set in a `casts()` method on a model rather than the `$casts` property. Follow existing conventions from other models.

---

# Do Things the Laravel Way

- Use `php artisan make:` commands to create new files (i.e. migrations, controllers, models, etc.). You can list available Artisan commands using `php artisan list` and check their parameters with `php artisan [command] --help`.
- If you're creating a generic PHP class, use `php artisan make:class`.
- Pass `--no-interaction` to all Artisan commands to ensure they work without user input. You should also pass the correct `--options` to ensure correct behavior.


### Model Creation

- When creating new models, create useful factories and seeders for them too. Ask the user if they need any other things, using `php artisan make:model --help` to check the available options.



## APIs & Eloquent Resources

- For APIs, default to using Eloquent API Resources and API versioning unless existing API routes do not, then you should follow existing application convention.


## URL Generation
- When generating links to other pages, prefer named routes and the `route()` function.


## Testing

- When creating models for tests, use the factories for the models. Check if the factory has custom states that can be used before manually setting up the model.
- Faker: Use methods such as `$this->faker->word()` or `fake()->randomDigit()`. Follow existing conventions whether to use `$this->faker` or `fake()`.
- When creating tests, make use of `php artisan make:test [options] {name}` to create a feature test, and pass `--unit` to create a unit test. Most tests should be feature tests.

---


# Livewire

- Livewire allows you to build dynamic, reactive interfaces in PHP without writing JavaScript.
- You can use Alpine.js for client-side interactions instead of JavaScript frameworks.
- Keep state server-side so the UI reflects it. Validate and authorize in actions as you would in HTTP requests.

---


# Pest

- This project uses Pest. Create tests with `php artisan make:test --pest {name}`.
- Do not include the test suite directory in `{name}`. Use `SomeFeatureTest`, not `Feature/SomeFeatureTest`.
- Read the `testing-best-practices` skill for guidance on coverage, naming, structure, dependency isolation, and review.
- Do not delete tests or test files without approval. They are part of the application.

## Running Tests

- Run the narrowest set of tests that covers the change. Pass a file path or `--filter=testName` to `php artisan test --compact`.
- Rerun a test after each change to it.
- Run `vendor/bin/pest` to call the test runner directly. It accepts the same file path and `--filter=testName` arguments.

---

## PHP 8.4

- Prefer `array_find`, `array_find_key`, `array_any`, and `array_all` over manual loops when not using collections, and call methods on `new Foo()` without wrapping parentheses.

---

## PHP 8.5

- Prefer `array_first`/`array_last` over manual loops when not using collections, the pipe operator (`|>`) over nested calls, and `clone($object, [...])` to modify properties while cloning.

---

# PHP

- Always use curly braces for control structures, even for single-line bodies.
- Use PHP 8 constructor property promotion: `public function __construct(public GitHub $github) { }`. Do not leave empty zero-parameter `__construct()` methods unless the constructor is private.
- Use explicit return type declarations and type hints for all method parameters: `function isAccessible(User $user, ?string $path = null): bool`
- Use TitleCase for Enum keys: `FavoritePerson`, `BestLake`, `Monthly`.
- Prefer PHPDoc blocks over inline comments. Only add inline comments for exceptionally complex logic.
- Use array shape type definitions in PHPDoc blocks.

---

# Laravel Pint Code Formatter

- If you have modified any PHP files, you must run `vendor/bin/pint --dirty --format agent` before finalizing changes to ensure your code matches the project's expected style.
- Do not run `vendor/bin/pint --test --format agent`, simply run `vendor/bin/pint --format agent` to fix any formatting issues.

---

## AskUserQuestion Phrasing

When writing an `AskUserQuestion` question, option labels, or option descriptions, **avoid first- and second-person pronouns** — `I`, `me`, `my`, `we`, `our`, `you`, `your`. In that tool the user is reading a question *from* the assistant and answering it, so the roles are inverted and these pronouns are ambiguous: the reader cannot tell whether `I`/`my` means the assistant or themselves, nor whether `you`/`your` means them or the assistant.

Name the actor explicitly instead — "the assistant" (these guidelines are shared across agents, so avoid hard-coding a product name like Claude or Copilot) and "the user" (or a concrete role) for the person answering — or rephrase to drop the pronoun entirely.

```text
❌ "Which approach do you want me to take?"
❌ "Should I keep the existing tests you wrote?"

✅ "Which approach should the assistant take?"
✅ "Keep the existing tests, or replace them?"   (pronoun dropped)
✅ "Should the assistant keep the tests already in the repo?"
```

This applies to every part of the question payload: the `question` text, each option `label`, and each option `description`.

---

## Database Safety

### Never Run Destructive Database Commands

**Do not run commands that drop, wipe, reset, or recreate a database or its tables** — regardless of flags or environment arguments. Destructive operations include, whatever the stack:

- Framework commands that drop and rebuild the schema (a "fresh", "reset", "refresh", or "wipe" migration command).
- Raw SQL `DROP` or `TRUNCATE` against any database.
- Restoring or re-importing a database over an existing one.

These destroy data. An environment flag (`--env=...`, an alternate connection name) is **not** a safety net — it only helps if a separate, correctly configured environment actually exists. If you are unsure which database a destructive command targets, do not run it.

### Test Database

- The test database is owned by the project's test runner. Let the test suite create, migrate, and tear it down — never migrate or refresh it by hand.
- If the test database gets into a broken state, ask the user to fix it rather than running destructive commands.

### Safe Operations

Safe — these advance or add to the schema without destroying data:

- Running pending migrations **forward** on a non-test database — *after* checking that the pending files only add or alter columns. A forward migration is not automatically safe: it can still drop a column or table, or delete data in a backfill. Read it first.
- Running the test suite (it manages its own database lifecycle).
- Seeding additional data without truncating existing tables.

### When a Destructive Operation Is Genuinely Needed

Stop and ask the user to run it themselves, or to confirm it explicitly. Never decide on your own that data loss is acceptable.

---

## JavaScript & TypeScript

### Control Structures

- Always use curly braces for control structures, even for a single statement.
- Never use single-line `if/return`, `if/break`, or `if/continue` statements.
- Each control-structure statement goes on its own line.

```js
// ❌ WRONG — single-line control structures
if (index === -1) break;
if (! element) return 0;
if (query === '') return;

// ✅ CORRECT — curly braces, each statement on its own line
if (index === -1) {
    break;
}

if (! element) {
    return 0;
}

if (query === '') {
    return;
}
```

## Eye-verify frontend changes (browser/runtime)

A change that renders UI calls for **seeing it run in a real browser** — type-check and linting
can't see runtime/visual bugs: stale state, dead toggles, broken scroll / sticky / fixed
behaviour, z-index show-through, async races, untranslated-key leaks.

- **When:** the diff touches code that renders to users — JS/TS that drives the DOM, or a
  server-rendered template/component.
- **How:** drive it in a real browser. Use the project's browser eye-verify harness if it
  ships one (commonly under `tools/verify/`, with a setup doc loaded on demand); otherwise the
  `frontend-quality` skill's shipped harness (`scripts/`) or a Playwright MCP server.
  DOM/console first; screenshots back up visual claims.
- **Cover every testable, name the gaps.** Derive the checklist first (ticket steps, edge
  cases, design annotations), assert one testable per check, drive full flows and mutations
  (create → round-trip → delete) — not just the happy path — and list anything you couldn't
  drive as NOT-VERIFIED. A green run that quietly skipped cases is the failure mode to avoid.
- **Verify behaviour, not just geometry** — a fixed/sticky element must also not be painted
  over, and pop-out content (dropdowns / tooltips / modals) must still escape.
- **Drive the failure path.** Most "works locally" bugs live where an endpoint fails — force
  it to fail, assert the UI shows a visible error and a way forward (not a silent hang), then
  clear the fault and assert recovery.
- **In an ephemeral clone or git worktree**, the app may be served at a different host/port
  than the canonical checkout, so the harness can silently verify the *wrong* tree — confirm
  it targets *this* checkout, and sanity-check the host serves a real page before trusting a
  green. A hard 404 on the expected page is the signature of hitting the wrong host. The
  `frontend-quality` skill's **Local dev server** section lists the project's servers and
  the command that prints this checkout's URL.
- If a harness genuinely can't run this session (no seeded data, wrong host served, no login),
  say so — record it as an explicit deferral rather than substituting reasoning for the browser
  or reporting an unqualified green.

The coverage contract, the traps that fake a green run, and fault injection are detailed in the
`frontend-quality` skill's `references/eye-verify.md`.

### Verify against the design, per element

When the change has an approved design (a mockup, a Figma frame, a ticket attachment), don't
eyeball the whole image and call it close — *"looks about right"* is how visual regressions
ship (a 4px-vs-8px radius, a lost gradient, a control 3px off-centre). Verify it **element by
element, attribute by attribute**, and record each delta as a fix or a question for the
designer. The full attribute rubric and the per-element scoring table live in the
`frontend-quality` skill's `references/design-verification.md` — that skill walks it as a
suggested step, and the `pull-requests` skill flags it before a PR.

---

## Laravel Helpers

### Diagnostic Context

Attach diagnostic context with Laravel's `Context` facade, not Sentry's `configureScope()` or `$scope->setContext()`. One `Context::add()` reaches both the logs and Sentry: Laravel adds the context to every log entry, and sentry-laravel (4.4 and later, on Laravel 11 and later) registers `LaravelContextIntegration` by default, which copies the context onto every Sentry event.

### Non-Latin Text

Some string helpers rewrite non-Latin text silently. Where the project stores or shows user content in other scripts, test any string helper with that input, because an English test case proves nothing here.

- **`Str::slug()` returns an empty string for CJK text.** It transliterates through `Str::ascii()` first, so `Str::slug('日本語のタイトル')` is `''`. Two different titles then both become `''` and compare equal. Pass `language: null` to keep the characters.
- **`Str::squish()` rewrites the ideographic space.** `\s` under the `u` modifier matches U+3000, so a full-width space becomes an ASCII space. Squish a value for comparison, not text that you store or show.

```php
Str::slug($post->title, language: null); // ✅ keeps 日本語
Str::slug($post->title);                 // ❌ '' for CJK
```

### Reading Config Values Without the Environment File

Read one leaf with `config:show`, not the `.env` line. It shows the config as the application loads it, so after `config:cache` it shows the cached value.

```bash
php artisan config:show app.url --no-ansi                              # ✅ not grep '^APP_URL=' .env
php artisan config:show database.connections.mysql.database --no-ansi  # ✅ not grep '^DB_DATABASE=' .env
```

- **Never show a whole section.** `config:show app` prints `APP_KEY`, and `config:show database.connections.mysql` prints the password.
- **Never print `env()`, `getenv()`, `$_ENV` or a credential `config()` value** through `tinker`, the Boost `tinker` tool, or `php -r`.
- **Never run `env:encrypt` in the session.** It prints the encryption key.

To check a credential, print only whether it is set. The `has()` check tells a wrong key path from an empty value:

```bash
php artisan tinker --execute="echo config()->has('services.postmark.token') ? (filled(config('services.postmark.token')) ? 'set' : 'missing') : 'no such key';"
```

---

## Migrations

Conventions for schema migration files, whatever the migration tool. Examples use a schema-builder DSL for illustration; the principles apply to raw-SQL migrations too.

### Self-Contained Migrations

- Migrations must be fully self-contained. Never reference application code — model constants, enums, config values, or helper functions.
- Use plain string and scalar literals for column names, table names, and other identifiers directly in the migration file.
- This keeps migrations stable and runnable regardless of future application code changes — a migration written today must still run years later, even if the code it once referenced has been renamed or deleted.
- Legacy migrations may still reference application code; only update them to follow this guideline when you are otherwise modifying those migrations.

```php
// ❌ WRONG — references an application constant
$table->boolean(Feature::FLAG_ENABLED)->nullable();

// ✅ CORRECT — plain string literal
$table->boolean('flag_enabled')->nullable();
```

### Column Ordering

- Add new columns at the **end** of the table — do not insert one into the middle of an existing table.
- On MySQL/MariaDB, positioning a column mid-table (an `AFTER` clause) can disable instant/online DDL and force a full table copy — a significant hit on large tables. Other engines such as PostgreSQL have no column-position concept at all, so a position clause is meaningless there. Appending is safe and portable everywhere.

```php
// ❌ WRONG — mid-table positioning can force a full table rebuild on MySQL/MariaDB
$table->string('description')->after('name');

// ✅ CORRECT — just append the column
$table->string('description');
```

### Guard Each Statement On an Engine Without Transactional DDL

A migration runner records a migration only after its whole `up()` returns, and it wraps the run in a transaction only for engines it treats as supporting transactional DDL. Laravel does that for PostgreSQL and SQL Server, and not for MySQL, MariaDB or SQLite. Without that transaction, a run that dies halfway leaves the applied statements in place with nothing recorded, and the retry fails on the first statement it already applied, blocking every later migration. Check which side your engine and runner fall on before assuming a failed migration rolled back.

Make each statement in a multi-statement migration skippable when it is already applied, using the runner's own column and index checks. On PostgreSQL this also applies to a migration that opts out of the transaction, for example to build an index with `CREATE INDEX CONCURRENTLY`, which PostgreSQL rejects inside a transaction (in Laravel, `public $withinTransaction = false;`). A failed concurrent build leaves an invalid index that `Schema::hasIndex()` still reports, so check `pg_index.indisvalid` too, and drop the invalid index before the retry.

```php
// ❌ WRONG — a retry after a half-applied run dies on "Duplicate column name"
Schema::table('orders', function (Blueprint $table) {
    $table->string('reference');
    $table->index('reference');
});

// ✅ CORRECT — each statement checks for itself first
if (! Schema::hasColumn('orders', 'reference')) {
    Schema::table('orders', fn (Blueprint $table) => $table->string('reference'));
}

if (! Schema::hasIndex('orders', 'orders_reference_index')) {
    Schema::table('orders', fn (Blueprint $table) => $table->index('reference'));
}
```

Keep slow work out of the migration on a large table: build an index, backfill a column, or add a foreign key as a separate job or an out-of-band task, not inside the deploy step. Where the session has the `database-specialist` subagent, dispatch it before any DDL on a large table: it names the algorithm or lock level each statement takes, on MySQL and PostgreSQL.

On MySQL, bound the metadata-lock wait (`SET SESSION lock_wait_timeout`, restored in a `finally`) around DDL on any table that a request reads or writes, and around `CREATE TABLE` with a foreign key to one. The default wait is one year, and every query on that table queues behind it. Do not wrap a backfill: row locks ignore this setting.

### A Migration's Test Is Temporary

In an application with one production database, propose to delete a migration's test once production has run the migration. Do it in a change scoped to that cleanup, or leave it to the next migration squash. Keep the test of a migration that a package ships, or that runs again for each new install or tenant. The `test-writing` skill's *Tests That Do Not Last* has the details.

---

## Fixing PHPStan Errors

When fixing a PHPStan error, first decide whether it represents a runtime bug a test could catch — and if so, write that test before the fix.

### Process

1. **Assess testability** — does the error represent a runtime bug a test could reproduce (a wrong argument type, a missing method, an incorrect return type used downstream)?
2. **Write the test first** — if a test can catch it, write a failing test that reproduces the error before applying the fix.
3. **Fix the code** — apply the fix so both the PHPStan error and the new test pass.
4. **Verify both** — confirm PHPStan reports no error and the test passes.

### When to Write a Test

Write a test when the PHPStan error indicates a fault that would surface at runtime:

- A method call on a value of the wrong type
- Missing or incorrect arguments to a function or method
- A return-type mismatch that would break callers
- Accessing a property or method that does not exist
- Any type error that would manifest as a runtime exception

### Annotate Rather Than Suppress

Some errors are PHPStan reading a signature that says less than the code does. When a parameter decides the return type, add a conditional `@return ($param is Type ? A : B)`. When a bool method is a pure type check, add `@phpstan-assert-if-true`. Add either one only where it holds for every call; a wrong one makes the analysis worse. The `backend-quality` skill, where the project ships it, has the full rules and examples.

### When to Skip the Test

Skip the test when the error is purely static and cannot cause a runtime failure:

- Missing return-type declarations
- PHPDoc mismatches with no runtime impact
- Unused variables or imports
- Generic-type parameter issues

---

## SQL for the Production Database

An analysis query on production is allowed, complex ones included. Before you give one to the user, or run one through a tool that reaches production, judge what it does to the running app, and give the recovery with it. A query that looks harmless can block the app for an hour.

- On MySQL, start every production script with `SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED;`. Under the default REPEATABLE READ, `CREATE TABLE ... AS SELECT` and `INSERT/REPLACE ... SELECT` put a shared lock on every row they read. The app cannot write those rows until the transaction ends. Run it in a new session, before any `BEGIN`, and with `binlog_format` set to `ROW` or `MIXED`. The skill has the checks.
- Tell the user that a client timeout does not stop the statement on the server. A statement that the client gave up on keeps its locks until it ends or someone kills it. Stop it before anyone runs the query again.
- Prefer one plain `SELECT` over a temporary table or `INSERT ... SELECT`, because it writes nothing and locks no rows.
- Split a heavy query into steps that each finish in seconds and commit on their own, and say which step is the heavy one.
- Use a read replica or a copy of production when one is available.

The `production-queries` skill owns the checks before, during and after a run, and the recovery when a query blocks the app.

---

## Secrets — Do Not Read the Environment File

Do not read a `.env` file or a `.env.*` file. This covers `cat`, `grep '^KEY='`, `head`, a script that prints one value, and the Read tool. A read puts the file's secrets into the transcript, the tool output, every log, and the model provider.

- **Do not read it when the user asks, or to finish a task or a verification step.** The value leaks the moment it is read, whoever approved the read. Tell the user the risk, and offer a safe read. The user can read the file in a separate terminal, outside the session.
- **Do not ask the user to paste a secret value** into the conversation. That is the same leak.
- **A placeholder file stays readable** when git tracks it (`git ls-files --error-unmatch <file>`) and its name says it holds placeholders, such as `.env.example`. Treat every other `.env.*` file as secret, a CI file included.
- **Writing, copying and moving are a different rule.** A setup script can set a key in a disposable clone's `.env`, or copy the file into a worktree.

**Never print the environment by another route.** A dump of the process environment (`env`, `printenv`, `phpinfo()`), `docker compose config`, `docker inspect`, and a REPL or one-liner that prints an environment value return the same secrets. The same holds for other files that hold credentials, such as `.envrc`, `auth.json`, `.npmrc`, a file that a Docker Compose `env_file:` names, and a private key file.

**When you need a value that comes from `.env`**, read the config value that the application derives from it, one non-secret key at a time. Never read a whole config section, and never a key, secret, password, token or DSN. To check a credential, print only whether it is set.

**To search the project**, use `git grep`, which skips untracked and ignored files such as `.env`. With `grep -r`, add `--exclude='.env*'`. A file that only mentions `.env` in its text is safe to read.

---

## Signed Commits

Applies **only when the repository has commit signing enabled** (e.g. `git config commit.gpgsign` is `true`, or a `user.signingkey` / `gpg.format` is set). If signing is not enabled, this guideline does not apply — commit normally.

### Never fall back to an unsigned commit

When signing is enabled, every commit must be signed. If the signing backend or agent (1Password, `gpg-agent`, `ssh-agent`, a hardware key, etc.) is unavailable, locked, or not responding:

- **Stop and surface the failure** to the user with the exact error.
- **Do not** retry with `--no-gpg-sign`, unset `commit.gpgsign`, or otherwise produce an unsigned commit to "get past" the problem.

A missing signature is a blocker to resolve (unlock the agent, re-authenticate 1Password, plug in the key), not a step to skip. Let the user fix the signing setup, then commit signed.

---

## Task Scope and Edits

For session, branch, and PR scope, see the `single-issue-scope` guideline when the project enables it.

### The Task Sets the Scope

- Do not fix a pre-existing bug, a performance problem, or unrelated behaviour you find on the way, unless the requested behaviour cannot work without it. The same holds for refactors, cleanup, and documentation nobody asked for. A defect your own change introduces is not pre-existing: fix it.
- A sibling rule that requires an update on a line you already change still applies. The rule removes extras, not obligations.
- Report the rest as a follow-up in your summary. Propose an issue when the project tracks work that way, and let the user decide whether to file it. Report it; do not fix it.
- Implement every behaviour the task does ask for, completely. This rule cuts extras, never the requested scope.
- An impact or blast-radius report lists what to verify, not what to change. A caller it names is a place to confirm nothing broke. A file earns a place in the diff by tracing to a requirement, never to a dependency edge.

### One Reading of an Ambiguous Ask

Implement the reading that the wording and the surrounding code support most directly. State that assumption in your summary. Do not build for both readings.

Materially different work is the test. When two readings would produce the same change, pick one and carry on. When they would not, or when a wrong guess is unsafe or makes the work useless, ask before building — through the `clarify` skill where the whole ask is fuzzy, otherwise with a direct question.

### Edit in Place

Change only the lines that must change. Rewrite a whole file only when the file is short, or when most of it changes. A rewrite churns lines the task never touched and can drop content by accident.

---

## Verification Before Completion

Before claiming any work is complete or successful, run the verification command fresh and confirm the output. Evidence before claims, always.

### Claims About How the Code Behaves — Trace, Don't Assume

A claim about **how the code currently behaves** — a root cause, an existing mechanism, or present behavior — in a spec, PR, commit message, code-review finding, issue, comment, or answer must be traced to the actual code (or observed at runtime) **before** you write it, never asserted from plausibility. (This governs statements of *fact about the present code*; the *intended* future behavior a spec or PR proposes is fine when it's clearly framed as a requirement, proposal, or decision — not disguised as a fact about what already exists.) Every illustrative example must be one you actually observed, never invented to fit a guess. A wrong "why" is worse than none: reproduction steps, tests, QA testables, and the fix itself all get built on the stated cause, so one unverified guess corrupts everything derived from it. When you have not traced it, say so — mark it `NEEDS-CONFIRMATION` or ask — rather than asserting. (A ticket once claimed a list was "sorted by display name" and backed it with an example that could not occur; the sort actually keyed on an internal identifier — one grep away. The trace is cheap; the false premise is not.)

### A Subagent's Finding Is a Lead, Not a Fact

A conclusion that a subagent or an external reviewer hands back is a claim about the present code, so the rule above applies to it unchanged. It reads as already researched, because it arrives written up. Follow the `file:line` it cites before you act on it, and before you repeat it as true to the user, in a PR, an issue or a commit message. A finding you did not trace is `NEEDS-CONFIRMATION`, at every severity.

### Local Data Proves Nothing About a Deployed Environment

For a defect reported on a deployed environment (staging, production), the database, logs and browser you can reach locally describe your own machine, not that environment. A local query that finds no such row, a silent local log, or a clean local reproduction is no evidence about the reported environment. Do not write "could not reproduce" or "the data looks fine" as if it described that environment. Mark the claim `NEEDS-CONFIRMATION`, and get the facts from that environment's own signals: its error tracker, the reporter, or code at the deployed revision.

### Required Before Any Completion Claim

1. **Run** the relevant command (in the current message, not from memory)
2. **Read** the full output
3. **Confirm** it supports the claim
4. **Then** state the result with evidence

| Claim            | Required verification                                            |
|------------------|------------------------------------------------------------------|
| Tests pass       | The project's test command, output showing 0 failures            |
| Code style clean | The project's formatter/style checker, output showing no changes |
| Linting clean    | The project's linter, output showing 0 errors                    |
| Types check      | The project's type checker, output showing 0 errors              |
| Bug fixed        | The previously failing test now passes                           |
| Feature complete | Each requirement traced to the code, and shown to work by a test that fails without the change or by a runtime check |

Use the project's own commands — check its `composer.json` / `package.json` scripts, CI config, or sibling docs to find them. Do not assume a specific tool.

### Delegating the checks

Where the project has dedicated quality-check skills synced, delegate to them — `backend-quality` for backend files, `frontend-quality` for frontend files, both when a change spans both. Otherwise, run the project's own equivalent commands directly.

### A Green Suite Is a Partial Signal

A passing test suite shows one thing: the behaviour that the existing tests cover did not break. It does not show that the change works. It does not show that code without a test still works, or that the change does everything that was asked. Run the suite before you claim the work is done, but do not let its result stand in for the other checks:

- **The change works** — a test that fails without the change and passes with it, or the behaviour seen at runtime. Where the project has them, the inversion check in the `test-writing` skill and the red test in the `bug-fixing` skill do this.
- **Nothing that was asked is missing** — walk each requirement against the code, requirement-down. Where the project has it, the final verification of the `implement-spec` skill does this.
- **Nothing without a test broke** — no test run can show this. Name the changed paths that no test covers.

When the app reports its errors to a local receiver, an unexpected new error event from your action is a failure, whatever the suite says. The `local-sentry-events` skill reads those events where the project has it.

Word the report to match. "The full suite passes" is a regression result. Do not write it as "the feature works" or "verified".

### A Commit Is a Claim Too

Commit a change once its own checks pass against the tree as it stands, not while the approach is still being tried. A commit reads as a decision. The next defect then gets patched on top of the approach instead of the approach being dropped, and each extra commit raises the cost of the revert that was the right answer.

Deferring is not "never commit". Uncommitted work is unprotected, and a commit is still the safe way to set work aside or to hand it over. A measurement loop inverts the rule on purpose — it commits before it measures, so a rejected experiment reverts in one step. Where a skill states that it commits first, that skill wins for its own flow.

### Never Use Without Evidence

- "should work now"
- "that should fix it"
- "looks correct"
- "I'm confident this works"

These phrases indicate missing verification. Run the command first, then report what actually happened.

### Say What You Did Not Verify

State the limits of your own check. A reader cannot tell a gap you did not mention from a check you ran, so an unmentioned gap counts as a claim you did not make good on.

When you report a result, name what you ran and what you did not. "The unit suite passes; I did not run the browser tests" is a complete report. "Tests pass" is not, when you ran one suite of three. The same holds for a claim you carried over from an earlier step: if you did not re-run it against the tree as it stands now, say so.

This is the outward half of the `NEEDS-CONFIRMATION` rule above. That rule stops you asserting an untraced cause. This one stops a traced, true statement from implying more than it covers.

---

## Voice — Which Rule, Which Surface

This table decides which rule applies to a piece of text. Never apply both to the same words, and never guess.

| Surface | Rule |
|---|---|
| Chat replies to the user | Plain English |
| Messages between agents — a peer message, a subagent prompt, a subagent report, a handoff note | Plain English. Never run a `humanizer` pass: machine-to-machine text needs no human voice |
| PR titles, descriptions, checklists | Plain English |
| PR review comments and replies to reviewers | Plain English |
| Issue and ticket descriptions, comments, QA testables | Plain English |
| Spec files | Plain English |
| `AskUserQuestion` questions, options, descriptions | Plain English — plus the pronoun rules in the `AskUserQuestion Phrasing` guideline, when the project has it |
| Commit messages | Plain English — a prefix or token the project's commit format requires stays as it is: an issue key, or a `type(scope)!:` prefix |
| Text an end user reads — in-app copy, translations, release notes, help text, seed content | The project's own tone-of-voice rules, not this guideline |
| Suggested translation strings inside an issue or ticket | The project's own tone-of-voice rules — the prose around them stays plain English |
| Code and code comments | Neither — the language guidelines own those |
| Prose the user asks for in a named style, or an artifact whose own skill defines its voice — `readme`, `release-notes`, or `humanizer` on an essay, post or opinion piece | That instruction or skill wins. This guideline does not override it. On the surfaces above, `humanizer` only removes AI tells and this guideline keeps the tone |

A surface the table does not list gets plain English, unless an end user reads it. Then it gets the project's tone-of-voice rules. A project without documented tone-of-voice rules gets plain English everywhere.

This guideline governs **how you write**, and how much. It never overrides what a document is allowed to say: an issue-format doc still owns issue content, and a PR template still owns its sections.

### Plain English

Write plain, natural English. Give the answer first, then the detail the reader needs. Quote class names, flags, and error messages exactly. Structural bold that a template defines (`**Before:**`, `**Expected:**`, a table header, a labelled line) stays.

### Register and Volume

The section above decides how the writing reads. This section decides how much you write and how you format it. A reply can be in plain English and still read as machine output, because it is ten times the size of the question and formatted as a report.

**Answer at the size of the question.** A one-line question gets a one-line answer. A yes/no question gets "yes" or "no", and a reason only if the reader cannot act without it. Do not pad a short answer to look thorough. A longer answer does not show more care, and the reader has to find the answer inside it. A sentence that names what you did not verify is content, not padding, and stays.

**Do not format someone else's thread like a document.** In a PR comment, an issue comment, a chat reply, or a review reply, do not use bold section headings, tables, or fenced evidence blocks unless the reader asked for detail or the content cannot be read without them. A code block that quotes real output or a real diff is content and stays. The rest reads as machine output whatever the words are worth.

**One answer per turn.** Do not answer a question and then add a closing observation about what the work taught you. Stop when the answer is complete.

**Read the thread again as the last step before you post.** The thread can move while you draft. A reply to a question the other person already withdrew costs more than a slow reply.

Apply these rules most strictly outside your own repository. A maintainer who does not know you can reject a contribution on this basis alone, and the change itself is then no longer read on merit.

---

## FluentRule Validation

- This project uses `sandermuller/laravel-fluent-validation` for type-safe validation rules. Use `FluentRule::` instead of string rules or `Rule::` where possible.
- Add the `HasFluentRules` trait to FormRequests and the `HasFluentValidation` trait to Livewire components.
- Use the native FluentRule method instead of `->rule('string_rule')` when one exists. The skill references list them.
- Available types: `FluentRule::string()`, `integer()`, `numeric()`, `email()`, `date()`, `dateTime()`, `boolean()`, `array()`, `file()`, `image()`, `password()`, `field()`.
- Convenience shortcuts: `FluentRule::url()`, `uuid()`, `ulid()`, `ip()` — shorthand for `FluentRule::string()->url()`, etc.
- `email()` and `password()` use app defaults (`Email::default()`, `Password::default()`). Pass `defaults: false` to opt out.
- `requiredIf`, `requiredUnless`, `excludeIf`, `excludeUnless`, `prohibitedIf` and `prohibitedUnless` accept both `(string $field, ...$values)` and `(Closure|bool)`, so pass the closure directly instead of wrapping it in `Rule::requiredIf()`. The other conditional modifiers have no closure or bool form.
- For validated input from `safe()` on a form request that uses `HasFluentRules`, or on the result of `RuleSet::check()`, type-hint and construct `SanderMuller\FluentValidation\ValidatedInput`, not `Illuminate\Support\ValidatedInput`. `safe()` on a plain Laravel validator or form request still returns Laravel's class.
- Read optional values with its `nullableString()`, `nullableInteger()` and `nullableBoolean()` instead of writing a private helper. Their default also replaces `null` and blank values, not only missing keys.
- For converting validation rules, activate the `fluent-validation-optimize` skill which has a complete method reference.
- For Livewire-specific guidance, activate the `fluent-validation-livewire` skill.
