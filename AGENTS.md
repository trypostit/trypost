<laravel-boost-guidelines>
=== foundation rules ===

# Laravel Boost Guidelines

## Foundational Context

This application is a Laravel application running on PHP 8.5. Always use the APIs that match the installed major version of each package — do not assume a version.

Before relying on a package's API, confirm its installed version:
- PHP packages: run `composer show --direct` to list direct dependencies with versions, or `composer show <vendor/package>` for a single package.
- JS packages: check `package.json` for the installed versions.

## Skills Activation

This project has domain-specific skills available in `**/skills/**`. You MUST activate the relevant skill whenever you work in that domain—don't wait until you're stuck.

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

- If a frontend change doesn't show in the UI or you get a "Unable to locate file in Vite manifest" error, run `npm run build` or ask the user to run `npm run dev` or `composer run dev`.

## Documentation Files

- You must only create documentation files if explicitly requested by the user.

=== boost rules ===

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

=== php rules ===

# PHP

- Always use curly braces for control structures, even for single-line bodies.
- Use PHP 8 constructor property promotion: `public function __construct(public GitHub $github) { }`. Do not leave empty zero-parameter `__construct()` methods unless the constructor is private.
- Use explicit return type declarations and type hints for all method parameters: `function isAccessible(User $user, ?string $path = null): bool`
- Use TitleCase for Enum keys: `FavoritePerson`, `BestLake`, `Monthly`.
- Prefer PHPDoc blocks over inline comments. Only add inline comments for exceptionally complex logic.
- Use array shape type definitions in PHPDoc blocks.

=== deployments rules ===

# Deployment

- Laravel can be deployed using [Laravel Cloud](https://cloud.laravel.com/), which is the fastest way to deploy and scale production Laravel applications.

=== herd rules ===

# Laravel Herd

- The application is served by Laravel Herd at `https?://[kebab-case-project-dir].test`. Use the `get-absolute-url` tool to generate valid URLs. Never run commands to serve the site. It is always available.
- Use the `herd` CLI to manage services, PHP versions, and sites (e.g. `herd sites`, `herd services:start <service>`, `herd php:list`). Run `herd list` to discover all available commands.

=== tests rules ===

# Test Enforcement

- Add or update tests for behavior and logic changes when a test provides meaningful regression coverage.
- Pure copy, styling, and layout-only changes do not require new or updated tests.
- When test coverage applies, run the affected tests and ensure they pass.
- Test the changed behavior and its important failure modes, but do not add tests beyond them.
- Read the `testing-best-practices` skill before writing tests.

=== inertia-laravel/core rules ===

# Inertia

- Inertia creates fully client-side rendered SPAs without modern SPA complexity, leveraging existing server-side patterns.
- Components live in `resources/js/pages` (unless specified in `vite.config.js`). Use `Inertia::render()` for server-side routing instead of Blade views.
- ALWAYS use `search-docs` tool for version-specific Inertia documentation and updated code examples.
- IMPORTANT: Activate `inertia-vue-development` when working with Inertia Vue client-side patterns.

# Inertia v3

- Use all Inertia features from v1, v2, and v3. Check the documentation before making changes to ensure the correct approach.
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

=== laravel/core rules ===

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

=== wayfinder/core rules ===

# Laravel Wayfinder

Use Wayfinder to generate TypeScript functions for Laravel routes. Import from `@/actions/` (controllers) or `@/routes/` (named routes).

=== pint/core rules ===

# Laravel Pint Code Formatter

- If you have modified any PHP files, you must run `vendor/bin/pint --dirty --format agent` before finalizing changes to ensure your code matches the project's expected style.
- Do not run `vendor/bin/pint --test --format agent`, simply run `vendor/bin/pint --format agent` to fix any formatting issues.

=== pest/core rules ===

# Pest

- This project uses Pest. Create tests with `php artisan make:test --pest {name}`.
- Do not include the test suite directory in `{name}`. Use `SomeFeatureTest`, not `Feature/SomeFeatureTest`.
- Read the `testing-best-practices` skill for guidance on coverage, naming, structure, dependency isolation, and review.
- Do not delete tests or test files without approval. They are part of the application.

## Running Tests

- Run the narrowest set of tests that covers the change. Pass a file path or `--filter=testName` to `php artisan test --compact`.
- Rerun a test after each change to it.
- Run `vendor/bin/pest` to call the test runner directly. It accepts the same file path and `--filter=testName` arguments.
- After the feature tests pass, ask the user to run the complete suite with `php artisan test --compact`.

=== inertia-vue/core rules ===

# Inertia + Vue

Vue components must have a single root element.
- IMPORTANT: Activate `inertia-vue-development` when working with Inertia Vue client-side patterns.

</laravel-boost-guidelines>

# Project-Specific Rules

## Code explains itself: comments only for real complexity

The code is the documentation (owner decision November 2026). Make it self-describing — clear names, small functions, early returns, named constants — until a comment has nothing left to add. This overrides the Boost guideline "Prefer PHPDoc blocks over inline comments": a docblock is a comment too.

- **Write a comment or docblock only for something genuinely complex the code cannot say**: a hidden invariant, a provider's or the framework's non-obvious behaviour, a workaround that would look like a mistake. Say what happens and why it must stay, in a line or two.
- **Never restate the code.** A relation, accessor, scope, enum case, prop or method whose name and body already say what it does gets no docblock and no comment (`Account::subscriptions()` has none).
- **Never explain a decision in the code.** Why something was chosen, changed or removed ("owner decision", "we used to…", "this PR…") belongs in the commit message and the PR description, never in a comment.
- **Type information stays, without prose.** What PHP or TypeScript cannot express — array shapes (`@return array{id: string, …}`), `list<…>`, generics, `@property` on a model — is written as the tag alone.
- **Tests carry no comments**: the test name says what it checks.
- Before adding a comment, rename or extract until it is unnecessary. Existing comments move to this rule when their code is touched.

## One type per parameter (PHP and TypeScript)

A parameter takes one type, nullable at most (`?ContentType`, `string | null`) (owner decision November 2026). A union of types (`array|string`, `ContentType|string|null`, `string | number`) or a `mixed` for a value the caller could settle means a step before it handed over something it should have resolved: fix that step instead of widening the parameter.

- Resolve where the value comes in: a content type sent as a string becomes `ContentType::resolve()` once, at the entry point, and every method after it takes `?ContentType` (`ContentType::poll()`, `PostPlatformMetaRules::formatErrors()`).
- Shape a value where it is built, not where it is used: a Mastodon query that repeats a key (`id[]=`) is built by `MastodonApi::url($instance, $path, $query)` from an array, so the HTTP helper keeps `array $query` instead of also taking a prebuilt string.
- A union is a strict exception, for a value whose shape genuinely varies at its source (a decoded JSON payload, a framework callback), never a convenience; its docblock says why. Code written before this rule moves to it when touched, not in a sweep.

## Branching reads top to bottom (PHP and TypeScript)

A function that decides between several outcomes is a list of early returns, one case per `if`, read from top to bottom (owner decision November 2026). Never a ternary inside a ternary, a ternary inside an `if`, or a ternary whose condition joins several checks with `||` / `&&`.

- One ternary with a single plain condition is fine (`filled($channel) ? 'channel' : 'all'`). Anything more becomes `if` blocks with braces.
- A ternary that picks between two arrays, or that does not fit on one line, is an `if` too, even with a single plain condition (owner decision November 2026). Put the choice in a small method with an early return, so each case reads on its own (`ThreadsPublisher::mediaSource()` is the reference):

    ```php
    if ($media->isVideo()) {
        return ['media_type' => 'VIDEO', 'video_url' => $media->url];
    }

    return ['media_type' => 'IMAGE', 'image_url' => $media->url];
    ```
- Name a check used twice (`const imported = post.origin === PostOrigin.Network`) instead of repeating it in each branch.
- When the outcome follows from what the user clicked, let each action say it (`publishNow()` toasts "publishing") instead of guessing it back from the payload.
- A `match` lists every case it accepts and has no `default` that hides an unknown value; an unknown value should fail, not read as another case.
- Code written before this rule moves to it when touched, not in a sweep. `PostTimelineCard`'s `scheduleMode` is the reference.

### On the frontend, never inline a decision (owner decision November 2026)

- **A function or computed that decides is a block with `if`s, never a one-expression body.** No `(x) => a ? b : c`, no `a || b ? … : …`, no `x === A || x === B` returned as a boolean, no `?.` / `??` chain that picks between several sources. Write each case as its own `if` with braces and an early return, as `postAttemptAt()`, `postChannelLabel()` and `accountTypeKey()` (`lib/app/postCard.ts`, `types/app/social-account.ts`) do.
- **A set of values checked together is a named constant**, read with `.includes()` inside an `if` (`CONNECTION_LOST_STATUSES`, `PLATFORMS_WITH_ACCOUNT_TYPE`), not a chain of `===` joined by `||`.
- **Templates hold no logic.** No ternary, `||` / `??` fallback, `.join()`, arithmetic or comparison inside `{{ }}`, `:class`, `:title`, `:aria-label` or a `v-if`: the template calls a named computed (`hasPostingTimes`, `textColor`) or a named function (`openLabel($t)`, `networkLine($t)`). A fallback that needs a translation is a function that takes the template's `$t` (see `.ai/rules/js.md`: never `trans()` in a script-level computed).
- **A simple value is not a decision:** a plain read (`post.id`), a single `filled(x)` / `!isPending` in a `v-if`, and a `v-if` / `v-else` pair that swaps two elements stay as they are. Everything else gets a name.
- `ChannelListItem.vue`, `PostBoardCard.vue` and `ApprovePostButton.vue` are the references.

## Frontend (Vue/TypeScript)

- **TypeScript only, never JavaScript** (owner decision November 2026). Every script, config and test harness is a `.ts` file: `eslint.config.ts`, `vite.config.ts`, the Node harnesses in `tests/fixtures/*-harness.ts` (Node strips the types when it runs them, so they need no build step). Never add a `.js` or `.mjs` file.
- **Imports go through the `@/` alias** (`import { formatNumberCompact } from '@/lib/utils'`), never a relative path (`./`, `../`), even for a sibling file. ESLint refuses relative imports (`no-restricted-imports`): the stylesheet is loaded by `@vite` in `app.blade.php`, not imported from `app.ts`. The one exception is `vite.config.ts` (owner decision November 2026): Vite loads it before the alias exists, so it imports its own plugins from the root `vite/` folder (`./vite/build-info`), never through a `package.json` `imports` entry. CI runs Prettier (`prettier-plugin-organize-imports` reorders imports) before ESLint, so never rely on an `eslint-disable-next-line` above an import.
- Always use arrow functions in Vue components and TypeScript files. Never use `function` declarations.
- Template event handlers call a named function (`@click="openCreateDialog"`), never an inline statement that mutates state (`@click="isCreateDialogOpen = true"`). Opening something usually grows a second step later (reset a form, focus, track an event), and a named function is where that goes. Passing an argument through is fine: `@click="openEditDialog(label)"`.
- **A button that waits on a request shows it through the `Button` component's own `loading` prop whenever possible** (`<Button :loading="form.processing">`): it disables the button and swaps its label for the spinner, so every button waits the same way. Do not hand-roll a `<Spinner v-if>` inside the label or a separate disabled flag for this. When `loading` cannot fit (the label must stay visible next to the spinner, an `as-child` link, a control that is not our `Button`), keep the label and add the spinner next to it. Many existing buttons predate this rule; move them to `loading` when touching them, not in a sweep.
- **Unsaved changes in the composer** go through `composables/app/composer/useUnsavedChanges.ts` (the history guard) and `useComposerUnsavedChanges.ts` (what counts as a change). The owner treats this guard as critical. How the guard works is written in the composable's docblock; three rules hold around it:
    - The composer's save visits (`router.put` / `router.post` in `pages/publish/Index.vue`) send `replace: true`, so the saved page takes the place of the edit's history entry instead of stacking on it.
    - A composer opened from a page of the app (`lib/app/inAppHistory.ts`, `cameFromAppPage()`) leaves through history: closing goes back, and saving goes back once the saved page lands and reloads that page. So after a save or close, one browser Back reaches the page before the list, calendar or tab it was opened from. A composer reached by its link or a reload has nothing behind it and still replaces its entry with the list. Duplicating a post opens the new-post composer over the page it was duplicated from (`duplicatePostCard()`, prefilled from the card with its channel selected), so it adds no history entry and nothing is saved until the user saves. A composer opened prefilled (a duplicate, a shared link, a template) is not autosaved, so the guard holds its changes like an edit's, and saving it never clears another post's autosave (only `PostComposerDialog` clears its own, after a save).
    - "Is there unsaved work" is decided by the snapshot comparison alone, never by `isSubmitting` or another request flag.
    - Every change to the guard ships with a browser test in `tests/Browser/App/ComposerUnsavedChangesTest.php` that fails without it, checked by removing the change and running the test. History bugs here showed up only in a real browser (Inertia's own popstate handler is part of every flow).
- **A post's status badge is always `PostStatusBadge`** (`components/app/publish/PostStatusBadge.vue`, owner decision November 2026). Never build one by hand from `<Badge>`, an icon and `posts.status.*`. It takes two props only: `status`, the status to show (a `PostDisplayStatus`: the post's status, or `pending_review` / `deleted_on_network`; read a post's with `postDisplayStatus(post)` from `composables/app/usePostStatus.ts`), and `compact`, the smaller badge of a dense card (the board), which changes the size only, never the text. Color and icon come from `getPostStatusConfig()` in `usePostStatus.ts`, the label from `posts.status.<status>`: one short label per status, the same at both sizes and in every place it shows (no long and short variants, no per-screen override). A new status adds its row there and its key in all locales and in `tests/fixtures/single-line-copy.php`. The calendar chip's icon-only marker (`CalendarPostChip`, `calendar.post_status.*` in its tooltip) is a separate thing and stays as it is.
- **The tabs that switch the sections of a page are always `PageTabs`** (`components/PageTabs.vue`, owner decision December 2026), in the app and in the admin alike. Never build them by hand from `Tabs`, `TabsList variant="line"` and a loop of `TabsTrigger`. It takes the tabs (`:tabs`, a list of values), the open one (`v-model`, or `:model-value` with `@update:model-value`), the test id prefix (`test-id-prefix="profile-tab"` gives `profile-tab-<tab>`), each label through the `#label="{ tab }"` slot (where `$t` goes), and the `TabsContent` panels in its default slot; spacing comes from the page's `class`. The list of tabs lives in the page only. A tab that should survive a reload or a shared link comes back from the server as it was asked (`'tab' => $request->string('tab')->toString()`, never a backend list or enum of the tabs); `PageTabs` opens it when it is one of `tabs` and the first tab otherwise, and hands the open tab to its default slot. The page sets `keeps-tab-in-url`, and the component reloads the page with `?tab=` as a partial visit (optimistic, so the tab shows at once; `loads-tab-props` also reloads the prop named like the tab). A tab whose data is heavy is a prop named like the tab, sent as `Inertia::defer` when its name is the requested `tab` and `Inertia::optional` otherwise (`LoadsTabProps::tabProps($request, $tabs)`, `Admin\UserController::show`); a page whose first tab is heavy defers it unless another of its tabs is asked for, an unknown `tab` included, since `PageTabs` then opens the first tab (`Admin\QuotaController`). A paged tab (a scroll prop) cannot be optional, so it is sent only while it is the requested tab (`LoadsTabProps::tabScrollProps()`, `Admin\PostController`); `PageTabs` resets the prop it reloads, so a paged tab opened again starts from its first page. Filters that belong on the tab row go in its `#actions="{ tab }"` slot, at the end of the row (the admin posts page). `pages/app/settings/profile/Profile.vue` and `pages/admin/users/Show.vue` are the references. Tabs inside a dialog (the media editor's Crop and Appearance) are not page sections and keep `components/ui/tabs`.
- **Composables are scoped by area** inside their side (see "Where code lives"). A composable used by one area of the app only lives in that area's folder, `resources/js/composables/app/<area>/` (e.g. `composables/app/composer/useComposerUnsavedChanges.ts`, `composables/app/echo/usePostEcho.ts`); one shared across the app's areas sits at `composables/app/`. When a scoped composable gains a consumer in another area, move it up in the same change.
- Searching a list in the UI goes through `matchesSearch` / `filterBySearch` (`resources/js/lib/search.ts`): word by word, ignoring case and accents. Never hand-roll `.toLowerCase().includes(...)` for a search box.
- **Money is shown through `@/lib/money`** (owner decision December 2026), in the app and the admin alike: `currency(dollars, maxPrecision)` (the mirror of Laravel's `Number::currency()`), `currencyFromCents()` and `currencyFromMicros()`; it exports nothing else. It formats with `Intl.NumberFormat`, never a string built by hand, and imports nothing, so the parity harness can load it. Never format an amount anywhere else.
- **Value checks go through `@/lib/helpers`** (owner decision November 2026), the front-end mirror of Laravel's helpers, so a check reads the same on both sides: `blank()` / `filled()` for emptiness, `isEmpty()` (Laravel's `isEmpty()` on a string or a collection) when spaces count, instead of `=== ''` or `.length === 0`, `isString()` / `isNumber()` instead of `typeof x === 'string'`, `transform(value, callback, fallback)` instead of `value ? callback(value) : fallback`, `clamp()` (Laravel's `Number::clamp`) instead of `Math.min(Math.max(...))`, and `range(from, to)` (Laravel's `Collection::range`, both ends included) instead of `Array.from({ length: n }, (_, i) => i)`. Emptiness reads `filled(reply.media)`, not `reply.media.length > 0`; `filled(limits)`, not `limits !== null`. Every helper follows its PHP twin, kept equal by `tests/Unit/HelpersParityTest.php`: null, undefined, a whitespace-only string and an empty array or plain object are blank; numbers and booleans (zero and false included) never are. `filled()` narrows the type, so after `if (filled(reply))` the value is no longer null or undefined. Keep an exact `=== undefined` where an empty object is a real value (a poll or meta that may be `{}`), since `blank({})` is true. A new helper (Laravel's `transform`, `value`, …) goes in the same file with a case in the parity test. Existing hand-written checks move to the helpers when touched, not in a sweep.
- **A translated sentence with markup (bold, italic, a link) goes through `TransSlots`** (`resources/js/components/app/TransSlots.vue`, owner decision October 2026), our take on vue-i18n's `<i18n-t>` component interpolation for laravel-vue-i18n's `:placeholder` syntax. The lang string holds plain text and `:placeholders` only, in all locales; each placeholder is filled by a named slot, so the markup lives in the template and every value is escaped by Vue: `<TransSlots :message="$t('calendar.reschedule.custom_time.description')"><template #from><strong>{{ fromTime }}</strong></template></TransSlots>`. Never put HTML in a lang string rendered with `v-html`, never escape replacement values by hand, and never split one sentence across several keys to style part of it. The `v-html` translations that predate this rule (`LegalLinks`, `BlueskyConnect`) move to `TransSlots` when touched.

## Worktrees (Orca, `orca.yaml`)

Each worktree Orca creates is set up by `orca.yaml` (owner decision December 2026) and gets its own state, so parallel work never touches the main checkout's:

- **Database:** `trypost_wt_<worktree>`, a clone of the main checkout's dev database, migrated with the worktree's branch. Tests keep the shared `trypost_test`.
- **Redis:** `REDIS_PREFIX` (`trypost_wt_<worktree>:`) covers its queues, cache and locks, and `HORIZON_PREFIX` its Horizon, so the main checkout's Horizon never runs a worktree's job.
- **Site:** Herd serves it at `https://<branch>.trypost.test` (`herd workspace`, which sets `APP_URL` and the certificate).
- **Reverb and Vite:** its own Reverb app (id, key and secret) on its own port, served over TLS with the worktree's Herd certificate, and its own Vite port (`REVERB_SERVER_PORT`, `VITE_PORT`, picked free from 8100 and 5200).
- **Services tab:** runs Horizon, Reverb and Vite once setup has finished (its last step links `public/storage`), so Vite never scans files setup is still writing. Setup never builds assets and keeps `APP_KEY`, which the cloned tokens need.
- **Archive removes all of it:** it stops the worktree's processes, stops serving it in Herd (link and certificate), drops its database and deletes its Redis keys. The archive script and `issueCommand` are read from the main checkout's `orca.yaml`, so a change to them only applies once merged.
- **Orca must read it:** in Orca, Settings → Repository → trypost sets **Command source** to "orca.yaml only" with no local setup or archive script. A local script makes Orca run only that and ignore `orca.yaml`, and this setting lives on each machine.

## Inertia SSR

- This project does **not** run Inertia SSR. `config/inertia.php` sets `ssr.enabled` to `false`, not read from the env: the package's own default is on, so the key must stay.
- Keep it off. With it on, every test rendering an Inertia page issues a real HTTP request to the SSR endpoint, which fails silently and falls back to client rendering — slow, and it hides missing `Http::fake()` stubs.
- There is no SSR entry or build (owner decision November 2026): `resources/js/ssr.ts`, the `ssr` input in `vite.config.ts` and `npm run build:ssr` were removed. Turning SSR on means adding them back and running `inertia:start-ssr` alongside the app, not just flipping the env.

## Dialog and slide-over actions

In dialogs and slide-overs with Cancel and a primary action, render **Cancel first, primary action last** in the DOM and visually. On desktop, Cancel belongs to the left of the primary action; on mobile, the primary action remains last. Apply this to destructive confirmations as well. Do not reverse the order only with CSS, because keyboard and screen-reader order must match what users see. If there are other secondary actions, place them between Cancel and the primary action.

## Delete confirmations (type-to-confirm)

**Typing to confirm is reserved for critical actions.** Everything else — posts, ideas, templates and other everyday content — uses a plain confirmation dialog (title, description, Cancel, destructive action) with no typing. The dialog states what will be removed and nothing more: there is no generic "This action cannot be undone" line.

Critical means losing it breaks something outside the item itself or cannot be rebuilt by the user in a minute. Only these ask the user to type:

- **The resource's name or identity:** deleting a workspace (its name) and removing a member or invitation (their email).
- **A fixed keyword:** deleting or regenerating an API key (`REGENERATE` for the latter), because integrations stop working at once, and disconnecting a channel or an MCP app (`disconnect`), because its queue and automations, or the AI integration, stop.

Do not add typing to a new dialog unless it meets that bar; when in doubt, ask.

Typing the exact name is the stronger guard for the identity-bound ones, on purpose; do not switch those to the keyword. When the keyword is used:

- The keyword is translated and **always fully uppercase** in every locale (`DELETE`, `EXCLUIR`, `ELIMINAR`, …), shown uppercase in the helper text, and compared **case-sensitively** after trimming: `delete` or `excluir` must not confirm.
- It comes from one shared lang key in all locales — never a literal, and never a per-feature copy of the word.
- Resolve it with `$t` in the template, not `trans()` in script (see `.ai/rules/js.md`).
- Regenerating an API key uses its own keyword, `settings.api_keys.regenerate_modal.keyword` (`REGENERATE`, `REGENERAR`, …), under the same rules.
- **Exception — disconnecting a channel** (`DisconnectChannelDialog`, user decision October 2026): its keyword, `channels.disconnect_modal.keyword`, is translated and **lowercase** (`disconnect`, `desconectar`, …), shown as the input placeholder and in the copyable keyword line `Type [disconnect ⧉] to confirm.` (same markup as `ConfirmDeleteModal`), and still compared case-sensitively after trimming (`DISCONNECT` must not confirm). The dialog ends its description with a bold `This cannot be undone.` and offers **Refresh connection** before disconnecting. Do not carry either into the other dialogs.
- **Disconnecting an MCP app** (`settings/workspace/Mcp.vue`, owner decision October 2026) asks for the same `channels.disconnect_modal.keyword`, not the app's name, so the word matches the channel dialog in every locale (compared case-sensitively after trimming). It keeps the plain `ConfirmDeleteModal` without the refresh option or the bold line.

## Browser storage (`localStorage`)

Everything the app keeps in the browser for a user lives in one key per user, `trypost:<user id>`, through `resources/js/lib/app/browserStorage.ts` (owner decision November 2026): `{ "version": 1, "user": { … }, "workspaces": { "<workspace id>": { … } } }`. `user` holds what applies in every workspace, `workspaces` what only makes sense in one (a channel id, a draft). Never add a `localStorage` key of your own.

- Add a new item to the typed `UserStorage` (every workspace) or `WorkspaceStorage` (one workspace) interface in `types/app/browser-storage.ts` (named `area.thing`, like lang keys; `BrowserStorage` there is the whole stored value) and use it through `useUserStorage(key, default)` or `useWorkspaceStorage(key, default)` (`composables/app/useBrowserStorage.ts`): a writable ref read once per tab and shared by every component that uses the item, saved on set, following the user's other tabs, and following the page's current user and workspace (a component that stays mounted while the workspace switches, like the layout's command palette, moves to the new one). Code outside a component's setup (a cleanup on logout) or that validates its item itself (the composer draft) uses `readUserItem` / `writeUserItem` / `readWorkspaceItem` / `writeWorkspaceItem` from the lib; writing `undefined` removes an item. A read returns `unknown`: the browser may hold anything, so its reader checks the shape (the composables fall back to the default, the draft goes through `isSnapshot`).
- The store does the safe read and write: a missing, unreadable or other-version key (`BROWSER_STORAGE_VERSION`) reads as empty, a block that is not an object reads as empty, a browser without storage works on the defaults, and every write reads the key again first so two tabs never write back a stale copy.
- The one exception is `trypost.media-source-popup`: not storage but a message the Canva / Google picker popup writes and removes at once, heard through the `storage` event on that key.
- Browser tests read and seed it through `browserStorageItem($page, $user, $item, $workspaceId = null)` and `setBrowserStorageItem(...)` in `tests/Pest.php`, never the raw key: `browserStorage()` reads the whole value, `localStorageKeys()` lists the keys, `setRawBrowserStorage()` writes a value the app must read past (not JSON, another version), `announceBrowserStorageFromAnotherTab()` plays a change made in another tab, and `refuseBrowserStorage()` turns storage off. The earlier keys (#461) are moved in once by `lib/app/legacyBrowserStorage.ts` (owner decision November 2026): before the first read of the storage on a page with a current workspace (`useBrowserStorage.ts` and the composer draft call it, so the values a page shows right after sign-in are already moved), it copies the signed-in user's earlier values into their storage (a value already there wins) and removes those keys. Each earlier key is named exactly in a typed table (the user's own, the networks that had columns, the user's workspaces' drafts), never matched by prefix, so no other key is touched; another user's earlier keys stay until they sign in on this browser. Remove that file a release or two after it ships; never read an earlier key anywhere else.

## In-app tours

A tour walks the user through a page the first time they see it, one step per control (owner decision November 2026). Use it to point at something new or easy to miss; never to explain a page that explains itself.

- **One definition, three mirrors.** `TOURS` in `resources/js/lib/app/tours.ts` lists every tour and its steps in order; `App\Enums\Tour\Tour` mirrors the names, and each step's copy is `tours.<tour>.steps.<step>.title` and `.description` in `lang/<locale>/tours.php`, in all locales. `tests/Unit/ToursTest.php` fails when the three drift. Tour names read like lang keys (`publish.views`); their components live in `components/app/tours` and are named after the tour (`McpPromptTour.vue`).
- **A step wraps its control**: `<TourStep tour="publish.views" step="views">` around it, wherever it is rendered; the step type only accepts that tour's steps. The page goes dark around the control and the step opens next to it, above the backdrop. The backdrop and the card are one for every tour (`TourOverlay`, mounted in `AppSidebarLayout`; a `TourStep` only publishes its step and control), and the card is anchored to the backdrop's cut-out, so moving to the next step slides both to the next control together. One step says "Got it"; several show "2 of 3", Skip tour, Back and Next / Done, and the arrow keys move between the steps without ever ending the tour (on the last step the forward arrow does nothing; only Done closes it). Using the highlighted control moves the tour on (it completes a one-step tour), and the control still works. A step whose control is not on the page is left out, and a `disabled` step (a page where its copy does not fit, like the Instagram grid's switch) never opens. An optional `tag` (translated text) with `tag-color` is drawn like a label; `align` places the card along the control (`end` by default, `start` for a control on the left). `insights.filters` (period, channels, labels) is the reference multi-step tour.
- **When it opens:** on its first step on the page, once per user in a browser, one tour at a time (the next one waiting on the page opens when it closes), never on a phone (below `sm`; narrowing the window to a phone's width hides the open tour without a record, and widening it again opens it at the same step), and never over something already open: it waits while the composer, any dialog, alert dialog or sheet of `components/ui`, or the "How did you find us?" survey is on screen, and opens once the page is free. The dialogs report to the tours through `composables/app/tours/useTourWaitsForDialogs.ts` (`trackDialogForTours()` in each dialog's content); it lives with the tours although `components/ui` calls it, since only the tours read it (owner decision November 2026). A tour put away without ending (a visit that remounts the page, like picking a period on Insights; a dialog opened over it, like the command palette; a window narrowed to a phone's width) opens again at the step it was on, kept per user and tour while the app stays open. Closing it (Got it, Done, Skip tour or Escape), here or in another tab, ends it; a click elsewhere on the page does nothing (owner decision November 2026); leaving the page midway does not, so it opens again. Everyone sees it once, new and existing users alike. The state lives in `composables/app/tours/useTour.ts`.
- **Where it is kept:** the browser storage item `tours` (see "Browser storage"; the one item not named `area.thing`, owner decision November 2026: it holds every tour, keyed by tour name), one entry per tour, `{ "status": "completed" | "skipped", "step": <reached, from 1> }`, read and written through `useTourProgress()`. Never a database column.
- **Tracking:** `POST app.tours.store` sends `tour.completed` or `tour.skipped` with `tour`, `step`, `steps` and `workspace_id` (`TourController`, queued on `posthog`).
- **The MCP card is the `mcp.prompt` tour**: it records its "Not now" in `tours`, keeps its own tracking, and waits while a `TourStep` tour is open (`useTourOnScreen()`).
- **`TOURS_ENABLED`** (on by default) turns `TourStep` tours off. Browser tests run with them off (`tests/Pest.php`) so a tour never covers the page they drive; a tour's own test turns them on (`config(['trypost.tours.enabled' => true])`). Tour browser tests live in `tests/Browser/App/Tours`.

## Integrations page (Settings > Integrations)

Every app TryPost officially works with has a card on `app.integrations.index` and a page of its own on `app.integrations.show` (owner decision December 2026): ChatGPT, Claude, n8n, Zapier and "Other apps" (any MCP app). It is where a connection starts; the MCP settings page only lists what is connected and disconnects it, and its "Connect an app" opens the "Other apps" page directly, not the list (owner decision December 2026).

- **One definition on each side.** `App\Enums\Integration\Integration` says which exist, which this install offers (`available()`) and which connected apps each follows (`follows()`); `resources/js/lib/app/integrations.ts` holds its logo, steps, links and examples. Adding one is a case, an entry and its copy in `lang/<locale>/integrations.php`.
- **Self-hosted offers only "Other apps"** (owner decision December 2026): ChatGPT, Claude, n8n and Zapier are official apps that talk only to TryPost Cloud, so their cards are left out and their pages are a 404. A self-hosted user still connects ChatGPT, Claude or any other AI through MCP, from "Other apps" or the invitation card.
- **One template for every page** (owner decision December 2026, `integrations/Show.vue`): a cover in TryPost's light purple, the same for every app, joining the TryPost mark to the app's logo, or logos (`IntegrationHero`, drawn in code, never an image; no border and no shadow on the cover or its tiles), the name with the page's one main button when it has one (`mainAction`; any other button is `outline`), the connection status, the steps in one card and the example cards, two per row: two prompts for an AI, four workflows for n8n and Zapier (a prompt to copy, or a workflow drawn with the logos of its apps). An integration changes its data in `integrations.ts`, never the layout.
- **n8n and Zapier use an API key**, since the MCP server refuses one. An admin generates it on the page (the same dialogs as the API page, through `useGeneratedApiKey()`); anyone else is told that a workspace admin has to.
- **A page counts the connections it follows**, in the current workspace and for the current user (`connections`, null for n8n and Zapier). ChatGPT and Claude follow only their own app (`McpClient::fromClientName()`); "Other apps" follows any, since it is the page with the config to paste (Claude Code) and the only one on self-hosted. The page polls while it is open and celebrates each time the number goes up; an app already connected shows as connected with its steps still there.

## Inviting a user to connect an AI (MCP)

There is no MCP step in Welcome (owner decision November 2026): it was friction before the user ever saw the app, and phones could rarely finish it. Processing always opens the schedule. Instead, `components/app/tours/McpPromptTour.vue` (mounted in `AppSidebarLayout`) invites the user from inside the app:

- **Shown** while the shared `mcpPrompt` prop is set (`HandleInertiaRequests::mcpPrompt()`, with the MCP URL the steps show: a current workspace whose account has app access, or self-hosted, and no AI of the user connected to that workspace (`HasConnectedMcpClient`, the rule the MCP settings list follows); the connection is cached five minutes per user and workspace, while app access is read on every page, so the card and the referral survey show on the first page after an account gets app access), on `sm` and up, never on the MCP settings page or the integration pages, and never while the "How did you find us?" survey shows (the survey goes first).
- **Closing it** (the X, labeled "Not now") is kept in the browser storage as the `mcp.prompt` entry of `tours` (`useTourProgress('mcp.prompt')`, see "Browser storage"): no database column. Another browser shows it once more. Connecting an AI hides it everywhere, because that comes from the server.
- **Browser tests** see the card on almost every page (a test user has app access and no AI). A test whose page should not carry it calls `connectAiTo($user)` (`tests/Pest.php`), which connects an AI to the user's current workspace; never hide it through the browser storage.
- **The card** shows the best-known apps as overlapping avatars (ChatGPT first, on top), and two buttons in the brand colors of Claude and ChatGPT; the close button is the way out. Each opens that app's connect steps (`McpConnectDialog`) on the page the user is on. While the card or its steps are on screen, the card asks `app.mcp.prompt.show` every two seconds, so an AI connected from anywhere (the card, an integration page, another tab) hides it; only `connected: true` hides it with confetti (as the integration pages do) and forgets the cache (an integration page that finds its app connected forgets it too), never `mcpPrompt` turning null, which losing access or switching workspace also does.
- **Cloud and self-hosted connect differently.** Claude and ChatGPT list TryPost Cloud in their directories (`directoryUrl`), so there is nothing to paste; on self-hosted the steps add its own MCP server by hand (`connectorUrl`). Never send a self-hosted user to a directory page: it connects the Cloud.
- **Tracking:** each answer posts to `app.mcp.prompt.store`, which dispatches `mcp.prompt_clicked` (with the `client` picked: `claude`, `chatgpt` or `other`) or `mcp.prompt_dismissed` (`App\Enums\Mcp\PromptAnswer`). The connection itself is `mcp.connected` (`TrackMcpConnection`), whatever led to it.

## Writing in-app copy

Text inside the app (popovers, empty states, dialogs, tooltips that ask for an action, errors, toasts) talks to the end user, who is in the middle of doing something. Write it from their side, not from how the system is built. The `copywriting` skill in `.agents/skills` is for marketing pages; it does not apply here.

**Full guide, examples, per-component rules, the review checklist and the sources: the `in-app-copy` skill** (`.claude/skills/in-app-copy/SKILL.md`, mirrored in `.agents/skills` and `.cursor/skills`). Load it before writing or reviewing any user-facing string. The rules below are the minimum.

- **A prompt that asks the user to act follows three steps, in this order** (owner decision October 2026):
    1. **What is missing, in the user's words and addressed to them:** "You haven't set up this channel's queue yet". Not a system state ("Set up the queue first", "No posting times configured").
    2. **Why it matters for what they just tried:** "To add posts to the queue, set this channel's posting times." Tie it to the click that opened the prompt, never to how the feature works in general.
    3. **The next action, named by its button:** the body leads to the button ("Set posting times"), and the button says exactly what happens. Keep a way out ("Not now").
- **Talk to the user ("you"), lead with the point, keep it short.** One or two sentences. No explanation of the mechanism before the user knows what to do, no apology, no "please", no blame, no generic "This action cannot be undone" line.
- **A user who cannot do the action** (a member without the permission) gets the same title and a body that names who can do it: "To add posts to the queue, a workspace admin needs to set this channel's posting times." Never show them a button they cannot use.
- **Errors say what happened and how to fix it**, in the interface's voice: "Couldn't load music from Instagram. Try again." Not "Something went wrong".
- **Use the words the user already sees on screen.** The same action keeps the same name everywhere (the button "Add to queue", the tab "Queue", the prompt "the queue"). Never introduce internal names (slots, holders, destinations, meta).
- **Every locale follows the same structure**, written natively, not word for word: keep each locale's existing word for the feature (Fila, Warteschlange, file, cola), and rephrase a sentence that needs grammatical gender for the user into an impersonal one (Polish "Kolejka tego kanału nie jest jeszcze skonfigurowana").
- Reference: the queue setup popover (`posts.publish.actions.queue_setup`, shown by `AddToQueueButton.vue`).

## Translated copy must fit its UI slot

Every lang string is rendered in all locales, and the longest one decides the layout. Menu items, buttons, tabs, badges and other single-line controls must not wrap onto a second line in any locale.

- When adding or changing a key, check the longest translations (French, German, Ukrainian, Russian, Polish and Portuguese usually run longest) against the slot, and shorten the copy in that locale rather than letting it wrap. A shorter natural phrase beats a literal one (`Ajustes do workspace`, not `Configurações do workspace`).
- Never fix a wrap by truncating the text or widening one locale's layout; the label has to stay readable everywhere.
- A settings page description (the line under the page title in `SettingsLayout`) stays on one line in every locale, next to the header action.
- Single-line copy is guarded by `tests/Feature/App/SingleLineCopyTest.php`, which fails when any locale's translation of a watched key gets longer than its budget in `tests/fixtures/single-line-copy.php`. When adding a button, tab, menu item or badge label, add its key there with the length of its longest translation; raise a budget only after checking the slot still fits.
- Do not write browser tests that measure whether a label wraps (pixel widths, line counts, `Locale::cases()` loops over rendered text). They depend on the machine's fonts and fail differently on CI and locally; they were replaced by the length test in October 2026 (owner decision).

## AI agents (`app/Ai/Agents`)

- **Never** embed prompts in PHP (`<<<PROMPT`, heredocs, or long string literals in `instructions()`).
- Put system/instruction text in Blade under `resources/views/prompts/` (e.g. `prompts.post_content.assistant`, `prompts.post_image.alt_text`).
- In `instructions()`, return `view('prompts....', [...])->render()` and pass only the variables the Blade file needs — same pattern as `PostWritingAssistant` and `MediaAltTextGenerator`.

## AI language

- There is no workspace language. Every AI prompt receives `{{ $language }}` from `Locale::promptLanguage()` of the user the call runs for: the requesting user on the web, the post author for Google Business `languageCode` (`bcp47()`), the repurpose creator for Repurpose. Fall back to `Locale::DEFAULT` when that user is gone.
- A rewrite of existing text (shorten, rephrase, tone) keeps the text's own language; only new text is written in `{{ $language }}`.
- AI is web only: no REST API endpoint and no MCP tool calls an AI agent.

## Stripe Checkout (offers)

Everything that is not the full price is an offer (owner decision October 2026): the discount, the trial and the promotion code field live on the `offers` row (see "Offers"), never in env or in controllers. All of it goes through `App\Support\Billing\ConfigureSubscriptionCheckout` (called from `StartSubscriptionCheckout`).

There is no checkout env (owner decision October 2026; `REQUIRE_CARD_FOR_TRIAL` and `CASHIER_TRIAL_DAYS` were removed, so a forgotten env value can never override an offer). An account has app access with a subscription, or during a generic trial an offer started (see below). Signup alone never grants a trial.

Standing constraints:
- Without an offer the checkout charges the full price at once, with no coupon and no trial, and shows the promotion code field (owner decision October 2026), so a code from support or a partner still works. With an offer, the field shows only when its row has `allow_promotion_codes`.
- An offer applies what its row sets: `stripe_coupon_id` (the discount), `trial_days` (clamped to Stripe's 2-day minimum), `allow_promotion_codes` and `requires_card`. Stripe rejects a coupon and promotion codes on one session but accepts a trial with either, so a coupon wins and the field is left off; a trial goes with both.
- There are no fm1 coupon or promotion code envs any more (`STRIPE_*_FIRST_MONTH_COUPON_ID` and `CASHIER_ALLOW_PROMOTION_CODES` were removed in October 2026). Every offer reaches an account through its link, or as the default offer (see "Offers"): the 7-day trial (`ft7d`, `trial_days` 8 because Stripe Checkout counts the trial one day short and shows 8 as 7 days, `first_subscription_only`), the 7-day trial without a card (`ft7dnc`, `first_subscription_only`, so a former customer can never take free days again, `trial_days` 7: it never opens Stripe, so the generic trial lasts exactly what the row says), the `$1` first month (`fm1`, `first_subscription_only`) and Black Friday (`bf26`). An owner left without a usable offer (no link, or none they can still use) gets the default offer an admin marked; with no default, they pay the full price. Do not reintroduce a checkout env.
- First-subscription offers skip an account with a prior real subscription (`incomplete` / `incomplete_expired` still qualify).
- An owner without app access is always sent to the plan step (`EnsureAccountReady`, the old subscribe route): it sends them back to the first unanswered step, so a new owner still starts at persona while a former customer lands on the plan directly.
- Welcome checkout is the last Welcome step, the plan step (`app.welcome.plan.store`): it shows only the per-channel plan and always opens Stripe Checkout on its monthly price (see "Plans, channels and workspaces"). Offers apply there and, coupons only, at **Subscribe now** on billing.
- An offer with `requires_card = false` and `trial_days` (`Offer::startsWithoutCard()`) never opens Stripe: the Welcome plan step starts Cashier's generic trial (`StartGenericTrial`: `accounts.trial_ends_at`, the per-channel `plan_id`, the redemption, `trial.started`) and goes on to Processing (owner decision October 2026). The account has app access while it lasts (`Account::hasAppAccess()` = subscribed or `onGenericTrial()`), billing shows the trial and **Subscribe now** (`app.billing.checkout`), a Checkout on the plan's monthly price charged at once, without carrying the days left of the trial (owner decision October 2026), applies a coupon offer claimed meanwhile (never a trial) and returns to billing after paying (`app.billing.processing?from=billing`, read through `CheckoutOrigin`). Only the per-channel plan gets an offer (`StartSubscriptionCheckout::qualifiesForOffer()`). An old subscription ending during the trial leaves its plan alone, and a second submit of the no-card trial starts nothing. The Welcome no-card trial goes through Processing too (`from=welcome`, ready at once), which opens the schedule like a paid checkout. Cashier's `customer.subscription.created` handler clears `trial_ends_at`. When the trial ends without a subscription, access stops and the owner is back at Welcome. Every other offer goes through Stripe Checkout and asks for a card.
- Prefer documenting durable billing decisions here (and in `AGENTS.md`) — do **not** create a `.ai/` rules folder for this project.

## Plans, channels and workspaces

TryPost sells one plan, billed per channel (ENG-53, owner decision December
2026): $19/month with 5 channels, $3 for each channel from the 6th to the 100th,
$1 from the 101st on. Workspaces and members are unlimited, and there is no
yearly price. The older flat plans stay for the subscribers already on them.

| slug | name | price | included_channels | bills_extra_channels |
| --- | --- | --- | --- | --- |
| `channels` | Socials | graduated: 5 for $19, then $3, then $1 | 5 | true |
| `socials` | Socials (legacy) | $19/mo, $190/yr | 30 | false |
| `workspaces` | Workspaces (legacy) | $99/mo, $990/yr | 30 | false |
| `workspace` | Workspace (legacy, archived) | $12/mo per workspace | 30 | false |

- **Plans differ by data, never by slug.** Two columns decide everything:
  `plans.included_channels` (what the price covers) and
  `plans.bills_extra_channels` (the subscription's quantity is its channel
  count). `Plan::perChannel()` is the plan new owners get. Never compare
  `plan->slug`. A legacy plan's cap (30) is its `included_channels`, changed in
  the data at any time, never in code.
- **The per-channel price** is one graduated Stripe price
  (`STRIPE_CHANNELS_MONTHLY`: up to 5 flat $19, up to 100 at $3, then $1), and
  the subscription quantity is the account's channel count
  (`Account::billableChannelCount()`, every channel of every workspace; the
  quantity is at least 1). A legacy subscription keeps a flat price with quantity 1. Every
  price shown to a user comes from Stripe (`PreviewChannelCharge`, an invoice
  preview), never computed in code; the admin's MRR and the PostHog revenue
  of a tiered price sum its tiers (`StripePriceAmounts::itemCents()`). The
  billing page's breakdown is the one exception: each tier line is Stripe's
  own tier amount times the account's channels in that tier (the flat first
  tier also shows its amount divided by its channels), every tier is shown,
  one the account does not reach at zero, and the total under it is the
  preview's.
- **`Account::channelAllowance($adding)` is the one rule** for connecting
  (`ChannelAllowance`): within the plan is `Free`; past it, `Charge` on the
  per-channel plan, `MovePlan` on a legacy one (the 31st channel moves the
  account to the per-channel plan, priced on all its channels), `Subscribe`
  without a subscription (a no-card trial included); self-hosted is
  `Unlimited`.
- **Connecting past the plan.** On the per-channel plan a new channel is
  charged at once without asking, for the owner and members alike (they
  agreed to the price when they subscribed). A legacy account at its cap is
  asked before picking a network: "Connect channel" posts to
  `app.channels.connect-check.store` and, at the cap, opens
  `ChannelChargeDialog` for the owner (a member is told the owner must
  switch); confirming, after ticking the acknowledgment, posts to
  `app.billing.channels.move.store` (`ApplyChannelCount::movePlan()`) and
  then opens the networks. `ReserveChannels` still refuses an unconfirmed
  move with `ChannelChargeRefused::unconfirmed()` for the paths that skip the
  check (the connect page's `channelCharge` flash, Telegram's 409). The
  dialog shows the Stripe preview and the price's tiers in the
  subscription's currency (`PreviewChannelCharge`, the price's
  `currency_options`; the per-channel price carries BRL tiers too, so every
  Stripe environment needs them before deploy).
- **`ApplyChannelCount` is the one writer of the quantity** (under
  `channel_billing:{account}`): growth is invoiced at once and left pending
  when the card fails (`ChannelChargeRefused`, nothing connected); moving a
  legacy plan errors when the card fails instead (Stripe refuses
  `pending_if_incomplete` on a swap that carries tax rates), so the plan
  stays as it was; a removal is
  credited by Stripe on the next invoice. Disconnecting queues
  `ShrinkChannelQuantity`, which logs the account with `Log::error` when it
  gives up, so a quantity left above the count shows in Nightwatch; nothing
  reconciles it on a schedule.
- **Legacy accounts above their cap** (`Account::mustReviewChannels()`) are
  sent to `app.billing.channels.review` by `EnsureChannelsReviewed` on every
  app page until they move (`ApplyChannelCount`), remove channels down to the
  cap (`DisconnectChannel`) or cancel at once in the Stripe portal
  (`STRIPE_PORTAL_CANCEL_NOW`, a portal configuration that cancels
  immediately; the credit stays on the Stripe customer). Only the owner acts
  there. Meanwhile the publish job holds back posts on the channels past the
  cap (`ErrorCategory::ChannelOverPlan`, retryable; the oldest channels stay
  covered, `Account::channelsWithinPlan()`). The review screen, its middleware
  and this guard are temporary: ENG-77 removes them once no legacy account is
  above its cap. Every other cancellation is unchanged.
- **Tracking:** `billing.channels_changed` (from, to) and `billing.legacy_moved`
  from `ApplyChannelCount`, and the review's `billing.channels_review_moved`,
  `_reduced` and `_cancelled` (`ChannelBillingEvent`, `TrackChannelBilling`).
- **Workspaces are unlimited on every plan**, legacy included (owner decision
  December 2026): the channel count is the only limit. `plans.workspace_limit`,
  the workspace upgrade dialog and its creation check were removed; do not
  bring a workspace cap back. `WorkspacePolicy::create()` is owner-only, and
  any owner with app access creates as many as they want, the no-card trial
  included: no subscription check either.
- Welcome's plan step (`app.welcome.plan`, after the current-tool step) shows
  only the per-channel plan and checks it out on the account's channel count
  (the first tier charges $19 for up to 5, so nobody pays less), so an offer's
  price is always about it. There is no plan picker anywhere: a legacy
  subscriber switches through "Switch to per-channel pricing"
  (`ChannelChargeDialog`, `app.billing.channels.move.store`), and the
  per-channel plan has nothing to change to. Subscribe now on billing
  (`ChangePlan`, under `AccountPolicy::swapPlan`) only opens a Checkout for a
  generic trial. Welcome checkout never writes `plan_id` —
  `StartSubscriptionCheckout` **clears** a leftover `plan_id` so Processing
  cannot treat a stale row as paid. The `customer.subscription.created` /
  `updated` webhook maps the price to its plan (`Plan::forStripePrices`) and
  writes on `active` / `trialing`, **clears** on `unpaid` / `canceled` /
  `incomplete_expired`, and leaves `past_due` / `incomplete` alone. `deleted`
  always clears.
- **AI usage is not recorded or metered.** There are no credits, no usage log
  (`workspace_ai_usages` was dropped in September 2026) and no ceiling.
  `AccountPolicy::useAi` checks app access and nothing else. Do not
  reintroduce per-call usage recording.

## Offers (`?offer=` links)

An offer is anything the Welcome checkout gives instead of the full price
(owner decision October 2026): a Stripe coupon, a trial, the promotion code
field, or a mix. The 7-day trial (`ft7d`), the `$1` first month
(`fm1`) and campaigns such as Black Friday (`bf26`) are all offers. It
lives in `offers` (`slug` and `starts_at` required; `stripe_coupon_id`,
`trial_days`, `ends_at` and `max_redemptions` nullable: no coupon, no trial, no
end, no limit; `allow_promotion_codes`, `first_subscription_only` and
`show_banner` false by default; `requires_card` true by default) and reaches an account through the pivot
`account_offer` (`claimed_at`, `redeemed_at`).

- **Capture.** `CaptureOffer` (web middleware) reads `?offer=<slug>` on any page.
  A signed-in owner claims it at once (`ClaimOffer`). A guest's slug waits in the
  session, only when it names an available offer, and the first authenticated
  request claims it, so email signup, Google, GitHub and login need no code of
  their own; moving between register and login keeps it. Slugs match exactly on
  both engines through `Offer::findAvailable()` (MySQL compares without case). Ads and landing pages link to `/register?offer=<slug>`, win-back emails to
  `/login?offer=<slug>`. There is no offer page or route.
- **Default.** An admin marks at most one offer as the default on the Offers
  page (owner decision December 2026): `offers.is_default` holds `true` or
  `null` under a unique index, so the database refuses a second one on both
  engines, and marking an offer takes the flag from the previous one in the same
  save (`SaveOffer`, both changes in the activity log). `CaptureOffer` hands the
  link's slug and the waiting one to `ClaimOffer::firstOrDefault()`, which claims
  the first that works and otherwise the default (`claimDefault()`) for an
  owner left without a usable offer
  (`currentOffer()` null), so someone who finds the app straight from Google
  still gets it; it follows every rule of a claim, and is never claimed while an
  admin impersonates the owner (a link's offer still is). Every claim locks the
  account row first, and the default's checks again under that lock, so a link
  claimed in parallel is never followed by the default; the latest claim wins.
  A claim is never taken back:
  turning the default off or moving it to another offer only changes what is
  claimed after that, and ending the offer is how to stop it for those who hold
  it. The marketing site sends its own fallback (the `CURRENT_OFFER` constant in its `src/lib/offer.ts`) until
  it is set to `null`, and that fallback is a link's offer, so it wins over the
  default.
- **Who gets it.** Only an account owner whose account has no active
  subscription: new signups and former customers alike, unless the offer is
  `first_subscription_only`, which skips an account that was ever billed or
  already redeemed an offer, a no-card trial included
  (`Account::isFirstTimeSubscriber()`; Cashier clears `trial_ends_at` on any new
  subscription, so the redemption is the lasting record), so trials and
  the `$1` month never stack. `Offer::scopeAvailableTo()` holds both rules
  and drops offers the account redeemed. An unknown, not yet started, ended or
  full offer is ignored silently and nothing is kept for later. A redeemed offer
  is never offered to that account again.
- **The `offers` row is the only source of truth for dates and places.** The
  Stripe coupon has no `redeem_by` and no `max_redemptions`. Only redemptions use
  up a place (`Offer::scopeAvailable`), never a claim; two checkouts racing for the
  last place may both get it (accepted).
- A trial means `trial_days > 0` (`Offer::hasTrial()`); `0` is no trial.
- **Checkout.** `Account::currentOffer()` picks the latest claim the account may
  still use, else none (full price).
  `ConfigureSubscriptionCheckout::apply()` applies it. Validity is checked again
  when checkout starts. The controller resolves the offer once (`Account::currentOffer()`) and
  hands the same one to `StartSubscriptionCheckout` and `apply()`, so the coupon,
  the metadata and the tracked events agree. The offer id and slug go in the
  subscription metadata (`trypost_offer_id`, `trypost_offer_slug`) and the slug in
  the session metadata; the `customer.subscription.created` / `updated` webhook
  writes `redeemed_at` (`RedeemOffer`) only once the subscription is `active` or
  `trialing`, so an incomplete checkout never uses up a place. Offers apply at the
  Welcome checkout (the per-channel plan) and, coupons only, at Subscribe now on
  billing (`currentOffer(withTrial: false)`).
- **Revenue is counted once.** `conversion_*` goes on the event of the charge: `checkout.completed` for a Checkout charged at once, `trial.converted` for a trial charged when it ends. A trial without a card that subscribes active sends both events, and its `trial.converted` carries no `conversion_*` (`TrackTrialConverted` `withRevenue: false`).
- **Tracking.** `checkout.started` is sent by `StartSubscriptionCheckout` itself, on the owner, for every Checkout (Welcome, Subscribe now, plan change), never by a controller. The offer goes to PostHog only with the checkout, as the property
  `offer` holding its slug (`bf26`, `ft7d`, null without one) on
  `checkout.started`, `checkout.completed`, `checkout.expired` and the account
  group (set on subscription creation). There is no offer event of its own. The old `is_first_month_offer`,
  `first_month_coupon_id` and `first_month_offer_ends_at` are gone.
- **Copy.** Each offer's copy lives in `lang/<locale>/offers.php` under the
  slug with dashes as underscores (`free-trial-14-days` → `free_trial_14_days`; the short slugs `ft7d`, `fm1`, `ft7dnc` and `bf26` keep theirs): `name` (the
  banner's tag), `headline` (the banner's sentence), `price`, `period` and an
  optional `unit` shown next to the price (`/month` for Black Friday; a trial or
  the `$1` first month has none, so their copy decides it, never the code), in all
  all locales, plus an optional `terms` for the line under the button (a trial
  without a card says no card is needed; without it the line is
  `welcome.plan_cancel_anytime`); the step adds "up to :count channels" to the
  period (`welcome.plan_offer_period`) and the extra channel price under it, so
  an offer's copy never names channels; the price is display text per locale, like
  `billing.subscribe.prices.socials.monthly`. Nothing about the discount is
  stored in the database, and the banner (`name`, `headline`) is optional: an
  offer has both or neither, while `price`, `period` and `checkout_button` are required
  (`OfferCopyTest`). Each trial length is its own offer with its own copy
  (`ft7d`, `free-trial-14-days`), so several can run at once. The page has no fallback language, so `OfferResource`
  checks each key in the current locale only. The Welcome plan step shows the
  banner (a `bg-foreground` pill, the name in a `bg-background` uppercase tag) only when the row has `show_banner` and `name` and `headline` exist, and the offer price only when `price` and `period` exist; it never
  prints a raw key. The button that opens Stripe Checkout is
  the offer's `checkout_button` (required, like `price` and `period`), or
  `welcome.plan_checkout_button` without an offer; without an offer the step
  shows the full price.
  `tests/Feature/App/Offer/OfferCopyTest.php` fails when an offer misses its copy in
  any locale.
- **Adding an offer.** Create its coupon in Stripe when it has one (no dates, no
  limit), add its
  copy to all locales and deploy, then create the offer on the admin
  Offers page (`admin.billing.offers.index`) of each environment (owner decision
  November 2026; still no data migration, since the coupon id differs between
  Stripe test and live). The page edits only the `offers` row: it refuses a
  coupon its Stripe account does not have, shows the locales an offer's copy is
  missing in, never changes a slug, ends an offer at once, deletes only one
  nobody redeemed, and marks the default. Every change is in the admin activity log. Locally,
  `php artisan db:seed --class=OfferSeeder` adds the test-mode offers; it is not
  part of `DatabaseSeeder`, so tests never start with them.

## Feature flags (Laravel Pennant)

A feature that is not open to everyone yet is turned on per account with Laravel Pennant (owner decision December 2026). The values are in the `feature_flags` table (the `database` store). The Inbox is the first one.

- **One class per feature** in `app/Features`, with a `#[Name]` and an `Account` scope, found by `Feature::discover()`. `before()` holds rules that follow live state (the Inbox: off on an install with no inbox network, `InboxDrivers::hasNetworks()`, then on when self-hosted, then off for an account without app access, `Account::hasAppAccess()`, so an account that stops paying stops syncing); its answer is never stored, so a config change applies at once, and it takes `?Account` so self-hosted stays on with nobody signed in (ChatGPT's anonymous tool list). `resolve()` is the default, which Pennant stores the first time it reads the feature for an account.
- **Checking it:** the default scope is the current workspace's account (`Feature::active(Inbox::class)`). Background code has no current workspace, so it checks the account it works on (`$account->features()->active(Inbox::class)`), never the default scope.
- **Routes** (web and API) use Pennant's `EnsureFeaturesAreActive::using(...)` and nothing else, which answers 403 with `common.feature_unavailable`, an install with no inbox network included. The Meta webhook has no account when it arrives, so it carries no flag: it still answers Meta's verification, and `HandleMetaWebhook` drops the events of every account without the Inbox (`$account->features()->active(Inbox::class)`).
- **The frontend** reads every flag of the current workspace's account from one shared prop, `featureFlags` (`Feature::for($account)->all()`, null without a workspace; typed `FeatureFlags` in `types/app/feature-flags.ts`), through `useFeatureFlag('inbox')`. A new flag adds its key there, never a prop or resource field of its own.
- **MCP tools** of a gated feature carry `#[RequiresFeature(Inbox::class)]` and the `RegistersWithRequiredFeature` trait, whose `shouldRegister()` reads the attribute, so without the flag they are neither listed nor callable.
- **Connect** asks for the Inbox scopes only when the account has the Inbox (`ChannelPermissions::scopesForConsent()`). A channel connected without them has to be reconnected.
- **Turning a flag off** leaves the account's Meta webhook subscriptions live; `HandleMetaWebhook` drops their events, so nothing is stored.
- **Turning it on for an account:** `php artisan tinker --execute 'Laravel\Pennant\Feature::for(App\Models\Account::findOrFail("<id>"))->activate("inbox");'`
- **Graduating one:** delete the class and its checks, then run `php artisan pennant:purge <name>` on deploy.
- **Tests** run with every flag on (`Feature::define('<name>', true)` in `tests/Pest.php`; a new flag adds its line there). A test of an account without the Inbox calls `defineInboxFlag(false)`, never `Feature::define()` again: Pennant keeps the value it already resolved, and the helper purges it. A test of the feature class itself (an install with no inbox network) calls `useInboxFeatureClass()`.

## Where code lives (app, admin, shared)

One rule for both ends (owner decision November 2026): **entry layers split by who comes in, domain layers split by subject.**

- **Backend entry layers split by surface:** `routes/` (`app.php`, `admin.php`, `api.php`, `ai.php`, …), `app/Http/{Controllers,Requests,Resources,Middleware}/{App,Admin,Api,…}`, `app/Mcp`, and the tests (`tests/{Feature,Browser}/{App,Admin}`).
- **Backend domain layers split by subject, with the admin's own code apart** (owner decision December 2026): `Actions`, `Support`, `Enums`, `Services`, `Dto`, `Jobs`, `Models`, `Console/Commands`, `Rules`, `Policies`, `Observers`, `Listeners` hold `Post/`, `User/`, `Billing/`… for what the app uses (the admin included), and an `Admin/` folder, split by subject the same way, for what only the admin uses (`Actions/Admin/User/BlockUser`, `Actions/Admin/User/Profile/BuildBilling`, `Actions/Admin/RecordAction`, `Enums/Admin/ActionType`, `Support/Admin/Impersonation`). Inside `Admin/` a name does not repeat `Admin` or the subject its folder already says (`ListUsers`, not `ListUsersForAdmin`). There is no `App/` folder in these layers, and `Models` stays flat. When the admin needs what the app already has (a user's sessions, the subscription discount, the connected AI apps), it calls the app's action (`ListActiveSessions`, `SubscriptionDiscountResource`, `ListConnectedMcpClients`) instead of a copy; when an `Admin/` class gains an app caller, it moves to its subject folder in the same change.
- **Frontend:** `pages/`, `components/`, `composables/`, `lib/` and `types/` each hold `app/` (only the app uses it) and `admin/` (only the admin uses it); the root of each keeps only what both import directly (`components/PlatformLogo.vue`, `components/settings/SettingsSection.vue`, `lib/helpers.ts`, `lib/utils.ts`, `types/analytics.ts`…) and `components/ui`. `layouts/` stays flat (`AdminLayout.vue` next to the app's). When a file under `app/` gains an admin consumer (or the other way round), move it to the root in the same change; when the root's last consumer on one side goes, move it into the other side.
- **Inside the admin's frontend:** `components/admin/` mirrors `pages/admin/` (`users/`, `users/profile/`, `users/insights/`, `posts/`, `networks/`, `quotas/`, `billing/{subscriptions,insights,offers}/`), with what several admin pages use in `components/admin/shared/` and the frame (`AdminSidebar.vue`) at its root; `lib/admin/*.ts` drop the `admin` prefix (`lib/admin/format.ts`); `types/admin/` holds one file per area (`users.ts`, `billing.ts`, `shared.ts`…), imported from the file that defines the type (`@/types/admin/users`), never through an index.

## Admin (`/admin`)

The in-app admin lives at `/admin` (`routes/admin.php`, pages under `resources/js/pages/admin`, controllers under `app/Http/Controllers/Admin`; see "Where code lives" for the rest). It is TryPost Cloud's only.

- **Off on self-hosted** (owner decision November 2026): every admin route sits behind `EnsureAdminEnabled` (404 when `trypost.self_hosted` is on) and the app menu never offers it there (`auth.user.can_access_admin`). Nothing inside the admin checks `self_hosted` again. Its tests run as Cloud (`tests/Pest.php` turns `trypost.self_hosted` off for `Feature/Admin` and `Browser/Admin`).
- **English only** (owner decision December 2026), like the "What's New" modal: the admin is a tool for the TryPost team, so its pages, components and payloads write their copy in English, never through lang keys or `$t`. Two exceptions: the app's way in, the `sidebar.admin` menu item, translated like the rest of the app menu; and a shared app component the admin reuses as it is (`AnalyticsRangePresets`, whose `analytics.ranges.60d` / `90d` exist for the admin's presets), which keeps its own translations.
- **Money is shown in US dollars** (owner decision December 2026), whatever currency the customer was charged in (TryPost charges in USD and BRL, and the Stripe account settles in BRL). A price reads the Stripe price's USD `unit_amount` (`StripePriceAmounts`); an invoice reads its `*_usd` columns. A stored invoice keeps its own currency and amounts as Stripe sent them, for what the customer sees (their invoice PDF); only the admin reads the USD columns.
- **Who gets in:** only the accounts whose email is in `ADMIN_EMAILS`, verified or not (owner decision November 2026: list only emails that already have an account, since the first signup with a listed email gets in) (`User::canAccessAdmin()`, through `EnsureCanAccessAdmin`); anyone else gets a 403. Horizon uses the same check, self-hosted included. The list is empty by default.
- **Stopping an impersonation** (`DELETE /admin/impersonation`, `admin.impersonation.destroy`) is the one admin route without `EnsureCanAccessAdmin`: the signed-in user is then the impersonated one. It keeps `EnsureAdminEnabled` and `auth`, and `AdminGuardsTest` holds it to exactly that.
- **Only the user deletes their own account** (owner decision December 2026): `UserPolicy::delete` refuses it while impersonating and the profile page hides the section.
- **Nothing is tracked on an admin page or while impersonating** (owner decision December 2026): the shared `tracking` prop (`HandleInertiaRequests`) is the one rule, read by PostHog (`syncPostHogTracking()`, before each page shows), the data layer (`initializeDataLayer()`) and the GTM partials in `app.blade.php`. The server's PostHog events stop through `PostHogService` while impersonating. Never add a second check.
- **An admin's history is encrypted** (`EncryptAdminHistory`, on every web request of a user who can access the admin or is impersonating), and a suspended account's tabs clear theirs once, on the way to the suspension screen, which shares nothing of theirs (`HandleInertiaRequests::sharedUser()`).
- **People → Insights** (`admin.users.insights.index`): Overview (usage against the period before, customers by lifecycle stage worked out live through `ResolveLifecycleStage`, channels and posts per account), Top accounts (one sortable table: posts sent, via API and MCP, channels connected, posts failed) and Churn risk, the last two loaded when their tab opens. Churn risk reads the paying accounts (`Subscription::scopePaying`); its signals (stopped posting, never posted or no channel a week after subscribing, posting halved, failing, channels broken, cancelling, past due) each weigh into a risk level (`BuildChurnRisk::assess()`), which a user's profile reads too (`BuildHealth`).
- **Every admin action is in the activity log** (`RecordAction`, log `admin`): blocking and unblocking a user, starting and stopping impersonation, retrying a failed post, adjusting a wallet, and creating, editing, ending or deleting an offer. The log keeps 365 days: the daily `activitylog:clean` deletes older entries (`clean_after_days` in `config/activitylog.php`), the admin's included.

## Multiple social accounts per network

A workspace may connect as many accounts of the same network as it wants (two
LinkedIns, three Instagrams, ...). There is **no** one-per-network rule and no
flag for it. Do not reintroduce either. What still holds:

- Reconnecting the same `platform` + `platform_user_id` updates the existing row
 (`SocialAccount::connectIdentity()`). The connect confirmation page offers an
 identity already connected on the same platform as "Already connected" (picking
 it refreshes the row) and drops one seated under another platform of the
 network, so one identity can never be seated twice under two platforms of one
 network (Instagram directly and via Facebook).
- `Platform::network()` still collapses variants (LinkedIn profile/page,
 Instagram standalone/Facebook) — that grouping drives the accounts UI, not a cap.
- `accounts.connect.errors.network_taken` / `accounts.telegram.network_taken` stay
 in the lang files because `NetworkAlreadyConnectedException` still uses the key
 for a reconnect that collides on the unique identity index.

## Queue slots

A queued post keeps its slot. The queue is **not** packed into the first free
slots any more (user decision 2026-10-02: a post dropped on a slot on the channel
page must stay there). The rule lives in `ReflowChannelQueue` (`handleLocked()` and
`isFreeSlot()`) and `Post::scopeOccupyingSlotsOn`:

- A queued post stays while its instant is still a slot of the channel's posting
  schedule and more than a minute out. Nothing moves it implicitly.
- Next takes the **first free** slot (gaps first). Top takes the first slot not
  held by a custom post and shifts the contiguous run of queued posts behind it
  to the next gap only.
- Reordering (drag one queued post onto another, Move up/down) swaps the posts
  among the instants they already hold.
- Deleting, drafting, publishing now or re-timing a queued post leaves its slot
  free; there is no pull-forward reflow.
- A schedule change re-places only posts whose slot vanished, into the first
  free slots in order. A time zone change first gives every queued post the slot
  at its same local clock time in the new zone (even when its old instant is
  another slot there), then the first free slots in order; pending holders follow the same rule. With
  no slot left a queued post becomes custom at its time.
- Any scheduled post (custom too) on a slot instant occupies it: no "+ New" there
  and the queue never double-books it.
- A queue request pending approval that holds an instant (a queued post edited, or a
  "+ New" slot post saved, by a member who needs approval) keeps reserving that slot for
  placement, reflow, move-to-slot, "+ New" and the composer shortcuts
  (`Post::scopeOccupyingSlotsOn`). Approving keeps it there while the slot still
  exists and is free (`ReflowChannelQueue::isFreeSlot`), else it takes the first
  free slot; rejecting or deleting frees it.
- The Queue timeline shows a reserved pending holder as its post card at that
  instant (`queue.pending`, visibility per `Post::scopeVisiblePendingApprovalsFor`):
  approve/reject for approvers, edit for the requester, never draggable. A viewer
  who may not see the request sees a gap there, never "+ New".
- "+ New" on a free slot (queue list and calendar chips) opens the composer at that
  slot's instant; saving it unchanged (same single channel, same instant) sends
  `queue_slot`, and `CreatePosts` stores it in that slot as a queue post under the
  channel lock, failing with `queue_slot` when `ReflowChannelQueue::isFreeSlot()`
  says it is taken. Changing the time or channels falls back to the normal rules.

## Connecting a channel (redirect + confirmation page)

There is no connect popup (owner decision 2026-10-06): no `window.open`, no
`postMessage`, no `PopupCallback`. Every OAuth network is a full-page redirect.

- The start route (`app.social.<network>.connect`) stores a
  `App\Support\Social\PendingConnection` in the session: network, workspace,
  validated reconnect id and the return page, kept only as a whitelisted
  `app.*` route name + parameters + query resolved from `return_to` (never a raw
  URL; `connectUrl()` sends the page's path and query, and the query is added
  after the route is rebuilt, so it can never change the page). "Try again",
  "Switch account", close (X), Back, cancel and the error states keep it, query
  included.
- The callback (registered redirect URIs unchanged) never writes a row. It hands
  the identities, tokens included, to `SocialController::offerIdentities()`
  (session only, 15 minutes) and redirects to `app.social.connect.show`. Every
  stop (cancel, missing publish scope, error, expired) goes through
  `failConnection()` / `ConnectFlowException`, which drops the tokens and keeps the
  return page for "Try again".
- "Finish connection" (`app.social.connect.finish`, `FinishSocialConnectionRequest`)
  only accepts keys the pending connection offered, re-checks `manageAccounts`,
  stores the picks in one transaction and, unless the channel charge is refused
  or needs the owner's consent (back to the page with the reason or the
  `channelCharge` flash, see "Plans, channels and workspaces"), goes back to the
  return page, the page the connection started from with its query (owner
  decision 2026-12-29), with the `connectedChannel` Inertia flash (the new
  account, or the first one when reconnecting or refreshing) that opens the
  posting goal wherever it lands for a new channel (`ConnectChannelDialog`,
  mounted in `AppSidebarLayout`). Finish posts with `replace: true`, so Back
  never shows the confirmation page again. A new channel connected from inside
  the composer (`edit` in the return page's query, no reconnect) comes back with
  `edit` dropped, so the composer and the posting goal never stack; a reconnect
  keeps it (Save & reconnect). A return page naming a channel no longer in the
  workspace (`PendingConnection::returnChannelId()`) falls back to the connected
  channel's publish page (`app.channels.publish`).
- An identity already connected in the workspace stays where the network listed
  it but is locked (owner decision 2026-10-06): muted card, a right-aligned
  "✓ Connected" (`accounts.connect.connected`) instead of a checkbox, never
  pre-checked, not counted in "N selected" and skipped by "Select all"; the
  counter starts at 0 and Finish stays disabled until a new one is picked. When
  every offered identity is locked the page adds `accounts.connect.all_connected`
  under the subtitle. The rule is `PendingConnection::lockedIdentityKeys()`, sent
  as `locked` on each card and enforced by `FinishSocialConnectionRequest`
  (`not_in`, 422 with `accounts.connect.errors.identity_connected`). A reconnect
  (validated `reconnect` id) locks nothing: its one card is pre-checked so the
  token can be refreshed.
- Bluesky (app password) and Mastodon (instance) keep their form step on the same
  page layout and end on the same confirmation page; Telegram keeps its dialog.
- "Switch account" (header of the select state) shows a "Connect a different account"
  step whose CTA restarts the flow with `switch=1` (only the exact value `'1'` counts,
  `SocialController::switchingAccount`), keeping reconnect and return page and
  discarding the first login. Where the network documents it, the restart asks for
  the account chooser again: Google Business `prompt=select_account consent`,
  Facebook and Instagram via Facebook `auth_type=rerequest,reauthenticate`, Mastodon
  `force_login=true` (YouTube, Instagram and TikTok already send theirs on every
  connect). X OAuth 2, LinkedIn, Pinterest, Threads and Discord document none, so
  the step's instructions are the only help there.
- Google connects (YouTube, Google Business) never send `include_granted_scopes`.
  TryPost may run every Google feature on one OAuth client, and that flag folds in
  the scopes the user granted elsewhere (the composer's `drive.file`), which Google
  refuses to combine with the YouTube scopes ("scopes that cannot be requested
  together"). Each Google flow asks for its own scopes only.

## OAuth scope formatting

- Keep OAuth scopes as arrays inside the app. When app code needs to build an
  OAuth parameter, use `App\Support\OAuthScopes::commaSeparated()` or
  `spaceSeparated()` according to the provider. Pass arrays directly to
  Socialite when the driver handles formatting.
- Use `OAuthScopes::parse()` for input that permits commas or whitespace and
  `parseSpaceSeparated()` when the protocol expects only spaces, as in Google
  Media's token response. Keep fallback behavior in the caller, where the
  context distinguishes a blank env override from an omitted token grant.

## Disconnecting a channel deletes its posts

`SocialController@disconnect` runs `DeleteChannelPosts::forAccount()` before it
deletes the account: every post of that channel (drafts, scheduled, pending
approval, failed, sent and imported) goes with its media. There is no orphaned
history — a post without a channel is a history that no longer exists.

- Quiet: no `post.deleted` webhook or notification per post.
- It deletes by `posts.social_account_id`, without a workspace clause: a post
  has one channel, so every post pointing at the account goes.
- Analytics publications stay and are only unlinked, never dismissed, so
  reconnecting the same identity re-imports its recent posts once.
- YouTube is the exception (YouTube API policy, III.D): the disconnect deletes
  the channel's stored YouTube analytics, its uploads cache and its avatar file
  (`PurgeYouTubeData::forChannel()`) and queues `RevokeGoogleGrant`, which
  revokes only when `GoogleGrantUsage` says no other channel of that Google user
  still uses the grant (see "Revoking a Google grant"). Deleting a workspace does
  the same (`PurgeWorkspace`).

## Member permissions and post approvals

A workspace membership (`user_workspace`) and an invite carry two flags:
`is_admin` (manages members, settings, channels) and `requires_approval` (the
member's posts need approval; always `false` for admins). There are no roles any
more (Admin / Member / Viewer) — `App\Enums\UserWorkspace\Role` was removed in
October 2026; do not reintroduce it. The account owner is always an admin and
publishes directly.

- Read abilities through `User::isWorkspaceAdmin()`, `requiresApprovalIn()`,
  `canPublishDirectlyIn()` and the `WorkspacePolicy` abilities (`createPost` =
  any member, `publishDirectly` / `approvePosts` = owner or member who publishes
  directly). On the client, `useWorkspaceAbilities()`.
- `App\Support\PostApproval` is the only approval rule. `CreatePosts`,
  `UpdatePost` and `ProcessRepurposeItem` decide through
  `PostApproval::isRequired()` with the acting user and store
  `Status::PendingApproval` instead of scheduling, queueing or publishing;
  `CreateChannelPost` stores the status its caller decided. `ApprovePost` replays
  the request through `UpdatePost`; `RejectPost` writes `Draft` with
  `PostApproval::transition()`. Media attached by the MCP/API attach tools goes
  through `AppendPostMedia`, which sends an approved, scheduled post back through
  `UpdatePost` when `PostApproval::isRequired()` says so. Never add a second check
  in a controller, API or MCP tool. System callers (`ScheduleNextOccurrence`, recovery) pass no actor and are
  never gated, so an approved recurring series keeps publishing.
- `posts.approval_requested_by` records who asked, which is not always the author
  (a member who needs approval editing someone else's approved post). It is set
  and cleared only by `PostApproval::transition()`; read it through
  `Post::approvalRequester()` / `scopeApprovalRequestedBy()`, which fall back to
  `posts.user_id` when it is null. Requesters see only their own requests in the
  Approvals tab and the calendar (`scopeVisiblePendingApprovalsFor()`), and the
  decision email goes to the requester.
- Approving, rejecting and any `UpdatePost` of a pending post run under the
  post's approval lock (`PostApproval::whilePending()`), which re-reads the post
  and fails with `posts.approvals.errors.not_pending` when it is no longer pending.
  `AppendPostMedia` takes the same lock for every post (`PostApproval::locked()`,
  no status requirement) and decides from the status re-read there. The lock is
  re-entrant within one process, so `ApprovePost` can call `UpdatePost`.
- A pending queue request has `schedule_mode = queue`, no `scheduled_at` and its
  position in `approval_queue_position`; it is placed in the queue only when
  approved. Approving replays the stored request through `UpdatePost` as the
  approver (`ApprovePost`), which records `approved_by` / `approved_at`.
- A repurpose item created by a member who requires approval stays marked
  Published while its posts are pending approval: the item records the hand-off to
  the queue, not the network publication.
- Approval emails go through `SendNotification` with `Type::Collaboration`, one
  email per post (owner decision October 2026): posts created together for
  several channels are separate posts, each approved on its own, so they are
  never grouped by `post_group_id`. A request emails every approver except the
  requester and is dropped when its post is no longer pending; a decision
  (`NotifyApprovalDecision`) emails the requester once it commits and is dropped
  when its post was deleted.
- The published and failed emails (`FinalizePostPublication::notify()`) go to
  every member of the workspace (owner decision October 2026; the owner is always
  a member); each user's notification preferences still decide whether it is sent.

## UI locale (`users.locale`)

The user's UI language lives in the database, on `users.locale`, cast to
`App\Enums\User\Locale`. That enum is the single source of truth for the
supported locales — there is no `config/languages.php` any more, and a case is
only valid if `lang/<value>` exists (`tests/Unit/Enums/User/LocaleTest.php`
enforces that).
The supported locales are the cases of `App\Enums\User\Locale` (18 today), and
every "all locales" / "every locale" in these rules means them.

- **There is no `locale` cookie.** The app stored the locale in the database
  until March 2026, moved it to a forever cookie, and moved it back here. Do not
  reintroduce the cookie: a second source of truth is what made the switcher and
  the register page disagree the first time.
- **`SetLocale` has exactly one rule:** an authenticated request renders in
  `Auth::user()->locale`, everything else in `Locale::DEFAULT`. It does not look
  at the request body, old input or `Accept-Language`. A logged-out visitor
  therefore always gets English from the server, including validation messages.
- **The auth switcher is client-side only.** It calls `loadLanguageAsync`, so
  changing language on login or register costs no round trip and touches nothing
  on the server. `useGuestLocale` holds the choice at module scope so it survives
  Inertia navigation between those screens, and it sets `document.documentElement.dir`
  from the picked language — for a guest that is the *only* source of direction,
  since the middleware renders `htmlDir` from the default on every request.
- **Register submits `locale` as a required hidden field** and creates the user
  with it: the language the visitor picked, else the browser's language
  (`detectBrowserLanguage` over the supported codes, so `pt-PT` becomes `pt-BR`),
  else `Locale::DEFAULT` (`signupLocale` in `useGuestLocale`). The page still
  renders in the default until the visitor picks; only the account gets the
  browser language. Lifecycle emails pick their language from it, so a signup
  must not start in English and switch minutes later.
  **Login submits it only once the visitor picks a language** — the field goes
  out empty otherwise, and an empty value leaves `users.locale`
  untouched. This asymmetry is load-bearing: the login screen always renders in
  `Locale::DEFAULT`, so an always-sent field would reset every non-English user
  to English on each login. Forgot and reset password do not send it at all.
- Google and GitHub signups send the same `signupLocale` as a query param on the
  start route, kept by `PreservesSignupPreferences` with the zone and clock (the
  OAuth callback itself tells you nothing reliable about the person). `CreateUser`
  falls back to `Locale::DEFAULT` for a missing or unsupported value. A returning
  user logging in through OAuth keeps their stored locale.

## User preferences (`/settings/preferences`)

Theme, time zone, time format, start of week and the composer's default posting
action live on `users` (`theme`, `timezone`, `time_format`, `week_starts_on`,
`default_post_action`, cast to the enums in `App\Enums\User`). Language is edited
on the same page but still goes through `ProfileController@updateLanguage` so
`SyncUser` keeps firing. Each control saves on its own (`PATCH`
`app.settings.preferences.update`, every rule `sometimes`).
`/settings/profile/notifications` follows the same rule: each switch `PATCH`es
only its field, there is no Save button, no success toast, and a failed save
rolls the switch back and toasts.

- **Three zones.** The channel zone (`social_accounts.timezone`) decides when a
  post publishes: queue slots and recurrence (see "Queue slots"). The user zone
  (`users.timezone`) is the default display zone, the composer zone for mixed
  channels, the zone of Insights ranges and of every email, and the default for a
  newly connected channel. The display zone (`?tz` → `publish.tz` → user zone) is
  only what the list and calendar show. The browser zone never shows or takes a
  time; it is only the suggested value at signup.
- **Insights days.** Range presets and custom dates are calendar days of the
  viewing user's zone (`DateRange::$timezone`, set by
  `ResolveAnalyticsRangePreset::selection()`). Publications are queried between
  `DateRange::startsAt()` and `endsAt()` (UTC instants of the first day's start
  and the last day's end there) and bucketed in PHP by `DateRange::localDate()`,
  never with `CONVERT_TZ` / `AT TIME ZONE`. This holds for web, API, MCP and the
  exports, and for the previous period. Account daily snapshots keep the
  network's calendar date and are matched by that date (`observedThrough` lets
  today's snapshot dated by the next UTC day still count).
- **Frontend zone.** `@/date`'s `getUserTimezone()` returns `auth.user.timezone`
  (the `userTimezone` ref in `resources/js/preferences.ts`); "now" comes from
  `userNow()`, never the browser clock. `userNow()` is a wall clock in the user's zone, not an instant: to ask whether a UTC instant has passed (`date.hasPassed()`), compare instants with `dayjs()`, or a browser in another zone than the user's is off by the difference. Times shown next to display-zone cards go
  through `useViewTimezone()`: the page's display zone where a picker exists
  (publish list and calendar call `provideViewTimezone()`), the user zone
  elsewhere.
- **Composer zone** (`useComposerTimezone()`): all selected channels share one
  zone → that zone; mixed zones or no channel → the user zone. The zone label sits
  next to the time input. The composer keeps the UTC instant as its state
  (`scheduledInstant`) and shows it as a wall clock in the composer zone
  (`utcToWallClock()`), so a selection change never moves the instant; it sends a
  UTC instant (the backend contract is unchanged). Wall clocks handed to the
  composer (`initialDate`, edit pre-fill, drafts) are in the user zone, and the
  custom pre-fill is `date.nextFullHour` of the composer zone. With exactly one
  channel the picker offers that channel's posting slots for the picked day,
  disabling those already held by a scheduled post (`taken_slots`, composer
  props only, like `posting_schedule`).
  Calendar clicks pass the clicked instant (a day click is 09:00 of the display
  zone). Approving with a new time uses the post's channel zone.
- **Time format:** `users.time_format` is NOT NULL and only `12h` or `24h`;
  `TimeFormat::DEFAULT` is 12h. There is no language-following state: signup
  stores the browser's hour cycle, else `TimeFormat::forLocale()`. Every
  displayed time goes through `@/date` (`timeToken()`, `formatHourOption()`, …),
  which reads it from `resources/js/preferences.ts`; never format a clock time
  with `LT`, `LLL` or a literal `HH:mm` in a component. Hour selects keep
  `00`–`23` as values and only change the labels.
- **Start of week:** only Sunday and Monday exist. `preferences.ts` applies it to
  every loaded dayjs locale, so `startOf('week')` follows it; the Reka calendars
  default to it; the posting-schedule grid orders its columns with
  `orderedWeekdays()`; `BuildCalendarPageProps` passes
  `WeekStart::firstDay()/lastDay()` to Carbon. The weekly posting goal
  (`CountPostsSentThisWeek`) and the Insights weekly buckets (`PeriodBuckets`)
  follow the **viewing** user's `week_starts_on`, never Monday or the UI language.
- **Signup detection:** email, Google and GitHub signups store the browser
  language (see "UI locale"), the browser zone, the week start (`Intl.Locale`
  week info, else the Sunday-first zone list in
  `resources/js/lib/app/detectPreferences.ts`) and the hour cycle. OAuth sends them as
  query params on the start route and `PreservesSignupPreferences` keeps them in
  the session; `CreateUser` validates each one. Fallbacks: UTC, Monday, the
  language clock.
- **Emails** render every time with `App\Support\Mail\RecipientTime`: the
  recipient's zone, their clock, and the zone name.
- **Channel zone change** on the channel settings page asks for confirmation
  first (Cancel first, no typing); queued posts reflow into the new zone's slots,
  custom-time posts keep their instant.
- **Theme:** the root Blade renders `data-theme` and the `dark` class, and an
  inline script resolves `system` before first paint and follows OS changes.
  Guests always get light.
- **Default posting action:** a queue default (`next`/`top`) only applies when
  every selected channel has posting times; otherwise the composer falls back
  as before. `custom` pre-fills the next full hour of the composer zone.

## PostHog person properties

`App\Jobs\PostHog\SyncUser` writes the user's person properties (two narrower
jobs below add one each), and the distinction between its two buckets is
load-bearing:

- **`$set_once`** — first-touch facts that must never be rewritten: `signed_up_at`
  and the attribution keys (`utm_*`, `gclid`, `fbclid`, …). A later sync must not
  overwrite where a user originally came from.
- **Top level** — current state, overwritten on every sync: `$email`, `$name`, and
  `locale`.

The only other jobs that write person properties are `IdentifyConnectedPlatforms`
(`connected_platforms`) and `TrackLifecycleChange` (`lifecycle_stage`), both
current state at the top level.

`locale` mirrors `users.locale` and is what the PostHog email automations (the
onboarding cadence and friends) read to decide which translation to send, so it
has to reflect the language the user picked *now* — never `$set_once`. Anything
that changes `users.locale` must dispatch `SyncUser`; `ProfileController@updateLanguage`
does, and registration already does via `CreateUser`.

Do not reach for `$browser_language` / `$browser_language_prefix` instead. They
are captured automatically by posthog-js but only as **event** properties on
`$pageview`, so they cannot segment a person or feed an automation — and they
report the browser's language at that pageview, not the language the user chose.

Before adding a person property, check what the project already has with the
PostHog MCP (`read-data-schema` with `{"kind": "entity_properties", "entity":
"person"}`) rather than guessing a name; overwriting an existing property is
silent and retroactive.

## Emails (Maizzle + i18n)

**Every email the app sends is fully translated into all locales,
and every new email must be too.** There is no English-only email left in the
codebase, and adding one is a regression — not a gap to fill in later.

**Every email is built with Maizzle, and every string in it goes through
`__()`.** Both halves are mandatory, with no exceptions for "small",
"transactional", "internal" or "temporary" emails:

- **Maizzle, always.** Email HTML is authored in `maizzle/templates/<slug>.vue`
  (Maizzle 6: Vue components, rendered only at build time) and compiled to `resources/views/mail/<slug>.blade.php` by
  `cd maizzle && npm run build`. Never hand-write a Blade view under
  `resources/views/mail/`, never use Laravel's markdown mailables, and **never
  edit the Blade files** — they are build output and the next build overwrites
  them. A one-off email written outside Maizzle loses the shared layout, header,
  footer and inlined CSS, and silently drops out of the translation workflow.
- **i18n, always.** No user-visible string may be a literal — not in the
  template, not in the Mailable, not in a notification closure. Subject, preview
  text, headings, body copy, button labels and footer chrome all resolve through
  `__()` / `trans_choice()` against `lang/*/mail.php`, in all locales. A
  literal is invisible to `LocalizationParityTest`, so it ships and stays broken.

How that works in practice:

- **Blade in text goes inside `<Raw>`, Blade in an attribute is written plain:**
  `<Raw>{{ __('mail.<slug>.heading') }}</Raw>`, `<Raw>{!! ... !!}</Raw>`,
  `<Raw>@if($channel)</Raw>` … `<Raw>@endif</Raw>`, and `href="{{ $url }}"`. Outside
  `<Raw>`, Vue evaluates `{{ }}` at build time and the text disappears with no error.
  Wrap only the Blade, never the markup around it: Tailwind and the CSS inliner do not
  read what is inside `<Raw>`.
- **Always close it with `</Raw>`**, also with a value: `<Raw :content="title"></Raw>`. A
  self-closing `<Raw :content="title" />` makes Maizzle skip the content up to the next
  `</Raw>`, again with no error. `tests/Unit/Mail/MailTemplateSourceTest.php` checks both
  rules, and that every template has its compiled view.
- **Colors and fonts** are the `@theme` of `maizzle/components/EmailLayout.vue`. Our
  components are named `Email*` where Maizzle has its own (`Button`, `Heading`,
  `Spacer`), so a wrong name never falls back to Maizzle's design.
- **The build empties `resources/views/mail` first**, so nothing but compiled templates
  can live there. It needs Node 22.12 or newer.
- **Copy lives in the template, not in the Mailable.** Body text is
  `<Raw>{{ __('mail.<slug>.<key>') }}</Raw>` inside the template; the Mailable resolves only
  the envelope metadata the layout needs — `subject`, `title`, `previewText` — and
  otherwise passes **data** (`$workspaceName`, `$endpoint`, `$publishedPlatforms`),
  never sentences. Injecting resolved strings as view variables is what the
  disconnected-connections email used to do, and it meant every new sentence had
  to be threaded through PHP while the template gave no hint it was translatable.
- **One `lang/*/mail.php` block per template**, keyed by the slug with dashes as
  underscores (`post-published.vue` => `post_published`). Shared chrome (footer
  tagline, sign-off) lives under `layout`. Keys go in all locales;
  `LocalizationParityTest` fails on drift. Feature lang files must not carry email
  copy — `webhooks.mail.*` moved here for that reason.
- **The recipient's locale is automatic.** `User` implements
  `HasLocalePreference`, so `Mail::to($user)` and `$user->notify(...)` localize on
  their own; never add a `->locale()` call at a send site. Two consequences:
  `Mail::to($user->email)` (a bare string) silently loses it, so always pass the
  model; and the invite is the one exception — the recipient has no account yet,
  so `CreateInvite` explicitly sends in the inviter's locale.
- **`trans_choice` must handle zero.** The last plural segment is `[0,*]`, not
  `[2,*]`: `PostAtRisk` can report a count of 0 when rows disappear between
  dispatch and send, and an unmatched count renders a stray leading space.

New email checklist: add the template, add the `mail.<slug>` block to all
locales, write a Mailable that passes data plus the three metadata strings, send
with `Mail::to($user)`, run the Maizzle build, and cover it with a render test —
`tests/Feature/App/Mail/MailRenderingTest.php` exists because copy moving into the
view turns a forgotten variable into a runtime-only failure.

## Icons (@tabler/icons-vue and @thesvg/vue)

- **Icons and logos are always imported straight from their package into the component that draws them** (owner decision November 2026): `import { IconCheck } from '@tabler/icons-vue'`, `import Canva from '@thesvg/vue/canva'`. Never copy an icon's SVG or path into the code, never save it as a file under `public/`, and never wrap the packages in a helper of our own (`lib/brandLogos.ts` was removed for this). When a list needs a logo per item, a module may map items to the imported components (`lib/mcpClients.ts`).
- This project uses `@tabler/icons-vue` for all icons. NEVER use `lucide-vue-next`.
- Brand logos come from `@thesvg/vue`, one import per logo. A one-color logo that must follow the theme gets `fill-current` (or `[&_path]:fill-current` when its paths carry their own fill) next to a text color class. A canvas, which cannot draw a component, reads the paths from the imported Tabler component (`lib/app/shareCard/icons.ts`), never from a copy.
- **Card brand logos** (owner decision December 2026) are `CardBrandLogo` (`components/CardBrandLogo.vue`), on billing and in the admin: the `@thesvg/vue` logo of Stripe's `card.brand` (`lib/cardBrands.ts`) on a white tile in both themes, since most are one dark color. A brand the package does not have (UnionPay, eftpos, Interac, Cartes Bancaires) gets Tabler's `IconCreditCard`. Never bring back image files for them.
- **Exception — network logos** (owner decision December 2026): each social network's logo is a static SVG in `public/images/accounts/<Platform::network()>.svg`, generated once from `@thesvg/vue` with its tile (background color, inset, white mark, rounded corners) drawn into the file. `PlatformLogo` draws it as an `<img>` (`getPlatformLogo()` in `composables/usePlatformLogo.ts`) and the share card loads the same file onto its canvas. An image keeps the logo's ids and styles to itself: inline, the logos' fixed gradient ids and `<style>` rules clashed across the page. The PNGs next to them stay for the emails. A new network needs its file (`PlatformTest` fails without it).
- **Exception — competitor logos on the Welcome software step** (owner decision October 2026): each tool's symbol is a static SVG in `public/images/competitors/<PreviousSoftware value>.svg`, drawn by `logo()` in `resources/js/lib/welcomeOptions.ts`. Logos and the Tabler icons of "none" and "other" (`icon()`) sit on a white tile, selected or not, so dark logos stay readable in dark mode. A new `PreviousSoftware` brand needs its file (`PreviousSoftwareTest` fails without it).
- All Tabler icons are prefixed with `Icon`, e.g. `IconCheck`, `IconChevronRight`, `IconMail`.
- Import icons from `@tabler/icons-vue`: `import { IconCheck, IconX } from '@tabler/icons-vue'`.
- Browse available icons at https://tabler.io/icons

## Dates

- For date manipulation, always use `@/dayjs` (pre-configured dayjs instance with utc, timezone, relativeTime plugins).
- For formatting dates for display (formatDate, formatDateTime, formatTime, diffForHumans), always use `@/date` which centralizes all formatting logic with proper timezone handling.
- Never use raw `new Date()` for date calculations — use dayjs.
- **Never hard-code a date, in tests or in code** (owner decision November 2026). Derive it from the clock: Carbon (`now()`, `CarbonImmutable`) on the backend and in Pest tests, `@/dayjs` on the frontend. A test that needs a known day computes it (`now('UTC')->addMonthNoOverflow()->startOfMonth()->addDays(14)`) or freezes the clock on a computed one (`$this->travelTo(...)`); a literal like `'2026-09-01'` breaks the day the calendar moves past it. The one exception is the `2037-12-31` far-future sentinel (see "Database engines").
    - Write the year out in a relative date: `"first sunday of november {$year}"`. PHP reads `"first sunday of november next year"` as November 1 on any weekday, which broke the calendar's daylight saving tests on the day the clocks changed (November 2026). The calendar tests share `calendarDragNextDstSunday()` for this.
    - Never assume where a computed day falls: that next week is in this month, that tomorrow is in this year. When a test depends on it, pick a day that guarantees it (the middle of next month is never in this month's grid) and assert it, instead of hoping the run day cooperates.
    - Existing tests with literal dates move to computed ones when touched, not in a sweep.

## Routing (Wayfinder)

- This project uses Laravel Wayfinder for type-safe frontend routing.
- ALWAYS use Wayfinder-generated route helpers in Vue pages (e.g. `register()`, `login()`, `dashboard()`). NEVER hardcode URL strings like `href="/register"`.
- After creating or modifying PHP routes/controllers, run `php artisan wayfinder:generate` to regenerate the TypeScript route helpers.
- Import routes from `@/routes/...` (e.g. `import { store } from '@/routes/login'`).
- On the backend, every URL of the app comes from Laravel's helpers (owner decision October 2026): `route()` / `redirect()->route()` for pages, `Illuminate\Support\Uri` to read or change a query. Never `url('/...')`, `redirect('/...')`, a path or query string built by hand, or `parse_url()` on our own URLs. A page rebuilt from the Referer goes through the route it matches (`RendersPublishPage::previousUrl()`), so it can never point at another host.
- **A route file's area prefix is set once, never on each route** (owner decision November 2026): `/api` through `apiPrefix` in `bootstrap/app.php`, `/admin` through `Route::prefix('admin')` on the group in `routes/admin.php`. Each route writes only its own path (`'/users/{user}/block'`, `'/posts'`) and keeps its full name (`admin.users.block.store`, `api.posts.index`). Never repeat the prefix in a path (`'admin/users'`).

## Pagination

- Always use normal pagination (`->paginate()`). NEVER use cursor pagination (`->cursorPaginate()`).
- All paginated lists must use Inertia's scroll pagination (`Inertia::scroll()` on the backend with `<InfiniteScroll>` on the frontend). NEVER use traditional page-based pagination with page links/buttons.
- **Every `Inertia::scroll()` matches its items by id** (`->matchOn('data.id')`, owner decision December 2026), `tabScrollProps()` included. A page that arrives after the list changed (a row added at the top shifts the offset, a card moved, a log arrived live) then replaces the item already on screen instead of showing it twice. A new scroll list adds it too; a list whose items carry no `id` gets one.
- The page size ALWAYS comes from `config('app.pagination.default')` — never a magic number, and never a `perPage`/`per_page` value supplied by the request or frontend. Action/service list methods must NOT accept a `$perPage` parameter; call `->paginate((int) config('app.pagination.default'))` directly.
    - **Exception — the per-post table on the channel insights page** (owner decision 2026-10-05): it is page-based with numbered pages, 10 posts per page (`ListChannelPublicationPerformance::INSIGHTS_PAGE_SIZE`, through `insightsPage()`), and keeps `?page=` in the URL; a sort, period or filter change goes back to page 1. The API endpoint and the MCP tool for the same list keep the config page size through `handle()`.
    - **Exception — the Performance table on the workspace insights page** (owner decision December 2026): the report sends every channel's row (one per channel with posts in the period, hundreds on a large workspace), and the table shows 10 per page with the same numbered pages as the channel's per-post table (`TablePagination`), through `SortableTable`'s `page-size`. Paging is in the browser, since the rows come from one in-memory report and the sort covers every row; a sort or a different set of channels goes back to page 1 (a poll that brings the same channels keeps the page), and the page is not kept in the URL.
    - **Exception — the Followers and Posts bar charts on the workspace insights page** (owner decision December 2026): they draw the 20 channels with the largest number first, and "Show N more channels" adds 20 (`SocialAccountMetricBarChart`). Like the Performance table, it is in the browser over the same report; a different set of channels goes back to 20.
    - **Exception — the channel list in the sidebar** (owner decision December 2026): `NavChannels` draws 25 channels and 25 more as the list scrolls (`useInfiniteScroll`), opening far enough to show the channel of the current page. Every page shares the full `channels` prop (the composer, the command palette and the filters need it), so only the drawing is paged; reordering keeps the full order.
    - **Exception — the ideas board columns** (owner decision 2026-10-06): each stage column (and Unassigned) is its own scroll prop, `columns.<stage id|unassigned>`, with its own page name, and loads 10 ideas per page (`ListIdeas::BOARD_PAGE_SIZE`) as the column scrolls. A label filter change resets every column to page 1. Column counts come from the database (`stages.*.ideas_count`, `unassigned_count`), never from the loaded cards. The web board moves a card with `after_idea_id` (`MoveIdea::after()`), since a partly loaded column cannot send the full order; the API and MCP keep the full `idea_ids` contract. The gallery keeps the config page size.
    - **Exception — the "What's New" modal** (owner decision 2026-10-14): it loads 5 entries per page, enough to fill the modal (capped at 640px) and the next one loads only when the user scrolls (`ListChangelogEntries::PAGE_SIZE`) under the page name `changelog_page`, as the shared optional scroll prop `changelogEntries` (built with the `changelog` card prop by `BuildChangelogProps`, which `HandleInertiaRequests` only spreads), requested by a partial reload when the modal opens.
    - **Exception — the notes thread on the publish page** (owner decision 2026-11-12): `BuildPostNotesProps` sends `Inertia::scroll()` over `ListPostNotes::thread()`, a `cursorPaginate()` (cursor name `notes_cursor`, config page size, newest first with the id as tiebreaker) with `meta.total` added. Notes are created and deleted while a thread is open (by the user and, live, by teammates), and an offset page would then skip or repeat a note. The API and MCP note lists keep `paginate()` and their `page` / `meta.total` contract.
    - **This includes the public REST API** (`app/Http/Controllers/Api`). It used to pin its own page size of 15 as a stable contract; that exception is gone, so a list endpoint reads the same config as everything else. Changing `app.pagination.default` therefore changes the API's page size too — deliberate, and the reason a list response always carries `meta.per_page` for clients to read rather than assume.

## Changelog ("What's New")

The in-app announcements: a card at the bottom of the sidebar announcing the newest
entry, and a "What's New" modal (Help menu) listing every published entry.

- **Each entry is one folder in the repo**, `resources/changelog/<YYYY-MM-DD>-<slug>/` with
  `entry.md` (front matter `title`, `date`, optional `tags` from `App\Enums\Changelog\Tag`: `new`, `improved`, `fixed`, `beta`, shown above the title with a fixed color each in `ChangelogTagBadge.vue`)
  and `cover.png` (16:9, rendered at 2400×1350). Covers come from four numbered templates in `.claude/release-assets/changelog-covers/`, rendered by its `render.mjs`: 1 settings panel (a composer-like panel with the network's badge on a tint with corner dots, white surfaces with a 2.5px ink border), 2 integration (a tile grid with the TryPost mark, a plus and the service's official logo from `logos/`), 3 announcement (the same grid with 🎁 📣 🎉) and 4 post and reply (a network post drawn like our preview, with a second card stacked over it for what TryPost adds: a first comment, a reply). An entry only swaps the content; the style only, never another product's sample content, never screenshots or headlines. The folder holds a `.gitkeep` so it exists with no entries.
  There is no admin panel. Write them with the `/changelog` command.
- **Covers are Vite assets** (owner decision 2026-10-14): `vite.config.ts` lists
  `resources/changelog/**/*.png` in the plugin's `assets`, so the build versions them, and
  `ChangelogEntry::coverUrl()` reads `Vite::asset()`. A cover missing from the build gives a null
  `cover_url` (not reported) and the UI keeps the empty muted frame; factories hit this, production
  does not because the build and the sync run from the same commit. Never upload covers to a disk
  or put them in `public/`.
- **`php artisan changelog:sync` runs on every deploy** (after `migrate`). Each folder is validated against
  `App\Http\Requests\App\Changelog\SyncChangelogEntryRequest` (rules and messages live there, like
  every other request); `SyncChangelogEntries` reads the files, validates and writes. DTOs never validate. It upserts
  `changelog_entries` by slug, deletes rows whose folder is gone, and fails loud without writing
  anything when the folder itself is missing (never "no entries, delete everything") or one folder is invalid (its name must be `<YYYY-MM-DD>-<slug>` and its `date` that same day, which also catches an impossible unquoted date YAML would roll over) (missing `entry.md` or `cover.png`, or a cover that is not
  16:9). Never edit the rows by hand, and never rename a synced folder (its views are keyed to
  the row).
- **The entries and the modal are English only** (owner decision 2026-10-14): the entries, the
  tag labels (`Tag::label()`), the modal title, its empty state, the "Do you like it?" block (its
  `Like` / `Dislike` labels and its error toast), the card's "Read more" and the entry's "All updates" button are hard-coded English,
  never lang keys. The exception is the Help menu item, which is part
  of the app menu and is translated (`sidebar.support.changelog`, all locales). The close
  button's `aria-label` reuses `common.close`. An open entry's header drops the "What's New"
  title for an "← All updates" button (English, like the rest) and the X; the dialog's title
  for screen readers is then the entry's title (`sr-only`).
- **"Viewed" means the user opened the entry's detail**, never that it was shown in the
  card or the list. `changelog_entry_views` holds one row per user and entry, and
  `ChangelogEntryViewObserver` queues `TrackChangelogEntryEvent` (`posthog` queue) when the row
  is created, so `changelog.entry_viewed` goes to PostHog on the first open only.
- **"Do you like it?"** sits at the end of an entry's detail with 👍 / 👎
  (`App\Enums\Changelog\Reaction`: `like`, `dislike`), shown as emoji that grow on hover; once
  one is picked, the other turns grayscale. The answer is the `reaction` column on the
  user's view row (owner decision 2026-10-14: no separate reactions table); clicking the chosen
  one again clears it. `ReactToChangelogEntry` (`PUT app.changelog.reaction.update`) records the
  view if needed and stores the reaction; the observer queues `TrackChangelogEntryEvent` with
  `changelog.entry_reacted` on every change, carrying the reaction picked (null when cleared). Counts are never shown in the app.
- **PostHog events go through queued jobs**, like the rest of the app: actions never call
  `PostHogService::capture()`; the observer dispatches `app/Jobs/PostHog` jobs on the `posthog` queue.
- **The sidebar card announces one entry only** (owner decision 2026-10-14): the newest
  one dated since the user's signup day (`ChangelogEntry::scopeAnnouncedTo`), and only
  while the user has not opened it (`ShowChangelogCard::execute`). Opening it hides
  the card; older unopened entries never take its place. A new user never gets the backlog.
  The card is cached per user for 10 minutes (`ShowChangelogCard::cached()`), so a page change
  does not query it. The cache holds the entry's raw attributes, never the model:
  `cache.serializable_classes` is off, so a cached object comes back as `__PHP_Incomplete_Class`.
  The action owns its keys (private, like `ListPinterestBoards`). `RecordChangelogEntryView`
  clears one user's card when it creates a view, and a sync that changed anything bumps the cards'
  version (`ShowChangelogCard::forgetAll()`), so a new, removed or re-dated entry shows at once.
- **The modal closes when the page changes** (`useChangelogDialog` closes on every Inertia
  `navigate`, which fires for pushed visits and browser Back/Forward); its own requests (list load,
  scroll pages, card reload) are same-URL visits Inertia replaces without `navigate`, so they leave
  it open. Layouts are not persistent, so keeping it open across pages would remount it
  with stale state.
- **The modal list shows every published entry** (`scopePublished`, dated today or earlier),
  including those from before the user signed up, with a dot on the ones not opened yet. A
  future date schedules an entry for both.
- On by default (`CHANGELOG_ENABLED`, `trypost.changelog.enabled`), self-hosted included: the
  Docker entrypoint runs `changelog:sync` after `migrate`. Turning it off means no shared data, no
  card, no menu item, and the view and reaction routes 404.

## Empty states on list pages

A list page answers two different questions, and each needs its own data:

- **Is there anything at all?** The controller sends `hasData`, read from the database without the search or filters (`$workspace->labels()->exists()`). `false` shows the first-use empty state: illustration and create button only, with no header or search (`SettingsLayout :centered`).
- **Did this search or page return anything?** The paginated list decides it. Empty while `hasData` is `true` means no results: header and search stay, and the empty state shows the same illustration without the create button.

Never derive the first-use state from the list or from the search box. A paginator's `total()` counts the filtered query, the scroll metadata carries no total at all, and the search input changes before the reload arrives, so any of them flashes or shows the wrong state while a search is active. `labels/Index.vue` is the reference.

## Form Validation

- NEVER use HTML5 validation attributes (`required`, `minlength`, `pattern`, etc.) on form inputs. Always rely solely on backend validation.

## Backend Validation

- Validation rules always live in a dedicated `Illuminate\Foundation\Http\FormRequest` subclass under `app/Http/Requests/App/<Group>/`. Controller actions must type-hint the FormRequest as the parameter — NEVER call `$request->validate([...])` inline in the controller.
- Naming: `<Verb><Resource>Request.php` (e.g. `StorePostRequest`, `UpdatePostRequest`, `LinkPreviewRequest`).
- **Requests are independent.** Every FormRequest (web under `App/`, API under `Api/`) and every MCP tool declares its own rules inline. Do not create a shared rules helper (e.g. `ChannelRequestRules::reorderQueue()`) for requests or tools to call, and do not make one request delegate its rules to another. Web, API and MCP agreeing is proven by the parity tests in `tests/Feature/App/Parity`, not by sharing a rules class. Domain rules that already exist as their own concept (`PostPlatformMetaRules`, `PostMediaRules`, `PostStatusRules`, `App\Rules\*` rule objects) stay shared.
    - The classes under `app/Support/Requests/**` predate this rule and will be refactored away; do not add to them or copy their pattern.

## Controllers: one per resource, mirrored on web and API

A controller serves **one resource**. Network-specific endpoints never pile up in a generic controller: in October 2026 `Api\SocialAccountController` had grown to hold Pinterest boards, Discord channels, TikTok creator info, Instagram audio, the posting schedule and the queue slots, and was split (owner decision). Do not let it happen again.

- **One controller per resource**, with resourceful method names (`index`, `show`, `store`, `update`, `destroy`, plus a few named verbs where REST has none, e.g. `generate`, `copy`, `reorder`, `moveToSlot`). A new network feature gets its own controller; it is never added as `pinterestBoards()` / `instagramAudio()` methods on `SocialAccountController` or any other controller.
- **The web and the API mirror each other.** The same resource has the same controller name on both sides: `App\InstagramAudioController` ↔ `Api\InstagramAudioController`, `App\PinterestBoardController` ↔ `Api\PinterestBoardController`, `App\DiscordController` ↔ `Api\DiscordController`, `App\ChannelPostingScheduleController` ↔ `Api\ChannelPostingScheduleController`. When one side gains an endpoint, the other side's endpoint for the same resource goes in the controller with the same name.
- **Channel features belong to their channel controller**: posting schedule reads and writes in `ChannelPostingScheduleController`, queue slots and ordering in `ChannelQueueController`, insights in `ChannelInsightsController`. `Api\SocialAccountController` only lists the connected accounts.
- **MCP has no controllers**: one tool class per action (`app/Mcp/Tools/<Area>/<Verb><Resource>Tool.php`), never one tool that switches on the network.
- Moving an endpoint between controllers keeps its URL and route name, so API clients see no change; the parity tests in `tests/Feature/App/Parity` must pass unchanged.

## The current workspace is guaranteed by middleware

Every app route that works on the current workspace sits behind `EnsureHasWorkspace` (`routes/app.php`), which redirects a user without one to `app.workspaces.create` before the controller runs (owner decision November 2026). A controller reads `$request->user()->currentWorkspace` and uses it; it never checks it again.

- Never write `if (! $workspace) { return redirect()->route('app.workspaces.create'); }`, `abort_unless($workspace, ...)` or any other "no workspace" guard in a controller, a FormRequest or an action reached from those routes. The guard was copied into 27 controller actions and never ran; all of it was removed.
- A new route that needs the current workspace goes inside the `EnsureHasWorkspace` group, never outside it with its own check. Its return type does not carry `|RedirectResponse` for that redirect.
- A route that must work without a workspace (creating the first one, Welcome) stays outside the group and handles that case itself.
- The redirect is covered once, for the middleware, by the tests that hit an app page without a workspace; a controller test does not repeat it.

## MCP tools list in one page

`tools/list` returns every tool in a single response (owner decision October 2026): some MCP clients do not follow `nextCursor` and silently see only the first page. `TryPostServer` sets both `defaultPaginationLength` and `maxPaginationLength` to 200; laravel/mcp uses the smaller of the two, so raising only the default does nothing (the package's max is 50). The same page size applies to `resources/list`, `resources/templates/list` and `prompts/list`. Raise both before the server reaches 200 tools. A client may still ask for a smaller page (`per_page`, a laravel/mcp extension; the MCP spec only defines `cursor`) and follow `nextCursor`; a bigger request is capped at 200. `tests/Feature/App/Mcp/ToolListPaginationTest.php` calls the real endpoint and fails when the list is split.

## MCP sign-in inside ChatGPT

ChatGPT offers sign-in inside the conversation when a user who never connected (or whose token expired) asks for something (owner decision October 2026). Every other MCP client, Claude included, keeps the plain flow: a 401 on any request without a token, so it signs in when it connects. Claude stays there on purpose: it shows "Connect to Claude" on the connector page, and its own Connect card already appears in the chat when a token expires, because a tool call gets a 401. Giving Claude the anonymous discovery below would stop it from asking to sign in when the connector is added.

- **Recognising ChatGPT** goes through `App\Support\Mcp\ChatGptMcpClient::matches()`, by the egress ranges OpenAI publishes, the identification OpenAI documents: `chatgpt-connectors.json` (`trypost.mcp_chatgpt_ip_ranges_url`), read by `ListChatGptEgressRanges` on the first request that needs it and cached for an hour (a failed read for a minute); only valid IPv4 ranges of /8 or narrower are kept. Never by user agent: it is undocumented, and a local client sending the same one would lose its sign-in on connect. The IP is a hint, not a security boundary: a client that could fake it would only read the public tool list.
- **Without a token, ChatGPT may only connect and list tools** (`initialize`, `notifications/initialized`, `ping`, `tools/list`), through `AuthenticateMcp` and `LoadMcpWorkspace` (the MCP route's own workspace middleware: it lets that discovery through and hands every other request to the shared `LoadWorkspaceFromToken` with `mcp`, which the MCP change leaves untouched). A tool call always needs a token, so no tool ever runs without a user. A request that carries a token, valid or not, is always authenticated; Passport blanks the `Authorization` header when it refuses a token, so `AuthenticateMcp` records `ChatGptMcpClient::TOKEN_SENT` before it runs.
- **A refused tool call from ChatGPT** gets `ChallengeChatGptToolCalls`'s 200 tool result with `isError` and `_meta["mcp/www_authenticate"]`: ChatGPT never shows its sign-in prompt for a 401. 402 and 403 are unchanged.
- **Every tool declares `securitySchemes`** (`oauth2`, `mcp:use`) through `ListToolsWithSecuritySchemes`; ChatGPT offers sign-in only for tools that declare it, other clients ignore it.
- `tests/Feature/App/Mcp/ChatGptSignInTest.php` covers ChatGPT, Claude and other clients with no token, an invalid token and a valid one, and the cached ranges; every guard there fails its test when removed.

## MCP OAuth rate limit

All of `Mcp::oauthRoutes()` sits in one `throttle:mcp-oauth` group in `routes/ai.php`, and the `mcp-oauth` limiter (`AppServiceProvider`) limits only what can be abused: `POST /oauth/register` (public dynamic client registration, which writes an `oauth_clients` row), 30 a minute per IP. It never limits ChatGPT and Claude (the egress ranges OpenAI and Anthropic publish: `chatgpt-connectors.json` through `ListChatGptEgressRanges`, and `trypost.mcp_claude_ip_ranges`): each registers for all of its users from a few shared addresses, so a per-IP limit would hold every user to one budget (owner decision October 2026: we trust their ranges).

- The `/.well-known/oauth-protected-resource*` and `/.well-known/oauth-authorization-server*` GETs (and HEADs, `isMethodCacheable()`) are public static JSON and are never limited. Clients fetch them before every connection, even with a stored token (Codex desktop does it for each thread, from the user's own IP), and a 429 there makes the client drop the server, so its tools never appear.
- The exemption reads `$request->ip()`, so it holds as long as only real proxies are trusted (see "Trusted proxies").
- `tests/Feature/App/Mcp/OAuthRegistrationTest.php` covers the limit, the exemption and the metadata.

## Trusted proxies (`config/trustedproxy.php`)

The client IP (`$request->ip()`, used by every per-IP rate limit and by the ChatGPT/Claude ranges) is only as good as the proxies Laravel trusts. There is one setting, `trustedproxy.proxies`, the key Laravel's `TrustProxies` reads; `bootstrap/app.php` does not call `trustProxies()` (owner decision October 2026).

- It defaults to the ranges Cloudflare publishes (https://www.cloudflare.com/ips-v4 and https://www.cloudflare.com/ips-v6), written in the config file. TryPost Cloud runs on one machine behind Cloudflare, so the IP is the one Cloudflare appended and a client cannot fake it. When Cloudflare changes its lists (rarely), update the config.
- Another install sets `TRUSTED_PROXIES` to its proxy's IPs or ranges (comma-separated), or `*` to trust whichever proxy the request comes from (Laravel trusts only the calling address, `REMOTE_ADDR`, since 13.45: before, `*` trusted every address in `X-Forwarded-For`, so a client could fake its IP). Never `trustProxies(at: '*')` in code: that was the bug.
- `tests/Feature/App/TrustedProxiesTest.php` covers Cloudflare (IPv4 and IPv6), a direct request, a listed proxy and `*`.

## MCP tool annotations

**Every MCP tool declares all three annotations explicitly, `false` included** (owner decision October 2026): `#[IsReadOnly(bool)]`, `#[IsDestructive(bool)]` and `#[IsOpenWorld(bool)]`, above its `#[Description]`. The OpenAI plugin directory refuses ("Not live") any tool without three explicit booleans, and the Claude directory requires `readOnlyHint` or `destructiveHint`. Annotations only describe the tool to the AI client (when to ask the user for confirmation); they never change what it does and are not rate limits.

- **readOnly**: `true` only when the tool reads or computes. Warming a cache or refreshing a token during a read still counts as read-only.
- **destructive**: `true` when the tool changes or removes existing data or sends something irreversible (updates, deletes, reorders, replacing a schedule, publishing, approving or rejecting, emails, webhook replays). `false` for purely additive writes. A read-only tool is never destructive.
- **openWorld**: `true` when the tool can publish to public networks, fetch arbitrary URLs, call or set arbitrary external endpoints, or read a public catalog. `false` inside the private workspace, including network APIs that only read the connected account's own data.
- A new tool goes into `mcpExpectedToolAnnotations()` in `tests/Feature/App/Mcp/ToolAnnotationsTest.php`; the test fails when a registered tool is missing from that list or has a different value. Borderline cases already decided are listed in `.ai/rules/tools.md`; follow them instead of deciding again.

## Database engines (PostgreSQL + MySQL)

TryPost runs on **both PostgreSQL and MySQL**. Cloud runs PostgreSQL; a self-hosted install may pick either. Every query, migration, and test must work on both — the suite is expected to be green on each.

- **What the app supports is the intersection of the two engines, never the superset of one.** When they differ, take the narrower behaviour — a feature that only holds on PostgreSQL is a feature TryPost does not have.
- Never use an engine-specific operator or function. Search uses `whereLike()` (Laravel handles the case-insensitive form per driver), never `ilike` or a raw `LOWER(...)` comparison.
- Traps that only surface on MySQL:
    - **JSON object key order is not preserved.** MySQL reorders object keys on storage (by length, then lexicographically); PostgreSQL keeps insertion order. Assert JSON read back from the database with `toEqual` (recursive, order-independent), never `toBe`/`assertSame`. Array *element* order is preserved on both.
    - **`$table->timestamp()` tops out at 2038-01-19.** PostgreSQL has no such limit, so 2038-01-19 is the app's ceiling: nothing written to a `timestamp()` column may go past it — scheduled posts, expiry sentinels and test fixtures alike. `2037-12-31` reads as "far future" and works on both. Do not widen a column to escape the limit without a deliberate decision; it changes what self-hosted MySQL installs can store.
    - **Raw query-builder reads carry no Eloquent cast**, so the driver's native shape leaks through: `DB::table(...)->value('some_bool')` is `true` on PostgreSQL and `1` on MySQL. Read through the model, or use `assertDatabaseHas`.
    - **Identifier quoting differs** — PostgreSQL emits `"posts"`, MySQL emits backticks. Never match logged SQL (`DB::listen`) against a quoted identifier.
    - **MySQL refuses to drop the only index backing a foreign key** (SQLSTATE `1553`). A migration `down()` that drops a unique whose leftmost prefix is an FK column must create a standalone index for that column first.
    - **DDL implicitly commits**, which defeats `RefreshDatabase`'s rollback: schema changes made inside a test leak into the tests that follow. Keep them idempotent.

## One destination per post (`posts` carries its channel)

A post has at most one channel, stored on the post row: `social_account_id`,
`platform`, `content_type`, `meta`, the channel snapshot (`platform_name`,
`platform_username`, `platform_avatar`) and the publication result
(`publish_status`, `platform_post_id`, `platform_url`, `error_message`,
`error_context`, `thread_reply_ids`, `submitted_at`, `last_reconciled_at`,
`retry_at`, `connection_warning_sent_at`). The `post_platforms` table was merged
into `posts` in October 2026 (owner decision); never reintroduce a targets table,
an `enabled` flag or posts with several channels. Posts created together share
`post_group_id`.

- **Two status columns.** `posts.status` is the lifecycle (draft,
  pending_approval, scheduled, publishing, published, failed). `posts.publish_status`
  (`App\Enums\Post\PublishStatus`) is the network side (pending, publishing,
  retrying, pending_review, published, failed, rejected, deleted). Publishers write
  `publish_status` through the `markPublication*()` methods; only
  `FinalizePostPublication` moves `status` to published or failed. There is no
  `partially_published`.
- **Deleted on the network.** `publish_status = deleted` means the network
  deleted a post it published; `status` stays published. Only a deletion the
  collector confirms moves the post
  (`AnalyticsCollectionException::deletedOnNetwork()`), always from the metrics
  read it already makes. Where the network's "does not exist" answer could also
  mean lost access, an account-level read (the list its discovery reads) must
  still work (`readUnlessDeleted()`, `readsMissing()` and `stillReads()` on
  `AbstractPublicationMetricsCollector`; a read that fails only for now is
  rethrown so the job retries):
    - YouTube: its own `videos.list` read no longer returns the video.
    - Facebook, Instagram, Threads (`AbstractMetaPublicationMetricsCollector`):
      code 100 / subcode 33 for the post, and the posts edge still reads; a
      story is never checked (it expires). A Facebook Page post is checked on
      its insights edge (`readPost()`): Graph answers its own node with #10,
      which also means a missing permission.
    - X: the documented `resource-not-found` problem naming the post, in the
      `errors` of the lookup's 200 (single and batch alike, checked against a
      real deleted post); no extra request (X bills each one).
    - Bluesky: `getPosts` leaves it out, its repository answers
      `RecordNotFound`, and `listRecords` still reads.
    - Mastodon: 404 or 410 on an owner read only (without `read`, 404 also
      means private), and the account's statuses still read.
    - Pinterest: 404 or 410 on the Pin analytics and on the Pin, and the Pins
      list still reads.

  Any other 404 or 410 only marks the analytics publication. TikTok cannot tell
  deleted from private; LinkedIn, Google Business, Telegram and Discord have no
  read after publishing (#481).
  `CollectPublicationMetrics` marks the post (`markPublicationDeleted()`) under
  the publication's row lock, unless a sync saw the post since the second the
  read started (`last_seen_at` at or after it; a sync earlier in that second
  only delays the deletion to the next read);
  a sync that sees it again restores it (`markPublicationRestored()`, which
  does not rerun the "just published" side effects) and queues a fresh metrics
  read so a stale discovery page cannot leave it published until the next day.
  Marking it deleted sends `post.deleted_on_network`, and restoring it sends
  `post.restored`, never for a post imported from the network, which sends no
  webhook at all (`ImportExternalPosts`); both also broadcast
  `post.platform.status.updated` so an open schedule reloads, imported or not. `Post::isDeletedOnNetwork()` is the rule:
  `PostStatusRules::blocksDeletion()` lets such a post be deleted in TryPost, it
  finalizes as published, and it still counts as published for the posting
  goal, the lifecycle and PostHog (`PublishStatus::wentOut()`,
  `Post::scopeWentOut()`), while live-only reads (Instagram grid, analytics
  sync, the importer's matching, TikTok video ids) keep
  `scopePublicationPublished()`.   On the post cards, the calendar chip and the details
  dialog, `isDeletedOnNetwork()` and `postPermalink()`
  (`lib/app/postNetwork.ts`) decide the badge and the link, and
  `postDisplayStatus()` (`usePostStatus.ts`, shown by `PostStatusBadge`) the status shown; the repurpose
  activity list labels `publish_status` directly. Insights keep the historical
  numbers and drop the network link (`PublicationAvailability::visiblePermalink()`).
- **Publication writes have their own clock.** `writePublication()` (and every
  `markPublication*()`) sets `publication_updated_at` and leaves `updated_at`
  alone, so a publish attempt never moves the post's `updated_at` (API, webhooks)
  and a label or note never moves the publication clock. System writes by query
  (`toBase()->update`) follow the same rule.
- **A draft may have no channel.** Drafts written before every post had one
  channel keep `platform` null. They stay editable as drafts and become channel
  posts only through `RecoverEmptyDraft`; scheduling or publishing one fails with
  `posts.errors.choose_channel`. `platform`/`content_type` therefore stay nullable.
  `Post::hasDestination()` (platform set) and `Post::hasChannel()` (account still
  there) are the two checks.
- **Not fillable on purpose:** `social_account_id`, `platform_post_id`,
  `publish_status`, `scheduled_before_media_checks` — set them
  with `forceCreate`/`forceFill` in `CreateChannelPost`, `ImportExternalPosts` and
  the publication methods only.
- **Public contract:** API, MCP and webhook payloads carry the channel fields at
  the top of the post (no `platforms[]`); inputs take top-level
  `social_account_id` / `content_type` / `meta`, and validation errors are keyed
  `meta.*` (`destinations.{i}.meta.*` in batches).

## Per-Platform Post Meta (`posts.meta`)

- All `meta` validation (the parent array rule AND every per-platform sub-key: TikTok `privacy_level`/flags, Pinterest `board_id`, Discord `channel_id`/`mentions`/`embeds`, etc.) lives in ONE place: `App\Support\PostPlatformMetaRules`.
    - Every post create/update entry point — web (`App\Http\Requests\App\Post\UpdatePostRequest`), public API (`App\Http\Requests\Api\Post\{Store,Update}PostRequest`), and MCP (`App\Mcp\Tools\Post\{Create,Update}PostTool`) — spreads `...PostPlatformMetaRules::rules()`. NEVER add a per-platform meta rule inline to a single request/tool.
    - Why: `FormRequest::validated()` (and MCP `$request->validate()`) STRIPS any key without a rule. A meta field defined in only one entry point is silently dropped everywhere else — which is exactly how Discord/Pinterest/TikTok meta was lost via API/MCP before this was centralized.
- Required-on-publish (meta a platform needs to publish, e.g. Discord `channel_id`) also lives there: `addRequiredOnPublishErrors()` for request-driven flows (web/API update `withValidator`), `assertStoredMetaPublishable()` for flows that publish stored state without resubmitting it (Publish now on the web, approving, MCP `PublishPostTool`), reached through `PostStatusRules::assertStoredPostPublishable()`, which checks the whole stored post. Add new required-meta rules to `requiredMetaViolation()`, not inline.
- When adding a new platform's meta field, add it (and any publish requirement) to `PostPlatformMetaRules` ONLY, and cover it in `tests/Feature/App/Api/PostApiPlatformMetaTest.php` + `tests/Feature/App/Mcp/PostPlatformMetaToolTest.php`.
- `PostPlatformMetaRules::formatErrors()` holds meta no post may store, even as a draft (a YouTube title with `<` or `>`). Every create and update path (web, API, MCP, repurpose) goes through `App\Support\PostCompositionValidator`, which runs it and, once the post is scheduled or published, the content limits below.
- **What a post stores in `meta` goes through `App\Support\PostMeta::forChannel($account, $meta, $stored)`, on create (`CreateChannelPost`) and on update (`UpdatePost`, passing the post's current meta as `$stored`).** It normalizes the meta, keeps the system keys the post already had (`PostPlatformMetaRules::SYSTEM_KEYS`, today Telegram `reactions`) and has one `match` arm per network that derives something. Never write `posts.meta` from a request without it, and never add a second helper next to it.
- **A derived value is never taken from the request.** Only the id comes in; the server resolves what it names. The Discord `channel_name` has no validation rule: `PostMeta` drops any sent value and reads the name of `channel_id` from the guild's channel list in the cache (`DiscordClient::cachedChannels()`, warmed by the composer, the API, MCP and publishing). Without a cached list the post stores no name; that is accepted (owner decision October 2026). The composer may keep the name in its local meta for the live preview; the server ignores it.
- **Saving never calls a network.** `PostMeta` runs inside the post's transaction and the channel queue lock, so a lookup there reads a cache only, never HTTP. A save never fails over a display name.

## Content limits

- **Per account, not per platform.** Read the cap through `SocialAccount::maxContentLength()`. It is the platform's `Platform::maxContentLength()`, except an X account with long posts (`hasXLongPosts()`: a `Basic`, `Premium` or `PremiumPlus` subscription, or `verified_type=business`), which gets 25000. A post type may cap it lower: `ContentType::maxContentLengthFor($account, $platform, $type)` is the one cap save, publish, the preview and the writing assistant read (an X poll's question stays at 280, and so does a reply poll's through `ThreadReplies`). The tier lives in the account meta and is written by `SyncXSubscription`, called from `ConnectionVerifier` on connect and on the daily `social:check-connections`.
- `Post::CONTENT_MAX_LENGTH` (25000 characters of plain text) is the ceiling of any post, enforced by `PostContentFitsMaxLength`.
- `Platform::reservedLength()` counts what the network adds to the text: the Mastodon content warning (trimmed like `Str::trim`) counts toward the 500.
- `Platform::maxHashtags()` is 5 on Instagram (both platforms). It is a **save-time** rule (web, API, MCP), never a publish-time failure: a post stored with more still publishes. Repurpose captions are trimmed to the first 5 by `CaptionAdapter` through `Hashtags::keepFirst()`. Hashtags are counted by `App\Support\Hashtags`, mirrored by `resources/js/lib/app/hashtags.ts` and kept identical by `HashtagParityTest`.
- A captionless content type (`ContentType::isCaptionless()`: Instagram and Facebook Stories, mirrored by `CAPTIONLESS_CONTENT_TYPES`) sends no text, so it is measured for neither length nor hashtags, at save, at publish or in the composer.
- `App\Rules\ContentFitsPlatformLimits` (save) and `HasSocialHttpClient::validateContentLength()` (publish) measure the same thing; keep them in step. Every counter counts code points (`mb_strlen`; `characterCount()` in `resources/js/lib/app/characters.ts`), so an emoji is one.

## Thread replies

- Bluesky, Mastodon, X, Threads, LinkedIn and Instagram (`App\Support\ThreadReplies`), in `meta.thread_replies`: up to 24 replies, one on LinkedIn and Instagram (`ThreadReplies::maxReplies()`, mirrored by `threadMaxReplies()`; see "LinkedIn comment" and "Instagram first comment"). Each reply is measured against the **account's** limit (`SocialAccount::maxContentLength()`), so an X account with long posts gets 25000 per reply; pass the account to `ThreadReplies::violation()` / `PostPlatformMetaRules::requiredMetaViolation()` whenever it is known.
- How many replies a network takes is its `replies.max` setting in `config/trypost.php` (`trypost.platforms.<network>.replies`, owner decision November 2026); a network without it takes none. Post types that take no replies on such a network are its `replies.standalone_types` (type → lang key), mirrored by `STANDALONE_CONTENT_TYPES`; `ThreadReplies::violation()` refuses them, and the composer offers no "Start thread" on them and shows `ThreadUnavailableWarning.vue` when a thread switches to one. A scope a network asks for replies is a channel permission (see "Channel permissions"). Threads (its ghost post, `threads_manage_replies`) and Instagram (its story, the comments scopes) set both.
- Each reply is `{text, media}`, plus `poll` on an X or Mastodon reply that is a poll (see "Polls (X, Mastodon, Threads)") (a stored plain string is a text-only reply; `ThreadReplies::fromMeta()` normalizes both, `PostPlatformMetaRules::normalize()` stores objects). Its media belongs to that reply only, never to the root: it publishes as `ThreadReplies::replyContentType()` (X → `XPost`, Bluesky → `BlueskyPost`, Mastodon → `MastodonPost`, LinkedIn profile and page → `LinkedInComment`, Instagram (both logins) → `InstagramComment`), so it follows that type's media rules (`ThreadReplies::mediaErrors()`, at save and at publish), and a reply needs text or media. The frontend mirror is `THREAD_REPLY_CONTENT_TYPES`. Adding a network means one entry in each map plus a reply callback in its publisher.
- Reply media rows are owned by the post like its root media. `SyncOwnedMedia` resolves them from the post's stored `meta.thread_replies` and writes the canonical items back, so write the target's meta **before** calling it; it never deletes a row a reply still uses. Every segment's checkpoint hash covers its media ids.
- In the composer each post of a thread shows its own media under it; the toolbar, paste, drop and the toolbar upload button add to the active post.
- X replies go through `POST /2/tweets` with `reply.in_reply_to_tweet_id` on the previous segment. X restricts API replies (February 2026) to posts whose author summoned the replier; replying to your own post is the case that stays allowed. Each reply is billed as a post.
- Each segment already live is checkpointed in `posts.error_context.thread_progress` (`App\Support\Social\ThreadProgress`), so a retry resumes instead of re-posting, and a resume keeps the root hash. A retry (`RetryFailedPost`, from the admin or `posts:retry`) keeps the live segments.
- `posts.thread_reply_ids` lists the reply ids so `ImportExternalPosts` does not import TryPost's own replies as new posts.

## Channel permissions (one map of what each network needs)

What TryPost does on a channel and the scopes it needs for it live in one map (owner decision November 2026), read by connect, publishing, analytics, the composer, the channel pages, the API and MCP. An account connected before TryPost asked for a scope is told to reconnect instead of failing silently or at publish time.

- **The map:** each network's `permissions` setting in `config/trypost.php` (`trypost.platforms.<network>.permissions.<feature>`): `scopes`, a list of requirements (a scope, or a list of alternatives like `YouTubeScopes::READ`), and optionally its own `message` / `member_message` lang keys. The features are `App\Enums\SocialAccount\GatedFeature`: `publish`, `thread_replies`, `followers`, `post_insights`, `post_insights_extended` (the soft reads: Facebook `read_insights`, YouTube Analytics), `post_history`, `private_post_read` (authenticated reads of Mastodon statuses) and `facebook_reel_cover` (a Facebook Reel whose video has a cover image, set after publishing through `/{video-id}/thumbnails`; the gate reads the post's media, like `thread_replies` reads its meta). Never write a scope literal in a controller, job or collector; read it through `App\Support\ChannelPermissions`.
- **Who reads it:** the connect refusal (`SocialController::refusalForMissingPublishScopes`, through `ChannelPermissions::missingFrom()`, where an empty grant lacks everything) and `PublishToSocialPlatform::failForMissingScopes` read `publish`; every analytics collector reads its feature (`AnalyticsCollectionException::unlessPermitted()`, or `ChannelPermissions::permits()` for the history pages and the optional reads); `ChannelPermissions::featureBlockingPost($account, $meta, $type, $media)` finds the first feature that `GatedFeature::isRequiredToPublish()` says the post needs and whose scope the channel lacks. `PostCompositionValidator` places the refusal on `GatedFeature::postValidationField()` and chooses the message using the actor’s workspace permission. Publishers use the channel’s reconnect message. An unknown stored grant (null or `[]`) lacks nothing for these checks (`validateContentLength()` included); only the publish job reads it strictly (`PublishToSocialPlatform::failForMissingScopes()`, through `missingFrom()`), as it always did. `PostPlatformMetaRules::requiredMetaViolation()` never reads it, so a repurpose destination is only checked for its meta (see "Repurpose account health"). Unknown stored scopes are never read as missing. `tests/Feature/App/Social/ChannelPermissionsConfigTest.php` fails when a network's map holds a scope its connect never asks for.
- **A scheduled post on a channel that lost a grant it uses** (owner decision November 2026): reordering its channel's queue and attaching media to it go through `ChannelPermissions::ensureScheduledPostCanChange()`, which refuses with the reconnect message, so the user sees the channel needs reconnecting. A Facebook Reel cover counts like thread replies. The publish job itself never holds a Reel back for its cover (`GatedFeature::holdsBackPublishing()` is false for it): the Reel goes out and `ApplyFacebookReelCover` leaves the cover warning.
- **Features follow the scopes the connect asks for** (owner decision November 2026): each network's connect asks for `trypost.platforms.<network>.scopes`, read from its `*_SCOPES` env (comma or space separated, `.env.example` lists them) and defaulting to TryPost's list when unset or blank; the connect asks for `ChannelPermissions::scopesForConsent()` (that list through `requestedScopes()`, plus the Inbox scopes for an account with the Inbox feature), stored on the pending connection and read by every connect controller through `consentScopes()`, never a `$scopes` property or the config key directly. Connecting and publishing never break: `requestedScopes()` always adds what the list leaves out of the `publish` scopes and of the network's `required_scopes` (what connecting and publishing call on the network: X's `users.read` and `media.write`, YouTube's channel read, Discord's `bot`, …); any alternative of a requirement counts, Mastodon's broad `write` included. So trimming a list only turns optional features off, never a feature whose scope is required (X's insights, for one, cannot be turned off). A feature is on only when every scope it needs is in that list (`ChannelPermissions::enabled()`). A self-hosted app that leaves a scope out turns the features that need it off: no thread replies (`ThreadReplies::supports()`, the composer's `disabledFeatures` from `PlatformConfigResource`), no insights read (the collectors ask `ChannelPermissions::permits()`), and no warning or refusal asking anyone to reconnect for it. By default every feature is on (`ChannelPermissionsConfigTest`, owner decision November 2026): the default lists in `config/trypost.php` ask for every scope, and an install turns a feature off by leaving its scope out of its env. Tests put a feature behind a scope with `gateFeature()` (`tests/Pest.php`), which also adds the scope to the requested list.
- **Copy:** `GatedFeature::translationGroup()` names the lang group (`channels.permissions.publish`, `.thread_replies`, `.insights`, `.facebook_reel_cover`, with `:network`), each with `message` and `member_message` (for someone who cannot reconnect; it names who can).
- **A channel connected before TryPost asked for a feature's scope always gets the same warning** (owner decision November 2026): a post that uses the feature is held back at save and schedule with the reconnect warning below (the Threads ghost post's replies, the Instagram first comment, the Facebook Reel cover), never dropped silently. A grant lost after save is refused by the publish job too, except the Facebook Reel cover, which goes out with the cover warning (`GatedFeature::holdsBackPublishing()`). A new feature reuses this pattern; it does not invent its own banner.
- **Surfaces:** `missing_permissions` goes with each channel (`SocialAccountResource` and `PlatformConfigResource` on the web, feature → copy; the API and `list-social-accounts-tool`, a list of feature names). The composer adds the blocking issue (`missingPermissionKey()`) and shows `ChannelPermissionWarning.vue` at the top of the card for the first channel of the card that lacks a scope, with "Save & reconnect" for someone who manages channels (`useSaveAndReconnect`: saves a draft, reconnects that channel, and tells the publish page it leaves the app with `leavesApp`, so the page does not step back through history; the connection comes back to the saved draft: an edit returns to the page with its `?edit=`, a new post to the draft the save created for that channel, read from the `createdPosts` flash of `PostController::store` and opened through `app.posts.edit`, while the post's other channels stay drafts). The channels settings list says `channels.list.permissions_missing` with Reconnect; the channel insights page shows `ChannelPermissionNotice.vue` for the analytics features. All of them draw `WarningLine.vue` (the card's other warnings too) with its action as `WarningLink.vue`; the composer warnings take the card's anchor in their test id (`channel-permission-warning-{id}`, `-reconnect`). The types live in `types/channel-permission.ts`, the shared checks in `lib/app/channelPermissions.ts` (`channelPermissionKey()`, `permissionMessageKey()`), and the reconnect URL in `lib/app/connectRoutes.ts` (`connectUrl()`, which sends a LinkedIn Page through the LinkedIn connect; a network with no connect route, Telegram, reconnects in place through `startConnect()` and the post stays open). The link reads `posts.form.reconnect.save` ("Save draft & reconnect"), since a post held back can only be saved as a draft.
- **Adding a feature or a scope:** a `GatedFeature` case (and its `isRequiredToPublish()` / `requiresFeatureToPublish()` mirror, kept equal by the parity harness), the scopes in each network's `permissions`, the scope in that network's connect request, and copy only when the feature needs its own words.

## LinkedIn post creation

- **Never posted twice:** before `POST /rest/posts` the publisher writes `linkedin_post_pending` in `error_context` (`PublishCheckpoint`). A 422, a 408, a 5xx or no answer leaves it set, since LinkedIn may have created the post anyway (#537): the post fails saying it may be live, no attempt sends it again, and a retry (`RetryFailedPost`, from the admin or `posts:retry`) clears it only after the operator confirms the post is missing (`RetryCheck::LinkedInPost`). Any other refusal, or a request that never left (`NeverSentRequest`), clears it.
- **Refused after it was created:** LinkedIn can answer 422 to the very request that created the post (#537). On a Page the publisher lists its latest posts (`GET /rest/posts?q=author`, up to three times, five seconds apart), and a published one created while the request ran (two seconds of clock skew allowed), that no other TryPost post of the Page holds or left unconfirmed in the last ten minutes, is the post itself: it ends published with its link. A post made on the Page outside TryPost in those same seconds cannot be told apart and would be taken for it. Never read the id from LinkedIn's error message, and never compare the text, since LinkedIn can return links shortened. Nothing found or a failed read keeps the refusal. A profile has no permission to read its posts, so it is never looked up.

## LinkedIn comment

A LinkedIn post (profile or page) takes one thread reply, published as a comment from the same profile or page right after the post (#465, owner decision November 2026). There is no "first comment" endpoint or concept of its own: it is the LinkedIn thread, through `ThreadReplies`, `PublishesThreads` and `ThreadProgress` like X, Bluesky and Mastodon. One comment only, so it stays first however the comments are sorted.

- **Reply type:** `ContentType::LinkedInComment` (`linkedin_comment`) is a thread reply's type only: compatible with no platform (`compatiblePlatforms()` is empty), so it is left out of `forPlatform()` and the post type listings and no post is ever stored with it. A comment is **text only** (`maxMediaCount()` 0; the composer turns the media button off with `posts.form.thread.comment_attachments`). The text takes the account's limit (3000), its length error names the comment (`posts.form.thread.comment_too_long`), and it is sent as plain text (a comment's message is not `little`).
- **Endpoint:** `POST /v2/socialActions/{post URN}/comments` through the publisher's usual client (its `LinkedIn-Version` header is accepted there too). The versioned `/rest/socialActions` needs the Community Management API (403 `partnerApiSocialActions.CREATE`); `/v2/` takes the publish scopes we already hold. Tested on a real page (November 2026): text up to 20000 characters is accepted, a link stays a plain link (LinkedIn draws no card in a comment), and a comment takes one media object at most.
- **No media (owner decision November 2026):** the API takes an image by URL (`content: [{type: IMAGE, url}]`) and LinkedIn loads it from that URL without copying it, but when LinkedIn cannot fetch the URL it drops the whole comment after answering 201, text included (seen with the `r2.dev` storage URL, while Wikimedia, Giphy and Unsplash URLs stayed). An image uploaded through the Images API (`digitalmediaAsset`), a video and a PDF are accepted but show broken or not at all. Bringing images back needs a URL LinkedIn reliably fetches, tested against the production storage domain.
- **Failure:** like every thread. The post is checkpointed once it is live, a refused comment fails the publish with `posts.errors.thread_incomplete`, and a retry only comments. A dead token is refreshed once and the thread resumes, never creating the post again.
- **Never commented twice:** before the request the publisher writes `linkedin_comment_pending` in `error_context` (`PublishCheckpoint`), through the same `sendOnce()` as the post. A 408, a 5xx or no answer leaves it set: the post fails saying the comment is not confirmed, no attempt sends it again, and a retry (`RetryFailedPost`, from the admin or `posts:retry`) clears it only after the operator confirms the comment is missing (`RetryCheck::LinkedInComment`). Any other refusal, or a request that never left, clears it.
- **A post not ready yet:** LinkedIn can answer 404 to a comment sent right after its post (seen on a profile post with an image: "Unable to obtain activity"). A 404 on the comment throws `PlatformUnavailableException` with its own policy (30 seconds, 10 tries), so the job waits in Retrying and resumes from the checkpoint for up to five minutes before failing like any thread.
- **Composer:** "Add comment" (`posts.form.thread.add_comment`) replaces "Start thread" where replies are comments (`repliesAreComments()`), and the preview shows the comment under the post (`LinkedInPreviewComment`) instead of as a post of its own.

## Facebook AI label

`meta.is_ai_generated` labels a Facebook Post, Reel or video Story as AI-generated (owner decision December 2026), on Graph API v27.0. Both Instagram logins are on v27.0 too; Threads keeps its only version, v1.0. An install that pins an older Facebook version cannot label a Post.

- **Reel and video Story:** `is_ai_generated` goes on the `finish` request. A photo Story takes none (`photo_stories` ignores the field, checked against the API): the composer shows the switch off and disabled with the reason, keeping the user's choice for when a video replaces the photo, and the publisher sends nothing.
- **Post** (text, link, photos or video): Meta takes it only by editing a live post, `POST /{page-post-id}` with nothing but `is_ai_generated`, so `LabelFacebookPost` sends it after the publish. Never send it while a feed video is processing: Facebook refuses it then with code 100 "This app does not have the required permission", which reads like a missing scope. The job waits for `video_status` `ready` and edits `{page id}_{post_id}`, with `post_id` read from the video (a field Meta's Video reference does not list); the post keeps its video id.
- **A label Facebook refuses never fails the post:** it stays published with `FacebookAiLabel::WARNING` in `error_context`, shown on its card by `PostWarningPopover`. No scope is documented for the label, so it is not a `GatedFeature`.

## Instagram first comment

An Instagram feed post or reel (both logins) takes one thread reply, published as the account's first comment on the media right after it (`POST /{media id}/comments`), through `ThreadReplies`, `PublishesThreads` and `ThreadProgress` like the LinkedIn comment (owner decision November 2026). A story takes none (`replies.standalone_types`, `posts.form.thread.instagram_story`).

- **Reply type:** `ContentType::InstagramComment`, a reply's type only (no platform, no listing), text only (`maxMediaCount()` 0), up to 2,200 characters, sent as plain text by `ContentSanitizer`. The composer measures and previews the text the publisher sends through `plainText()` (`lib/app/plainText.ts`, the mirror of `ContentSanitizer::plainText()`): `replyDisplayText()` in the reply field and the card's issues, and `InstagramPreviewComment`.
- **Permission:** the `thread_replies` feature, `instagram_business_manage_comments` on Instagram Login and `instagram_manage_comments` on Facebook Login, both in the default scopes (see "Channel permissions"). A network whose comments are off says `posts.form.thread.comment_unsupported`, never the thread copy.
- **Never commented twice:** before the request the publisher writes `instagram_comment_pending` in `error_context` (`PublishCheckpoint`). A timeout, a server error or a transient Graph error leaves it set, and every later attempt fails with `posts.errors.instagram.comment_unconfirmed` instead of commenting again; a retry (`RetryFailedPost`, from the admin or `posts:retry`) clears it only after the operator confirms the comment is missing on Instagram. A documented rejection clears it and fails like any thread, so a retry only comments.
- **Live without a media id:** a resume that finds the container already published has only the container id, which takes no comment. The post ends published without the comment (`InstagramCommentSkippedException`, `InstagramPublisher::COMMENT_SKIPPED` in `error_context`, owner decision November 2026), never failed, and its card shows `PostWarningPopover` (shared with the Facebook cover warning), which tells the user to add it on Instagram.
- **Composer:** "Add first comment" (`posts.form.thread.first_comment`) starts it, and the preview shows it under the caption.

## Polls (X, Mastodon, Threads)

- A poll is its own content type per network, `x_poll`, `mastodon_poll` and `threads_poll` (`ContentType::isPoll()`), with `meta.poll` (owner decision November 2026). `App\Support\Social\Poll` holds the rules every network shares (`options()` / `choices()`, `normalize()`, `forNetwork()`, `optionsCountViolation()`, `formatErrors()`, `requiredViolation()`, `firstViolation()`, `questionViolation()`, `publishViolation()`, `preview()`, `limits()`; the checks `formatErrors()` runs, duplicates, choice length and length range, are protected); each network's subclass (`XPoll`, `MastodonPoll`, `ThreadsPoll`) sets its constants and its `payload()`, `result()` and `fromPublication()`. `Poll::for($platform)` and `ContentType::poll()` pick one. `PostPlatformMetaRules`, `PostMeta::forChannel()` / `PostMeta::merge()`, `PostCompositionValidator`, `ContentType::maxContentLengthFor()`, `ThreadReplies` and the publishers call them, never a copy of the numbers or messages. The stored `voting_status` values are `App\Enums\Analytics\PollVotingStatus`.
- Every network: 2–4 choices, blank ones dropped and duplicates refused, the post text as the question. Each choice is counted in UTF-16 units (`Poll::choiceLength()`, mirrored by `pollChoiceLength()`), as X counts it (X refused a choice of 25 code points holding a 🐧): the strictest reading, used on every network.
    - X: choices of up to 25 characters, `duration_minutes` 5–10080 (default 1440), the question at most 280 characters even on an account with long posts.
    - Mastodon: choices of up to 50 characters, `duration_minutes` 5–43200 (30 days, default 1440), and `multiple` and `hide_totals` (default false). These are Mastodon's own limits, which every instance accepts; an instance's higher limits are not read. Published as `poll[options]`, `poll[expires_in]` (seconds), `poll[multiple]` and `poll[hide_totals]`. The root poll is part of the root hash, which is the status's `Idempotency-Key`, so a poll edited before a retry is never answered with the status Mastodon kept from the attempt before.
    - Threads: choices of up to 25 characters and no length (Threads sets it), on a text post only, published as `poll_attachment` (`option_a` to `option_d`).
- `rules()` cannot know the network, so it checks only the shape (four choices at most, text, an integer length); the length of each choice and of the poll is checked per network by `PostPlatformMetaRules::formatErrors()` at every save, drafts included. `Poll::normalize()` keeps every choice at the position it was sent, blank ones included, so a choice's error lands on its own field (an update normalizes the meta before validating it); `PostMeta::forChannel()` then stores only what the network takes (`Poll::forNetwork()`: blank choices dropped, no length on Threads, no switches off Mastodon) and drops `poll` on any other type.
- A poll carries no media. A poll with fewer than two choices, without a question, or (X, Mastodon) without a length, is a draft that cannot be scheduled (the question error replaces the generic "content or media" one); each publisher refuses it through `publishViolation()`, and refuses stored media with `posts.errors.media_not_accepted`.
- **Any post of a thread can be a poll on X and Mastodon, several in one thread** (owner decision November 2026). The root is a poll through its content type; a reply stays the network's post type and carries its poll in the reply itself: `meta.thread_replies.*` is `{text, media, poll}`, `poll` under that network's rules, the reply text as its question, no media (refused at every save by `ThreadReplies::pollMediaErrors()`). `ThreadReplies::replyPoll($platform)` says which rules a reply follows (null on Bluesky and LinkedIn, whose replies drop their polls through `ThreadReplies::forNetwork()`; Threads has no thread replies). `ThreadReplies` holds the reply rules (`pollFormatErrors()` and `pollMediaErrors()` at every save, `violation()` before scheduling; `mediaErrors()` leaves reply polls to `pollMediaErrors()`, so media on one gives one error). Before publishing, `HasSocialHttpClient::validateContentLength()` refuses a reply poll with media through `pollMediaErrors()`, so nothing goes out. `PublishesThreads` passes each reply's poll to the publisher and into its checkpoint hash (a reply without one keeps its old hash). In the composer the root keeps the Post | Poll picker; an active X or Mastodon reply turns into a poll with the toolbar's poll button (`ComposerEditorToolbar`, off with the media reason while the reply has media), and its poll editor (`PollField` with `field-prefix` `thread_replies.{n}.` and its own test ids) shows while that reply is edited. A reply poll's preview type is `THREAD_REPLY_POLL_CONTENT_TYPES`.
- Attaching media through the API or MCP to a poll is refused by one guard, `AppendPostMedia::ensureAcceptsMedia()`: `execute()` always runs it, and the entry points that store or download a file first (`PostController::storeMedia`, `MediaAttacher::attachFromUrls`) call it before doing so.
- **Results are read like X's (owner decision November 2026):** on each network's usual metrics read, never with a job or schedule of their own. On X and Mastodon they ride on the read the collector already makes; Threads needs one more read, and only for a poll (below).
    - X: results are read by `XPublicationMetricsCollector` in the existing X metrics read (`GET /2/tweets/{id}`), on its usual schedule (about an hour after publishing, then at the ages in `SyncCadence::X_METRICS_DAYS`), into `analytics_publications.provider_metadata.poll`, without moving `updated_at`. A read without a poll leaves the stored one alone. When TryPost published reply polls, the same read becomes one `GET /2/tweets?ids={post},{replies with a poll}` (owner decision November 2026: still one request, though X bills each extra post it returns), and their results go to `provider_metadata.thread_polls`, a list of `{reply, ...result}` where `reply` is the reply's position from 0 (matched through `posts.thread_reply_ids`). Discovery excludes replies, so it never sees them; `UpsertAnalyticsPublication` merges `provider_metadata` key by key so a rediscovery keeps them.
    - Mastodon: the root poll's result comes with the status `MastodonPublicationMetricsCollector` already reads (`GET statuses/{id}`) and with discovery (`MastodonPublicationCollector`), both through `MastodonPoll::metadataFrom()`, with `voters` (the base of a multiple-choice poll's shares) and `totals_hidden` (votes Mastodon hides until the end, read as 0 and shown as hidden). A Mastodon post is read for 31 days instead of 30 (`SyncCadence::MASTODON_METRICS_WINDOW_DAYS`), so a 30-day poll gets a read after it ends. When TryPost published reply polls, the same read becomes `GET /api/v1/statuses?id[]={status}&id[]={replies with a poll}` (Mastodon 4.3, owner decision November 2026: as on X), 20 statuses per request with the status in the first, and their results go to `provider_metadata.thread_polls`. The repeated `id[]=` is built by `MastodonApi::url($instance, 'statuses', ['id[]' => [...]])`, since the HTTP client sends an array query as `id[0]=`; `AbstractApiPublicationCollector::get()` sends no query of its own when it has no parameters, so the URL's is kept. A server before 4.3, or a read that leaves the status out (deleted or private), falls back to the status read alone, where a deletion is confirmed as before; there the reply polls keep their choices with no votes. The reply ids are found by `AbstractPublicationMetricsCollector::replyPollIds()`, shared with X.
    - Threads: the insights edge the metrics read uses carries no poll, so `ThreadsPublicationMetricsCollector` reads a publication typed `Poll` once more for its `poll_attachment` (`ThreadsPoll::LOOKUP_FIELDS`, through the shared optional Meta read), on the same daily cadence as its metrics, until its stored result is closed (it can no longer change); no other post makes that read, and a refused one keeps the metrics measured. Threads documents each choice's share as a decimal (`0.10` for 10%), which is the only shape read. Discovery (`ThreadsPublicationCollector`) asks for the same fields in its existing list read. Threads gives each choice a share of `total_votes`, so the votes are worked out from it, and the poll is closed once its `expiration_timestamp` has passed.
    - A poll made on the network is found by that network's discovery, which writes the same `provider_metadata.poll` and types it `PublicationContentType::Poll`, which `ContentType::fromPublication()` maps to the network's poll type for the importer and the insights type filter (a poll TryPost published is stored as `Poll` by `SyncTryPostPublication`). `provider_metadata.poll` is the one home of a poll's result; there is no column of its own.
- Results are exposed as `publication.poll` and `publication.thread_polls` (read from `provider_metadata`) by `ReadPublicationAnalytics` (web, API, MCP) and shown by `PostPollResults.vue` in the Sent tab and post details, a reply's poll captioned with its post number (`posts.poll_results.thread_post`). The API and MCP post preview (`PostPreviewer`) shows the post's poll and each reply's (`Poll::preview()`). Because results are not read daily, it says "Final results" only when the stored `voting_status` is `closed`; an open poll whose end has passed says "Voting ended", and one still running says when it ends.
- The limits reach the composer through `Platform::publishConfig()` (`publishConfig.poll`, from `Poll::limits()`: a null length on Threads, `multipleChoice` and `hideTotals` on Mastodon), read from `platformConfigs[account.id]` by `PollField.vue`, the network previews (`XPreviewPoll`, `MastodonPreviewPoll`, `ThreadsPreviewPoll`) and the question cap; do not copy them into TypeScript. `resources/js/lib/app/poll.ts` keeps only pure helpers that take the limits as arguments; the poll types (`Poll`, `PollLimits`, `PollDuration`) are in `resources/js/types/app/poll.ts`. The composer's poll state, its limits, the type switch (`setGroupContentType`), Remove poll (back to the network's post type, `POLL_POST_CONTENT_TYPES`) and the reply text limit live in `composables/app/composer/useComposerPoll.ts`; the media button's reason stays in `PostComposerDialog.vue`, and the medialess types (polls, Threads ghost post) with their reasons in `MEDIALESS_CONTENT_TYPE_REASONS` (`types/app/content-type.ts`, next to `CAPTIONLESS_CONTENT_TYPES` and `POLL_CONTENT_TYPES`; `maxMediaCount()` is 0 for them on the server). The poll field's test ids start with the network (`x-poll`, `mastodon-poll`, `threads-poll`).
- **The poll's media rules are for polls only** (owner decision November 2026): refusing media on a draft (`PostCompositionValidator`), refusing an attach (`AppendPostMedia::ensureAcceptsMedia()`), turning a card back into a post when the shared step opens (`watch(sharedStep)` in `PostComposerDialog.vue`) and leaving the type out of the repurpose picker all test `ContentType::isPoll()` / `POLL_CONTENT_TYPES`, never "a type that takes no media": a Threads ghost post keeps the behaviour it had before polls (its media is refused when it is scheduled or published).
- A poll is never a repurpose destination: the repurpose requests refuse every poll type (`RepurposeRules`, `supportsVideo()`), and the repurpose picker (`ChannelConfigurator.vue`) leaves them out.
- LinkedIn polls are tracked in #468 (create only, no results); Bluesky has no poll in the AT Protocol.

## Composer steps

- Step 1 is one shared editor. "Customize for each network" opens one card per network, in channel-list order, grouped by `platform`; each card starts as a copy of the shared text.
- Going back to step 1 discards every per-network override, including post type and settings.
- Settings in `ACCOUNT_SCOPED_SETTINGS` (Pinterest, Discord, TikTok) stay per account; every other meta fans out to all accounts of the network.
- **Media is edited for one network at a time** (owner decision November 2026). Each network takes its own crop, alt text, tagged people and cover, so step 1 offers no media editor and no Canva edit while it holds several networks or none (`MediaTray`'s `editing-locked`); the editor opens in a network's card, with one network selected or after "Customize for each network".
    - An edit belongs to the network it was made on. With one network the edited items sit in the shared media, each keeping the item as it was added (`MediaItem.original`, set by `useMediaEditSwap`'s `keepsOriginal`). When a second network joins, those items move to the first network's `media_edits` (matched to a shared item by their `original`) and the shared media goes back to the items as added (`lib/app/mediaEdits.ts`), so the new network starts with the original file and no alt text, tags or cover. Media that came with its own alt text (a draft, the library) is not an edit and stays shared. Removing networks back to one gives its edits back; removing the edited network leaves the next one picked without them. Customizing seeds each card with its edits, and going back to step 1 drops everything set per network, its media edits included, as the Back dialog says (owner decision November 2026). Changing a network's post type drops its covers (`dropGroupCovers()`): a cover picked for one type, like a feed video's own ratio, may not fit another, like a Reel's 9:16. An edited item put back from the suggestions at step 1 comes back as it was added. Media that lands while the text is shared (an import or Edit in Canva finishing after a second network joined) keeps the same split: the shared list takes the files as added, and a network's edit of a replaced item moves onto the new file (`replaceEditedMedia`, `replacementFor`).
    - `original` never leaves the composer: `materialize()` strips it, so the server only gets the files each post uses. An original no post uses stays a temporary upload and is pruned with the others (`PruneTemporaryUploads`). The browser draft keeps `original` and `media_edits` (`useComposerAutosave`); an edit whose original upload expired starts from its own file, and a shared item whose upload expired gives its place to the live file a network edited it into. Thread replies are never shared across networks, so their edits keep no `original`.

## Link preview card

- `meta.link_preview === false` (the × on the card) is honoured only by the Facebook post, Bluesky and LinkedIn publishers, through `Post::attachesLinkPreview()`. Threads has no ×: its API always cards the first link.
- "Replace link preview with media" goes through `LinkPreviewMediaController`.

## YouTube

- Without `meta.title`, the title is the first non-empty line of the post's plain text, with `<` and `>` removed, cut to 100 code points, and no ` #Shorts` (`YouTubeMetadata::title()`); `YouTubeSettings.vue` fills the Title field with the same rule.
- YouTube rejects an upload without a title (`invalidTitle`). A post with neither `meta.title` nor any text cannot be scheduled or published there: `PostPlatformMetaRules::contentMetaViolation()` (through `YouTubeMetadata::missingTitleViolation()`) reports it on `meta.title` in `PostCompositionValidator` (web, API, MCP, repurpose) and `PostPlatformMetaRules::assertStoredMetaPublishable()`, and the publisher checks it again. Drafts may lack both.
- Categories are a fixed list, `App\Enums\YouTube\Category`; the composer reads it from `Platform::publishConfig()` (`categoryOptions`, `defaultCategoryId`). Do not copy it into TypeScript.

### YouTube token and stored data lifecycle

YouTube's API policy (III.D, III.E.4a-g) allows a token only for an active user and stored YouTube data for 30 days without a refresh (owner decision December 2026):

- **Active user only.** The token refresh (every 15 minutes), the daily connection check and the check before upcoming posts (`VerifyUpcomingPostConnections`) leave a YouTube channel out when its account has no app access (`SocialAccount::isUsableByItsAccount()`, which reads `Account::hasAppAccess()`; self-hosted keeps all; the verification job checks it again when it runs). Analytics already stop there. Publishing does not check access yet (scheduled posts still go out, and the publish job refreshes the token itself when it must): an open decision for every network (#594).
- **28 days from the last verified read.** `social_accounts.stored_data_expires_at` is the one deadline (a generic column, so another network with the same rule can reuse it; null means nothing expires): set to 28 days ahead when a channel connects without stored videos (a new channel, or one whose data already expired, whatever its old deadline), and by a full verification of the channel; a reconnect of a channel that still holds videos keeps its deadline and queues `VerifyYouTubeChannel` at once (`YouTubeDataLifetime::connected()`), since a reconnect proves access, not that the stored videos still exist (`YouTubeDataLifetime::renew()`, without moving `updated_at`); a follower or metrics read never moves it, since it confirms access but not the stored videos. `analytics:expire-youtube-data` (daily, 04:00 UTC) purges a channel past its `stored_data_expires_at` (`YouTubeDataLifetime::DAYS`, 28, after the last verified read, so a missed run stays inside 30) (`PurgeYouTubeData::storedData()`, with its inbox comments, and its imported posts; posts written in TryPost stay). The channel keeps its name, handle and photo, on the channel and its posts, so the user knows which channel to reconnect (owner decision December 2026); disconnecting and purging a workspace delete the photo (`PurgeYouTubeData::forChannel()`), and a reconnect deletes the photo it replaces (`YouTubeController::avatarsReplacedBy()`). An account without app access is also revoked (`RevokeGoogleGrant`), its tokens and `google_user_id` cleared and the channel marked `token_expired`. Either way the channel gets 28 days again, so YouTube data a job in flight writes after the purge is purged at the next deadline (a channel whose tokens are already cleared only gets its new deadline, its status untouched, and a disconnected channel stays disconnected); each channel is read again under its row lock, so one reconnected meanwhile is left alone; a channel still more than a day past its deadline after the run is reported (`Log::error`). The same run deletes YouTube analytics left without a channel (`PurgeYouTubeData::leftOver()`: no YouTube channel of that identity in the workspace), which channels disconnected before the purge existed left behind.
- **Every stored video every 19 days.** `analytics:verify-youtube-data` (daily, 04:30 UTC) queues `VerifyYouTubeChannel` for connected YouTube channels of accounts with access whose `stored_data_expires_at` is unset or within `VerifyYouTubeChannel::VERIFY_DAYS_BEFORE_EXPIRY` (9) days, so a channel is read 19 days after its last verified read and has 9 days to succeed (the deploy sets every existing YouTube channel to expire in 9 days, so each is read on the first run). It reads every stored video of the channel, 50 per `videos.list`, and refreshes its excerpt and thumbnail; an imported post gets the new text (`updated_at` untouched) and its copied cover is deleted and imported again (`ImportExternalPostMedia`), and a video marked deleted comes back with its post. Statistics are not read again: confirming the video still exists is what lets them stay. It also reads the channel itself (`channels.list`) and refreshes its name, handle and avatar file on the channel and on every post of it, deleting the avatar files nothing uses any more (`RefreshYouTubeChannelIdentity`, `ChannelAvatarFiles`); a channel read or an avatar download that fails counts as a failure. A video a successful answer leaves out is read once alone; still missing, under the row lock and unless a sync saw it after the read started, its publication is deleted (snapshots cascade), an imported post deleted and a post written in TryPost marked deleted on the network. Only a run where every request succeeded moves `stored_data_expires_at` 28 days ahead; an answer without a video list counts as a failure; a channel without the post history permission is skipped and left to expire. A run that fails for now (a server error, a rate limit or quota, a timeout) is tried again 5 and then 30 minutes later; one YouTube refuses for good (401, 403, 404) fails at once, and the next daily run tries again.
- **No number worked out from YouTube data, on any surface.** The server leaves them out, so the web, the API and MCP get the same payload: a YouTube row loses its changes, engagement rate, average watch time, rank, growth and net (`BuildWorkspaceAnalyticsReport::*AsGiven()`), a summary whose channels in view are all YouTube loses every change and those two metrics (`summaryAsGiven()`: the selected channels, or every channel included in analytics, as `platformsInView` on the Insights page), a YouTube channel's insights lose the growth series (`BuildFollowerGrowthRateSeries::forChannel()`) and its posts their rank, engagement rate and average watch time (`ListChannelPublicationPerformance::asGiven()`). A selection mixing YouTube with another network keeps its totals. A publication's detail drops its engagements total, engagement rate and average watch time (`ReadPublicationAnalytics`), and a share card of YouTube numbers draws no change (`withoutChanges()`; its preview's `data-changes` says so for the browser tests). `Platform::showsDerivedMetrics()` is the rule.
- **Leaving.** Disconnecting a YouTube channel or deleting its workspace purges at once and queues the revoke (see "Disconnecting a channel deletes its posts" and below).

### Revoking a Google grant

Revoking any Google token drops the user's whole grant to TryPost's Google Cloud project: every scope and every client ID, Sign in with Google, YouTube, Google Business, Drive and Photos alike; Google has no partial revoke (owner decision December 2026).

- **`GoogleGrantUsage` is the one rule** of whether a Google user (its `sub`, `meta.google_user_id`) still uses the grant: a YouTube or Google Business channel in any workspace with a filled `refresh_token` and status `connected` or `token_expired` (only the first failed check, so it may come back; `disconnected` never counts), or a connection in progress (a cache marker the YouTube and Google Business callbacks write right after Google returns, for `PendingConnection::TTL_MINUTES + 5`). The tokens are encrypted casts, so "filled" is checked after loading.
- **Never counted:** Sign in with Google (`users.google_id`, no token kept; a revoke only makes Google ask for consent again and the sign-in matches by Google id or email), Drive and Photos (online tokens, never stored). `GoogleService` names what holds the grant (a YouTube or Google Business channel, or a connection in progress); a service that starts storing a token adds a case.
- **`RevokeGoogleGrant`** is queued by a disconnect, a workspace purge, an expiry without app access and a reconnect through another Google account (for the account it leaves, `SocialController::revokeGrantLeftBehind()`; a Google Business reconnect keeps its old refresh token only through the same Google account, so it never holds a token that revoke kills), 2 minutes later (`DELAY_MINUTES`), and decides when it runs: it waits while a connection is in progress (released every minute, `retryUntil` a day), skips while another channel uses the grant, and revokes otherwise; it fails after three Google errors (`$maxExceptions`). The last channel of a Google user to leave revokes, YouTube or Google Business.
- A self-hosted install with separate Google Cloud projects for YouTube and Google Business only skips revokes it could have sent.

## Instagram reels, music, collaborators and tags

What a post can carry on Instagram depends on how the account is connected: through Instagram Login (`Platform::Instagram`) or through a Facebook Page (`Platform::InstagramFacebook`). The rules live in `PostPlatformMetaRules::instagramReelViolation()` (save, schedule and publish) and `InstagramPublisher` (publish); keep the two in step.

- **Music (`meta.audio`)** is for reels on an account connected through Facebook only: Instagram's audio search and `audio_configuration` exist only on that API. The track id is numeric everywhere: the audio routes (`whereNumber('audioId')`), the MCP tools and the `meta.audio.id` rule. A draft may keep music without an id; scheduling or publishing it is refused.
- **Reel-only options** (`trial_graduation`, `audio`, `share_to_feed`) apply to `ContentType::InstagramReel` only. A feed post with a single video still publishes as `REELS`, but without them (`InstagramPublisher::reelOptions()`). A trial reel cannot have collaborators.
- **Music on an account that is not connected through Facebook fails the publish visibly** (`ContentPolicy`, `posts.form.instagram.music.requires_facebook`) instead of being dropped. This happens when a card connected through Facebook is reconnected through Instagram Login: its pending posts move to the new platform with their meta untouched. The user removes the music or reconnects through Facebook, then retries. Never strip the music silently, at reconnect or at publish.
- **Collaborators are not people tags.** Collaborators (`meta.collaborators`, up to 3 usernames, stored without `@` and deduplicated) are co-authors invited on a feed post, carousel or reel, never a story. People tags belong to a media item (`media.*.meta.user_tags`), next to a video's cover frame (`meta.cover_offset_ms`). Both work the same on the web, the API and MCP.
- **One Instagram identity, two ways to connect it.** An account connected through Instagram Login stores its Instagram account id in `social_accounts.meta.ig_user_id` (asked from `/me` on connect, filled for older accounts by the daily connection check). Comparing identities across the two platforms goes through `SocialAccount::isIdentity()` (and `SocialController::isIdentityOf()`), never a raw `platform_user_id` comparison, so one Instagram account is never seated twice and a card can move between the two connection methods.
- **The system adds a key to an account's meta without losing what a reconnect saved meanwhile.** `ConnectionVerifier` reads the account again under a row lock, adds `ig_user_id` to that fresh meta and saves it quietly without timestamps, so `updated_at` does not move. Never write the in-memory meta of a model loaded earlier back over the column.

## Media Types (image / video / document)

- A media item is one of exactly three types: **image**, **video**, **document** (PDF). There is no standalone "audio" media type (audio exists only as a video voiceover input).
- Media-type detection lives in ONE place per side — NEVER hand-write `type === 'image'`, `mime_type === 'application/pdf'`, `mime.startsWith('video/')`, or extension checks inline.
    - Backend: `App\Enums\Media\Type` — `classify()`, `fromMime()`, `fromExtension()`, `isGif()`, plus the `allowedMimeTypes()` / `extensions()` allow-lists. Use these, never a raw MIME/extension comparison.
    - Frontend: `resources/js/lib/mediaType.ts` — the mirror of the backend enum: the `MediaType` union, `classify()`, `fromMimeType()` (for a browser `File.type`), `fromExtension()`, `isImage()`/`isVideo()`/`isDocument()`/`isGif()`. `@/composables/app/useMedia` re-exports `isImageMedia`/`isVideoMedia`/`isDocumentMedia` aliases for legacy call sites.
    - Detection trusts the explicit `type` first, then the MIME, then the filename extension — so an item with only a MIME (e.g. AI/Unsplash/Giphy media without a `type`) still classifies correctly. A bare `item.type === 'image'` (with a `v-else` video) silently mis-renders those.
- The `type` field on every media-ish interface is the `MediaType` union, never `string` — `MediaItem`, and any sibling shape (an upload result, an autosaved item, etc.).
- The upload `accept` attribute for "everything we allow" comes from `acceptAttribute()` (frontend) / `Media\Type::allowedMimeTypes()` (backend) — never a hardcoded MIME list. Per-capability `accept` builders driven by content-type rules (e.g. `image/*,video/*`) are fine; those aren't detection.

## Pest / Feature Tests

- ALWAYS use named routes via the `route()` helper in feature tests. NEVER hardcode URL strings like `'/posts/ai/create'`.
    - Example: `$this->postJson(route('app.posts.store'))` instead of `$this->postJson('/posts')`.
    - With params: `route('app.posts.ai.create.finalize', $creationId)`.

## Browser Tests (Pest + Playwright)

Browser tests live in `tests/Browser`, split like the pages: `tests/Browser/App` for the app and `tests/Browser/Admin` for the admin. They run on `pestphp/pest-plugin-browser` driving Playwright. **Laravel Dusk is not installed** — there is no `DuskTestCase`, no `$browser` object, and no `browse()`. Do not add `dusk="..."` attributes; they select nothing.

- ALWAYS use named routes via `route()`. NEVER hardcode URLs like `'https://trypost.test/login'`.
    - Example: `visit(route('login'))`.
- ALWAYS target elements by `data-testid`. NEVER use CSS classes (`.text-red-600`), tag names, or text strings.
    - `@my-element` resolves to `[data-testid="my-element"]`, so add `data-testid="my-element"` in the Vue component and use `$page->click('@my-element')`.
    - Bind it for repeated elements: `:data-testid="`connect-${platform.value}`"`.
- Assertions do NOT auto-wait on SPA paint (`assertMissing`/`assertVisible` check once; only actions like `click()` wait). **Every wait goes through the shared helpers in `tests/Pest.php`** (owner decision October 2026), never through a helper of your own:
    - Each wait polls inside the page for up to 15 seconds and **fails the test** when it times out (`Timed out after 15s waiting for: …`), so a wait is also its assertion: never repeat the same check with `expect($page->script(...))` after it.
    - Every helper takes a CSS selector where `@name` stands for `[data-testid="name"]`, as in `$page->click('@name')`, anywhere in it: `'@channel-settings-rows [role="combobox"]'`, `'@channel-settings-row:has(@instagram-collaborators)'`. Prefer `@` test ids; reach for a `role` or `data-slot` only when the element has no test id, and never a CSS class.
    - `waitFor($page, '@id')`: an element is mounted and laid out.
    - `waitForGone($page, '@id')`: no element matches.
    - `waitForState($page, '@id', "element.getAttribute('aria-checked') === 'true'")`: an element exists and the expression about `element` is true (attributes, `dataset`, `disabled`, position).
    - `waitForOpen($page, '@post-composer-dialog')`: a dialog, sheet or popover is open (`data-state`, `open` by default) and done animating in.
    - `waitForText($page, '[role="option"]', 'general')`: any matching element contains the text.
    - `waitForCount($page, '@composer-media-item', 2)`: that many elements match (`===`, or pass `'>='` / `'>'`).
    - `waitForGoneOrShown($page, gone: '@post-composer-dialog', shown: '@unsaved-changes-dialog')`: whichever happens first, so the assertion after it fails at once instead of waiting out the timeout.
    - `waitForPath($page, $path)`: the page is at that path.
    - Beside the waits: `rememberElement($page, '@id', 'name')` keeps an element so a later wait can check it is the same one (`element === window.__remembered.name`), `elementsMap($page, '@list [data-testid]', $expression)` reads a value from every matching element, `pointerDownOn($page, '@id')` presses outside an open modal layer, `clickWithoutPointer($page, '@id')` clicks an element such a layer keeps out of the pointer's reach, and `letPageRun($page, $milliseconds)` lets the page run to show that something stays as it is.
    - `waitForCondition($page, $js)`: only for what is not about an element (`location.search`, a `window.__` spy).
    - Each wait gives up after 30 seconds; a slower one (an import that polls the server) passes `seconds:` to `waitFor`, `waitForGone`, `waitForState` or `waitForCondition`.
    - Never write `document.querySelector(...)` inside a wait, and never define a per-file `waitFor*` helper. Pest's `Webpage` is `final readonly` and not macroable, which is why these are global functions. A helper with a domain name (`waitForComposerReady`) may wrap one condition, built on the shared helpers, never a polling loop of its own. If a wait needs something the helpers cannot express, add a helper to `tests/Pest.php` instead of inlining it.
- **Never `sleep()` in a browser test.** The HTTP server that serves the page runs inside the same PHP process (an Amp loop that only ticks while Pest awaits Playwright), so a blocking `sleep()` starves every asset request: the page stays blank, the Vue app never mounts, and screenshots come out empty. The helpers above poll from the page with `$page->script(...)`, which keeps the loop running.
- `BrowserTestCase` sets `$fakesVite = false` on purpose: these tests load real built assets, so faking Vite blanks the app.
- End page assertions with `->assertNoJavaScriptErrors()`.
- Each `visit()` opens a new browser context: `localStorage`, cookies and history are not shared with the previous visit.
- The page's requests are served in the test's own process and read the very user instance given to `actingAs()`, with the relations an earlier request loaded on it. A test that changes what the page reads again (a balance) changes it through that instance (`auth()->user()`, as `setSignedInWalletBalance()` does), or the reload reads the stale relation.
- The page starts on `about:blank`, so a `back()` with nothing behind it can land there and a test can pass for the wrong reason. A history test starts from an app page (`visit(...)->navigate(...)`) and asserts where it ended with `assertPathIs()`.
- `assertQueryStringMissing()` checks only the query string: on a route whose id is in the path (`app.posts.edit`) it passes whatever happens. Assert the path instead.
- A new test for a fix must fail without the fix. Check it by removing the change, running the test, and restoring it.
- CI runs them in six shards, each in parallel with three processes (`./vendor/bin/pest tests/Browser --compact --parallel --processes=3 --shard=N/6`), leaving a CPU of the 4-vCPU runner to the database and the app server, against `npm run build` output, so keep them independent of a running dev server and of each other. Run them in parallel through `./vendor/bin/pest`, never `php artisan test --parallel`, which does not start the Playwright server. A test that only passes alone has a race: wait for the state you assert (poll the DOM or the database) instead of assuming timing.

## Laravel helpers over native PHP

Whenever Laravel has a helper for something, use it instead of a native PHP function or a hand-written equivalent (owner decision October 2026). The helper already handles the edge cases (encoding, base paths, nulls, empty strings) that a hand-written version gets wrong.

- **URLs and routes:** `route()`, `redirect()->route()`, `url()->previous()`, `Illuminate\Support\Uri` and `Request`. Never `parse_url()`, `http_build_query()`, `explode('&', ...)` or string concatenation to build or read a URL of the app (see "Routing (Wayfinder)").
- **Values:** `blank()`, `filled()`, `transform()`, `data_get()` / `data_set()`, `Arr::*` and collections, instead of `=== null` / `empty()` / `isset()` checks and `array_*` loops.
- **Dates:** `now()`, Carbon and `CarbonImmutable`, never `time()`, `date()` or `strtotime()`.
- **Strings are not a parser.** `Str` is for text (slugs, case, limits). Taking a URL, path or query apart with `Str::after`, `Str::before` or `Str::startsWith` is the same hand-written parsing in another form: reach for the helper that understands the structure (`Uri`, `Request`, `route()`) instead.
- **No regex or string replace where a parser exists** (owner decision December 2026). HTML is read with PHP's DOM (`Dom\HTMLDocument`, as `MastodonStatusText` does), a JWT or base64url value with `Firebase\JWT\JWT` (`BlueskyTokenScope`), JSON with `json_decode` / `Collection::fromJson`, a URL with `Uri`: never `preg_*`, `Str::replaceMatches` or `strtr` / `str_replace` converting one format to another by hand. A regex stays only for text no parser knows, a pattern the product defines itself (the X link detection over `LinkTlds`). Code written before this rule moves to it when touched.
- A native function is fine when Laravel has no equivalent; say so in the code review, not in a comment.

## Array Data Access

- In Action classes and similar service classes, ALWAYS use Laravel's `data_get()` helper instead of direct array access.
    - Example: `data_get($data, 'name')` instead of `$data['name']`.
    - Use the third parameter for fallback values: `data_get($data, 'username', $sender->username)` instead of `$data['username'] ?? $sender->username`.

## Eloquent Models & Morph Map

- EVERY Eloquent model in `app/Models` MUST be registered in `Relation::enforceMorphMap([...])` inside `AppServiceProvider::configureMorphMap()`, keyed by a camelCase alias (e.g. `'postTemplate' => PostTemplate::class`).
- When you add a new model, add it to the morph map in the same change. `tests/Unit/MorphMapTest.php` fails if any model is missing.
- The alias is persisted in polymorphic columns, so never rename or remove an existing alias for a model that has stored rows.
- **Models never make HTTP calls** (owner decision October 2026). A model holds pure rules over its own data (`SocialAccount::isIdentity()`); anything that asks a network lives in a service or an action (`ConnectionVerifier`, `DiscordClient`, the publishers) and writes the result back.

## Imports

- NEVER use inline class references (e.g., `\DB::listen`, `\Str::uuid()`). ALWAYS import classes at the top of the file with a `use` statement.
    - PHP: `use Illuminate\Support\Facades\DB;` then `DB::listen(...)`
    - TypeScript/Vue: `import { ref } from 'vue'` then `ref(...)`
- **A class declares every trait it relies on, including the ones another trait brings in** (owner decision November 2026), so reading the class shows all the traits behind it. `PostController` uses `RendersPublishPage`, whose `flashQueuedToast()` calls `flashSuccessWithLink()` from `FlashesToast`; the trait keeps its own `use FlashesToast`, and the controller declares it too: `use FlashesToast, RendersPublishPage;`. PHP accepts the same trait reaching a class twice. Code written before this rule moves to it when touched, not in a sweep.

## API Response Status Codes

- When returning JSON responses with explicit status codes, always use `Symfony\Component\HttpFoundation\Response` constants instead of magic numbers.
    - Example: `Response::HTTP_CREATED` instead of `201`, `Response::HTTP_NO_CONTENT` instead of `204`.

## String Interpolation

- When injecting variables into strings, prefer **double-quoted interpolation** with curly braces over concatenation with `.`.
    - PHP: `"workspace.{$workspace->id}"` instead of `'workspace.'.$workspace->id`.
    - Use curly braces `{}` even for simple variables to keep the boundary explicit and to allow object/array access without ambiguity.
    - Single quotes are still preferred when the string has no interpolation.

## External Service URLs

- NEVER hardcode third-party API hosts, OAuth endpoints, or per-platform service URLs (e.g. `https://api.x.com/2`, `https://www.linkedin.com/oauth/v2/accessToken`, `https://bsky.social`). They live in `config/trypost.php` under `platforms.<name>` with a matching `env(...)` default, so self-hosted users can override them and we have a single source of truth.
    - Production code: `config('trypost.platforms.linkedin.oauth_api').'/oauth/v2/accessToken'`, never the literal URL.
    - Tests: use the same `config(...)` value in `Http::fake([...])` — `Http::fake([config('trypost.platforms.x.api').'/oauth2/token' => ...])`. Tests with hardcoded URLs drift silently when the config changes.
    - Path/route segments after the host (e.g. `/oauth/v2/accessToken`, `/xrpc/com.atproto.server.refreshSession`) are part of the provider's protocol spec — those stay inline next to the call. Only the host comes from config.
    - **Exception — hosted-only services** (owner decision November 2026): a paid service with no self-hosted edition never changes host, so its URLs are not config. Affonso's API is `AffonsoClient::API_URL` and its pixel URL is written in `partials/affonso.blade.php`; only the program id, the secret key and the cookie duration are env (`services.affonso`).
    - Every such URL in `config/trypost.php` goes through its `$url(...)` closure, which drops a trailing slash, so a reader appends the path to `config(...)` and never trims or casts it (`ThirdPartyUrlConfigTest`). A new URL key uses `$url('ENV_NAME', 'https://…')`, not `env()`. A server stored on an account (`SocialAccount::bluesky_service`, `mastodon_instance`) is never trimmed either: Bluesky stores the config value and Mastodon trims the instance when it connects.

## Social Platform API Documentation (official sources)

**Always consult the official docs below before implementing or changing OAuth, publishing, deletion, rate-limit, or any other platform-specific behavior — never guess endpoints, scopes, rate limits, or capabilities from memory.** APIs shift over time; a behavior confirmed in a past session may no longer hold. One entry per social network we integrate with:

- **Facebook / Instagram / Threads (Meta)**: all three share the Graph API error format (`error.code`, `error.type`).
    - General error handling / codes 1, 2, 4, 17, 190: https://developers.facebook.com/docs/graph-api/guides/error-handling/
    - Rate limiting — Platform Rate Limits (app/user tokens, codes 4/17) vs. Business Use Case (BUC) Rate Limits (Page/system-user tokens, codes 80000–80014 — e.g. `80001` Pages API, `80002` Instagram Platform; BUC rejections come back as plain HTTP 400, not 429): https://developers.facebook.com/docs/graph-api/overview/rate-limiting/
    - Instagram content-publishing error codes: https://developers.facebook.com/docs/instagram-platform/instagram-graph-api/reference/error-codes/
    - Instagram media reference (incl. `DELETE`): https://developers.facebook.com/docs/instagram-platform/reference/instagram-media/
    - Threads API: https://developers.facebook.com/docs/threads — reuses the Graph API error format; no separate Threads-specific error code table exists. Delete posts (needs the separate `threads_delete` permission, 100 deletes/day/account): https://developers.facebook.com/docs/threads/posts/delete-posts/
    - Our `App\Services\Social\Meta\GraphError` (used by `ConnectionVerifier`'s verify/refresh calls) has the full rationale and code table in its class docblock — check there before changing transient-vs-confirmed-rejection classification.
    - `Facebook`/`InstagramFacebook` `SocialAccount`s use a Facebook Page access token (BUC-limited); `Instagram` (direct login) and `Threads` use a user access token (Platform Rate Limit-limited). This affects which rate-limit codes apply to which platform.
- **X (Twitter)**: API v2 — https://docs.x.com/x-api ; Post management (create/delete) — https://docs.x.com/x-api/posts/manage-tweets/introduction
- **LinkedIn**: Posts API (create/update/delete, member + organization) — https://learn.microsoft.com/en-us/linkedin/marketing/community-management/shares/posts-api (replaces the deprecated `ugcPosts` API)
- **Mastodon**: Statuses API — https://docs.joinmastodon.org/methods/statuses/
- **Pinterest**: API v5 reference — https://developers.pinterest.com/docs/api/v5/
- **YouTube**: Data API v3 — https://developers.google.com/youtube/v3/docs
- **TikTok**: Content Posting API — https://developers.tiktok.com/doc/content-posting-api-reference-direct-post — **no delete/unpublish endpoint exists**; a published post can only be removed manually inside the TikTok app
- **Bluesky / AT Protocol**: official lexicons — https://github.com/bluesky-social/atproto/tree/main/lexicons/com/atproto/repo ; HTTP API reference — https://docs.bsky.app
- **Discord**: Webhook resource (used for our webhook-based publishing) — https://docs.discord.com/developers/resources/webhook
- **Telegram**: Bot API — https://core.telegram.org/bots/api
- **Google Business**: Business Information API, Account Management API, Business Profile Performance API — https://developers.google.com/my-business/reference/rest ; legacy but still-active Local Posts v4 API (the only endpoint for creating/updating/deleting Local Posts) — https://developers.google.com/my-business/reference/rest/v4/accounts.locations.localPosts

## TryPost.it Documentation

- All our documentation to final user it's under https://docs.trypost.it

## X link pricing

X bills a post containing a URL at **$0.20** against **$0.015** for a plain post, and TryPost Cloud passes that price to the customer's wallet, so the text X receives is never rewritten.

- Link detection lives in `App\Services\Social\ContentSanitizer::containsXLink()`, read through `App\Support\Wallet\XPublishCost` to price each segment. A URL with `https://`, `http://` or `www.` is a link on sight; a **bare** host only counts when its last label is a delegated TLD (`App\Support\LinkTlds`, the IANA root zone), the one thing separating `acme.com` from `Node.js`. `README.md` and `backup.zip` count: X links them too and bills them.
- The composer mirrors the detection in `resources/js/lib/app/xLinks.ts`. The TLD list is not duplicated there: `HandleInertiaRequests::shareOnce()` shares `App\Support\LinkTlds::all()` as the `xLinkTlds` once prop to signed-in users while the wallet is on (`WalletBilling::isEnabled()`, `WALLET_ENABLED`), the only time the composer prices X posts. Keep it a once prop of its own. The prices travel the same way, as the `xPublishPrices` once prop (`App\Http\Resources\App\HandleInertiaRequests\XPublishPricesResource`, sent by `HandleInertiaRequests::xPublishPricingProps()` under the same condition): `xPostCost.ts` takes them as an argument and never copies a price into TypeScript. `XLinkDetectionParityTest` runs a shared corpus through both engines over the same list.
- The expression may not use lookbehind: Safari only understands it from 16.4, esbuild cannot transpile it, and a `SyntaxError` there takes down the whole chunk, so the character before a candidate URL is consumed instead.
- Character limits are measured against the **sanitized** content, the string the publisher sends (see Content limits), in both `App\Rules\ContentFitsPlatformLimits` (save/schedule) and the publish job. Keep the two in step.

## Wallet (X pass-through)

TryPost Cloud passes X's API cost to the customer at X's exact price, from a prepaid balance that belongs to the `Account` (`Account::wallet()`), shared by all its workspaces (owner decision December 2026). Nothing runs on credit: no balance, no X request. The wallet is generic (`operation` + `chargeable`), so metered AI can be charged from it later; only X is priced today.

- **Every account has a wallet** (owner decision December 2026): every account gets its wallet when it is created (`AccountObserver::created()`), and `php artisan wallets:create-missing` backfills the accounts created before that (`wallets.account_id` is unique). Nothing creates a wallet lazily: callers read `$account->wallet`. The balance, the ledger and taking or recording an auto top-up reservation are written under the row lock through `WalletLock::run()` (`App\Support\Wallet\WalletLock`); three writes stay outside it: the auto top-up settings, a plain update of their own columns (`UpdateWalletAutoTopUp`), and two conditional single-row updates, the low-balance email claim (`WarnWalletLowBalance`) and clearing a stale reservation (`ResolveStaleWalletAutoTopUp`, only while it is still the one it read). In tests, `WalletFactory` configures the account's existing wallet instead of adding a second one.
- **Money is integer micro-dollars** (`bigint`, 1 USD = 1,000,000), never float or `decimal`. Every conversion goes through `App\Support\Wallet\Micros` (`fromCents()`, `toCents()` which throws on a fraction of a cent, `fromDollars()`, `fromDecimalDollars()` for a validated decimal amount, `toWholeDollars()`, `toDollars()`, `format()`, `formatDollars()`, `formatBalance()`), mirrored by `currencyFromMicros()` in `resources/js/lib/money.ts` and kept equal by a parity test. A balance shown to a customer (billing page, composer and Insights warnings, emails) goes through `formatBalance()`: two decimals, rounded down (owner decision December 2026). Prices and costs keep their third decimal (`$0.015`), and the admin and the API keep the exact balance.
- **`App\Enums\Wallet\Operation` is the price table** (`priceMicros()`), pinned by `OperationTest`: a price change is a deliberate PR, and past rows keep the `unit_price_micros` they were charged at. Values are `provider.resource.action` (`x.post.create`, `x.post.create_with_link`, `x.post.read`, …), stored as is and never renamed; a new operation is a new case. The admin Quotas X estimate reads it too. Calls X does not price (media upload, status polls) are not charged, and the `/users/me` connection checks are absorbed.
- **`App\Actions\Wallet\RecordWalletEntry` is the only writer of a ledger row and of `wallets.balance_micros`**, inside a transaction holding the wallet's `lockForUpdate()` (it throws outside one). `wallet_transactions` is append-only: after insert only `settled_at` (with an X create's `x_post_id`, and an X read's `meta.x_resources`) and, before it, the stamps `unconfirmed_at`, `confirmed_missing_at` and `resent_at` are ever written, never cleared, through the model (never the query builder). `unconfirmed_at` is written once; `confirmed_missing_at` and `resent_at` only move forward: a confirmation after a resend X left unanswered stamps again, at least a second past the resend, and so does the resend after it, so `wasResent()` (resent at or after the last confirmation) always tells which came last. SQL never filters on `meta`: what the code selects by is a column (the segment an X charge pays for is `segment`), and `meta` holds the operation's data, read in PHP (an X read's paid ids today; an AI request's data later). `ChargeWallet`, `SettleWalletCharge`, `CreditWalletTopUp`, `ReverseWalletTopUp`, `ReconcileXCharges` and `Admin\Wallet\AdjustWallet` all go through it, inside `WalletLock::run($walletId, $work)`, the one way to take the wallet's lock: a transaction that retries deadlocks (`WalletLock::DEADLOCK_ATTEMPTS`).
- **Charge right before the request X bills, never earlier, never for one not sent.** `ChargeWallet::execute()` takes the money under the lock (or throws `InsufficientBalanceException` and dispatches `CheckWalletBalance`), and the charge is born unsettled. The publisher or collector then only hands the outcome to `SettleWalletCharge` (the action in `App\Actions\Wallet`, queued on `wallet` by the job of the same name): an HTTP error refunds in full, a read that returned fewer resources refunds the difference, no response refunds a read and keeps a write (stamped `unconfirmed_at`), since X may have billed it. A read holds the most it may cost (a discovery page is 100 posts, $0.50), so its charge checks no balance: `SettleWalletCharge` queues `CheckWalletBalance` once the rest is refunded, and the card is never charged for money that is coming back. A refused X create is settled in place (the publisher calls the action directly), so the next attempt pays again. TryPost never takes a loss: when in doubt, a write charge stays.
- **X publishing** (`XPublisher`, its wallet bookkeeping in the `ChargesXWrites` concern, the mirror of the collectors' `ChargesXReads`): before the first request, `ChargeWallet::assertCovers()` checks the balance covers every segment still to send (`PriceUnpaidXPost::execute()`, which counts again the alt text of media uploaded by an earlier attempt: only X tells, as the post goes out, whether it still has that media or it is uploaded and its alt text paid again) without debiting; short, the post fails with `ErrorCategory::InsufficientBalance` (`posts.errors.x.insufficient_balance`), not retried, and nothing goes out. Each segment is charged before its `POST /2/tweets` as `x.post.create_with_link` when its sanitized text holds an X link (see "X link pricing"), else `x.post.create`; alt text is charged per image, and an alt text the balance no longer covers when its charge is taken is left out while the post still goes out.
    - A charge is keyed by `ChargeKey::forXCreate()`: `x-post:{post}:{segment}:{hash}`, plus the parent tweet id for a reply, so an edited segment or a reply under a new parent is a new charge. A key whose charge still holds money is reused only for a create confirmed missing on X; any other repeat is charged again as the next `attempt` of the same key (`unique(idempotency_key, attempt)`), so the attempts of a key are read by the exact key in `attempt` order, never with a `LIKE`.
    - Before each create, `x_create_pending` (segment, hash, key) is written in `error_context` under the charge's own lock (`ChargeWallet::execute()`'s `whileLocked`), so `WalletLock` stays the one owner of the transaction; the response replaces it with the segment's checkpoint. A create that never reached X (cURL could not resolve or connect, `App\Support\Http\NeverSentRequest`, shared with the X Inbox writes) is refunded, its marker cleared, and the post retried (`PlatformUnavailableException`); an alt text that never reached X is refunded the same way. A timeout, a 5xx, a 408 or a 2xx without an id leaves it set: the post fails with `posts.errors.x.post_unconfirmed` and every attempt refuses that segment until an operator checks X (an older checkpoint of that segment under another hash never answers the marker: `PublishCheckpoint::xCheckpointedId()`, also read by `ReconcileXCharges`) and retries with `network_checked` (`RetryCheck::XPost`; admin Failed posts, or `posts:retry`). `RetryFailedPost` then stamps the kept charge `confirmed_missing_at` (`ChargeWallet::markChargesConfirmedMissing()`), the retry reuses it so the customer pays once, and sending it stamps it `resent_at`; a second confirmation after that resend counts again, so reconcile refunds a create X never got.
- **`wallets:reconcile`** (`ReconcileWallets`, hourly) settles what the queue missed in place, after a 60-minute grace (`ReconcileXCharges::GRACE_MINUTES`), through `ReconcileXCharges`, which calls the `SettleWalletCharge` action directly: an unsettled read is refunded; a write is kept, except a create that is refunded when it was confirmed missing and not resent, or when its post exists, does not own the live segment and never went unanswered (a refusal whose settlement was lost); a create still held by its pending marker waits, unless it was confirmed missing and its post failed again before sending it: no job holds it then, so it is refunded and the next retry pays again (`SettleWalletCharge` drops that refund when a retry resent the create meanwhile). It back-charges, as an `adjustment` (`ChargeKey::forXReconciled()`, `x-post-reconciled:{post}:{segment}`, may go negative), X segments TryPost published in the last 7 days that no charge pays for, only a segment that went through the charging path (it has an X create charge of its own, refunded or not: a segment sent before the wallet existed or while `WALLET_ENABLED` was off has none and is never charged, even in a thread whose other segments were charged); the query keeps only posts with a charged segment left unpaid (fewer segments with an unrefunded X create charge than with any: `WalletTransaction::scopeXPostCreateCharges()`) before any text is sanitized. It then checks every wallet with a transaction in the last two hours (`ReconcileWallets::VERIFY_WINDOW_HOURS`; the run is hourly, so each window overlaps the one before; nothing is kept between runs) with `VerifyWalletLedger`: `failedChecks()` (balance = sum of the rows, each `balance_after_micros` follows the one before, refunds within their charge) logs a mismatch with `Log::error`; nothing is fixed automatically. The admin user's billing card (`BuildWallet`) reads the wallet and its rows under `WalletLock::run()`, so a charge committed meanwhile never shows as a mismatch, and shows a mismatch of the sum only, with the checks that failed alongside it.
- **Only an account with a Stripe subscription adds funds** (owner decision December 2026): `AccountPolicy::topUpWallet` is the one rule for a user (the owner, and `Account::hasActiveSubscription()`: `subscribed('default')`, active or trialing on Stripe with a card), and the jobs, which have no user, read `hasActiveSubscription()`; the no-card generic trial (`onGenericTrial()`) and an ended subscription cannot. It refuses the top-up (`StoreWalletTopUpRequest`, `billing.wallet.subscription_required` on `amount`), turning auto top-up on (`UpdateWalletAutoTopUpRequest`; turning it off still works) and every off-session charge: `Wallet::isAutoTopUpDue()` is false, a reservation not yet sent to Stripe is dropped by the job and by `ResolveStaleWalletAutoTopUp` without failing auto top-up or emailing, and the setting stays on, so auto top-up starts again on its own once the account subscribes. The Balance tab shows the prompt with **Subscribe now** (the same Checkout as the Plan tab) instead of Add funds and hides auto top-up (`wallet.can_top_up`); `walletStatus.can_top_up` is false and `needs_subscription` true for the owner, so the composer's X balance warning points to the Plan tab instead of Add funds (members keep the copy that names the owner). The emails that ask to add funds (low balance, posts at risk, X post blocked) are not sent to such an account.
- **Top-up** (`StartWalletTopUp`, billing page Balance tab): Stripe Checkout in `payment` mode, cards only, whole dollars of credit $10–$1,000, `setup_future_usage = off_session` so the card is saved for auto top-up. Stripe fees are absorbed (owner decision December 2026). The metadata (`WalletStripeMetadata::for()`) carries the account, the credit in micros, the type, the actor and what the card is charged (`trypost_wallet_payment_currency`, `trypost_wallet_payment_amount` in minor units, `trypost_wallet_rate`); the credit is always dollars and always comes from the micros, never from Stripe's total.
    - **Reais (owner decision December 2026):** the Stripe account is Brazilian and declines a Brazilian card charged in dollars, so a top-up is charged in the account's currency (`ResolveWalletTopUpCurrency`: its latest paid local `Invoice`, else its Stripe customer's `currency`, else USD) and an auto top-up in the currency its saved card paid in (`wallets.auto_top_up_currency`, written when a top-up saves the card). In reais the customer still picks dollars; the card payment is `App\Dto\Wallet\TopUpPayment`: the cents times Stripe's rate, rounded up to the currency's minor unit, no markup. The rate has one owner, `App\Services\Wallet\ExchangeRate::fromDollars($currency)`, which takes the currency to quote and is null for dollars (Stripe's FX Quotes API, a preview the stable stripe-php has no service for, asked through `Cashier::stripe()->rawRequest()` with the preview `Stripe-Version` and `lock_duration=none`, reading `base_rate`; a rate outside the currency's own range, `Currency::isPlausibleRateFromDollars()` (1–20 for reais), is no rate; cached 15 minutes per currency, a failure for a minute). Nothing in the flow names reais: charging in another currency is a `Currency` case with its range, never a second rate class. Its `STRIPE_VERSION` is a preview version: bump it when Stripe retires it, or every top-up in reais is refused. Without a rate the Checkout is refused (`billing.wallet.add_funds.rate_unavailable`), an auto top-up is retried like a passing Stripe error, never failed, and the unfunded-posts warning does not count an auto top-up outside dollars as cover. The rate is asked before the wallet row is locked; when a reservation in flight ends before the lock and a new top-up is due, the rate is asked then and the wallet locked again. Rendering the billing page never calls Stripe, and the Add funds dialog shows dollars only (owner decision December 2026): the customer sees the reais on Stripe Checkout, which is quoted through `TopUpPayment::quote()` when it starts. The top-up's ledger row keeps the card payment in `meta.payment`; the admin ledger shows US dollars only.
    - **Paid as quoted:** a session or PaymentIntent is credited only when it is paid in the quoted currency and amount (`WalletStripeMetadata::isPaidAsQuoted()` / `isChargedAsQuoted()`); Adaptive Pricing never converts a wallet session on this account. An auto top-up `ResolveStaleWalletAutoTopUp` finds succeeded but charged other than quoted is not credited either: its reservation stays, so no other auto top-up charges the card, and it is logged with `Log::error`.
    - `StripeWalletListener` queues `ProcessWalletStripeEvent` and fails the webhook when it cannot (Stripe resends); the listener drops what is not a wallet event (`concernsWallet()`), so the job does not check it again. A paid top-up is credited through `CreditWalletTopUp::forStripePayment()`, by the job and by `ResolveStaleWalletAutoTopUp` alike. `CreditWalletTopUp` credits once per PaymentIntent (checked under the lock). Refunds and lost disputes debit the top-up's share as an `adjustment` (`ReverseWalletTopUp`, which takes the payment's metadata like `forStripePayment()` and finds a payment's reversals by `reversed_payment_intent_id`), reading the charge from Stripe at that moment (the event's total may predate a refund that failed since), the two capped together at the top-up's credit, even when they arrive before it is credited. A refund that fails or is canceled (`charge.refund.updated`) gives back what the refunds took above the charge's new `amount_refunded`, once per refund (`ReverseWalletTopUp::restoreUndoneCardRefund()`), so a later refund is debited again. A lost dispute also turns auto top-up off (`auto_top_up_failed_at`, no email); saving the form turns it back on.
- **Every top-up gets a Stripe invoice** (owner decision December 2026), with the top-up's metadata, so `SyncStripeInvoice` stores it with `kind = wallet` (`App\Enums\Invoice\Kind`; every other invoice is `subscription`), and admin revenue counts it as `RevenueKind::Wallet`. The invoice always comes before the payment and is never issued for a payment already made: finalizing one makes Stripe open a second payment, which shows as Canceled in the Stripe dashboard. A top-up through Checkout gets it from Stripe (`invoice_creation` in `StartWalletTopUp`), already paid. An auto top-up is charged through it (`IssueWalletAutoTopUpInvoice`, then `ChargeWalletAutoTopUp`): invoice, item, finalize, the wallet metadata on the invoice's own PaymentIntent (so the same webhook credits it), then `invoices/pay` with the saved card, off-session. A retry repeats the attempt's idempotency keys and reads the invoice again, so it resumes the same one. A refused card voids it, the one case that shows a Canceled payment. Its `invoice.payment_failed` is never tracked as a failed subscription payment (`StripeBillingSignalListener`). **Exception:** moving to a cheaper plan leaves a subscription credit on the Stripe customer (not the wallet's balance), and Stripe takes it off any invoice, so when the draft's `amount_due` is not the quoted amount, it is deleted and the card is charged directly, without an invoice: the whole top-up is paid, the credit stays for the subscription, and that top-up is missing from Payments and from revenue. `SyncInvoice` may read an invoice while Stripe has it locked by these writes; it waits and tries again.
- **The billing page's Payments tab reads the local `invoices` table** (owner decision December 2026), never Stripe: `ListAccountPayments` (paid invoices of the account, newest first, config page size, a `payments` scroll prop sent only while the tab is open, `LoadsTabProps::tabScrollProps()`), each with its kind (Subscription or Balance top-up). Its link (`app.billing.invoices.show`, `InvoicePolicy::view` (another account's invoice is a 404) and `manageBilling` on its account) asks Stripe (`FindHostedInvoiceUrl`) for the invoice's hosted page (`hosted_invoice_url`, where the customer sees the payment and downloads the PDF) and redirects there; an invoice Stripe no longer has is a 404, and any other Stripe error sends the owner back to the Payments tab with `billing.payments.invoice_unavailable`. The Balance tab shows no history of its own; the ledger stays for the admin (`BuildWallet`).
- **Stripe events to enable** on each environment's webhook (`StripeWalletListener::events()`, added to `cashier.webhook.events`): `checkout.session.completed`, `payment_intent.succeeded`, `payment_intent.payment_failed`, `charge.refunded`, `charge.refund.updated`, `charge.dispute.closed`. Without them top-ups never credit.
- **Auto top-up** ("below $A add $B", optional monthly limit; threshold ≥ $5, amount ≥ $10, which may be under the threshold (owner decision December 2026, as on X): a balance still under the threshold after a top-up charges the card again at the next debit, one at a time, until it is over it; limit ≥ amount) needs a card saved by a Checkout top-up. `CheckWalletBalance` (which emails a low balance through `WarnWalletLowBalance`; queued after every debit `RecordWalletEntry::execute()` writes, after a read is settled, and after a refused charge; never after a Stripe refund or lost dispute, which `ReverseWalletTopUp` writes through `withoutBalanceCheck()`, so a card is never charged again for money its holder took back, nor after an admin adjustment, which `AdjustWallet` writes the same way) starts `TopUpWalletAutomatically` (below the threshold, or after a charge refused for balance while the balance is still below that charge's cost, checked again under the wallet lock (`CheckWalletBalance` and `TopUpWalletAutomatically` carry `refusedCostMicros`, `Wallet::isAutoTopUpDue()`), always within the monthly limit; both jobs are unique per wallet, refused or not, so one shortfall never queues two top-ups; off-session payment of the top-up's own invoice with the saved card, Stripe idempotency keys per attempt `wallet-auto-top-up:{wallet}:{attempt}` (`:invoice`, `:invoice-item`), one in flight at a time; the charge, in reais at the rate of that moment, is stored with the reservation in `auto_top_up_pending_payment`, with the card it reserved, so a retry or `ResolveStaleWalletAutoTopUp` sends the identical request; installments stay off). The monthly limit counts this month in the owner's time zone, the pending top-up included (`Wallet::autoTopUpMonthTotalMicros()`); reaching it skips the charge and emails once. Only a permanent refusal (card declined, needs authentication, card or customer gone) turns auto top-up off with `auto_top_up_failed_at` and an email (`FailWalletAutoTopUp`); a rate limit or any passing Stripe error is retried. An attempt left in flight is resolved hourly by `CheckStaleWalletAutoTopUps` (`ResolveStaleWalletAutoTopUp`): after an hour it is settled from Stripe, asked again under the same key, or, once 23 hours old (Stripe forgets keys at 24), failed instead of risking a second charge. Saving the form clears the failure.
- **The balance is never refunded** (owner decision December 2026): what is left when the account is deleted is lost, and the owner is told so in the dialog that confirms the deletion (`ShowBalanceLostWithAccount`).
- **Only the account owner** (`AccountPolicy::manageBilling`, and `topUpWallet` for funds) funds the wallet, edits auto top-up and turns X analytics on or off; others see who can.
- **X analytics is opt-in per channel**, off by default for every X channel (`social_accounts.x_analytics_enabled_at`, `SocialAccount::isAnalyticsEnabled()`, toggled by `UpdateChannelXAnalytics`). The one authoritative check is where the money is spent: `ChargesXReads::chargedRead()` (charge, send and settle in one step) throws `AnalyticsCollectionException::skipped()` when it is off or the balance cannot cover the read, which ends the job quietly. The dispatch paths filter with `SocialAccount::scopeCollectingAnalytics()` (connected, and `analyticsEnabled()`) only to stop creating work. Turning it on the first time imports the channel's latest posts once, with one metrics read each (owner decision December 2026): the usual backfill, capped at `X_PUBLICATION_BACKFILL_LIMIT` (50), whose state (`analytics_sync_states`, per X account and workspace, kept through off/on and a reconnect) is what says it was done, so it never repeats and resumes from its cursor when the balance or the switch stopped it. `AnalyticsSyncState::isFinishedForGood()` says it is over; a refused or failed import is refunded, charges nothing and runs again (the next turn on, credit or nightly discovery). When X refuses the saved cursor it restarts below the oldest post it read (`published_before`), never from the top. Its price covers one metrics read per imported post, so those posts are not read again at the scheduled ages (`AnalyticsPublication::scopeReadMoreThanOnce()`). With the wallet on, discovery starts right after the newest post it saw, without the overlap other channels re-read, so a channel that publishes nothing pays nothing. The posts published while it was off are never read (`UpdateChannelXAnalytics::skipTimeOff()` moves discovery to now, and `AnalyticsPublication::scopeDueForFirstRead()`, the one rule for a first metrics read, takes only posts since `x_analytics_enabled_at` or inside the range the import reached). The estimate names the import's cost, one post read per imported post (the first metrics read the same UTC day is refunded, its post being already paid that day), while `HasPendingXHistory` says it would still run (`XAnalyticsEstimateResource`), and an import the balance or the switch stopped is reported as paused, never as running (`BuildWorkspaceAnalyticsReport::isImportOnHold()`). Turning it on locks the account row, so a second request to turn it on is a no-op. Off, the follower finalizer (`FinalizeAccountDailySnapshots`) carries nothing forward for the channel. Off stops every X read of the channel (metrics, followers, discovery, poll results, deleted-on-network detection); stored numbers stay.
- **X Insights start as soon as they are funded** (owner decision December 2026). The daily reads run at night, so two paths read a channel at once, through `QueueXReads` (the history import while it is unfinished, through `BootstrapAccountAnalytics`, which also queues the first metrics read of posts that missed theirs, and the channel's `CollectAccountDailySnapshot` for today, only while the balance covers one follower read, `Wallet::covers(Operation::XUserRead)`, and the channel has no follower snapshot for today, so it is never charged twice in a day): turning Insights on (`UpdateChannelXAnalytics`, after its transaction) and money landing in the wallet (a top-up or auto top-up in `CreditWalletTopUp`, a positive admin adjustment in `AdjustWallet`, a restored credit in `ReverseWalletTopUp::restoreUndoneCardRefund()`), which queues `QueueXReadsAfterCredit` on `analytics`, unique per account and UTC day until it runs, for every X channel of the account with Insights on. Those are the credit sites on purpose, not `RecordWalletEntry`: a refund of a failed read must never queue the read again. With Insights on and the balance short of one follower read (of the import's smallest page, five posts, while it is unfinished), the channel's Insights page and its settings switch (`XChannelSwitch`, shared with the X Inbox switch) show `XBalanceWarning` (the `xReadsUnfunded` prop, decided on the server, false off X or with the wallet off; `channels.x_analytics.unfunded.*`; the X Inbox's is `xInboxUnfunded`), with Add funds for the owner, Subscribe now for an owner without a subscription and the owner's name for everyone else, read from `walletStatus` like the composer's X warning (`useXChannelSwitchBalance`) and read again on window focus while it shows (`useBalanceReloadOnFocus`).
- **The X Inbox is charged like the rest of X** (owner decision December 2026), per channel and off until the owner turns it on (`social_accounts.x_inbox_enabled_at`, `UpdateChannelXInbox`; see `.ai/rules/inbox.md`). Reads (`x.post.read`, `x.dm_event.read`) hold the most a page may cost and keep only what X returned that the wallet had not paid for that UTC day, so a re-read is refunded. The record is the charge itself: settling a read writes the ids it paid for and the UTC day the read was sent in its `meta.x_resources` (`{type, ids, day}`, `XBilledResourceType`), in the same update as `settled_at`, and the ids already paid are those of the wallet's settled read charges recorded under that day (`App\Support\Wallet\XBilledResources`, read and settled under one wallet lock by `ChargeXRead::send()`; the query selects by wallet, operation and a window from a minute before the day, since a charge is held just before its read, and `meta` is read in PHP). A cache per wallet, type and day (`wallet:{id}:x-paid:{type}:{date}`, plain arrays, expiring at the end of that day) holds the ids known and when they were read; each read still takes the charges settled since then, and the cache is written only after the settlement commits, so losing it, reading it stale or the cache failing (a failed read counts as empty, a failed write is skipped) never charges twice. The record is shared with the X Insights post reads (`ChargesXReads::chargedPostRead()`: metrics, threads and discovery pages), so a post read by both the same UTC day is paid once, counted on the UTC day the read was sent. A balance short of the hold skips the read and marks the sync as waiting for funds (`sync_error = SyncError::Unfunded`); a page that fails after others were read, whatever stopped it, keeps those and the cursor where it was, and the failure is recorded unless it is the balance or a limit; a reconnect's backfill keeps the stored cursor; money landing makes only the syncs waiting for funds due again (`QueueXReadsAfterCredit`), never one waiting on a rate limit or a failure backoff. Replies and direct messages are charged right before they go out (`x.post.create`, `x.post.create_with_link`, `x.dm.create`): a refusal or a request that never left is refunded, an unanswered one, or one that fails after its request may have left (storing it, the worker dying), keeps the charge and the message fails as unconfirmed with no retry (`RetryOutboundInboxMessage`), since a retry would send and bill it again. `AssertXInboxWrite` refuses a send with the Inbox off or the balance short before it is queued, and the driver checks both again.
- **The app reads the balance through the shared `walletStatus` prop** (`ShowWalletStatus::forPage()`, read on every page), never `wallet`: the billing page's own `wallet` prop would shadow it. It drives the composer's X card, the Inbox reply box, the direct message composer and the X Insights and X Inbox switch balance notices only: there is no app-wide balance banner (owner decision December 2026). The card never shows the post's cost: it only prices the post to know whether the balance covers it (`xPostCost.ts` over the `xPublishPrices` once prop, kept equal to `XPublishCost` by a parity test that hands it the server's prices) and shows an amber warning when the balance cannot cover it, naming the balance but not the cost, with "Add funds" for the owner. While it shows, the composer reads `walletStatus` again on window focus and every 10 seconds (`useXPublishBalance`, partial reloads). Stripe Checkout returns a top-up to the Balance tab with `?topped_up=1` (`WalletBilling::topUpReturnUrl()`, the `returnedFromTopUp` prop), which reads `wallet` and `walletStatus` every 3 seconds until the balance changes, for a minute at most (`useWalletTopUpReturn`). The warning only disables **Publish now**, and a collapsed card counts it as an issue only while Publish now is picked: a scheduled post may be funded, or topped up automatically, before it goes out.
- **Retry** (`RetryPostForUser`, `app.posts.retry.store`, `PostPolicy::retry`): the one way a user sends a failed post again, the same on every network, from its card or the details dialog (`RetryPostButton`, `can_retry`), for anyone who may publish directly in the workspace. Which failures qualify is one rule, `ErrorCategory::isRetryableByUser()`; today `InsufficientBalance`, which sent nothing to X, or only the live part of a thread, which the retry resumes from its checkpoint (the `wallet-posts-blocked` email points there), after a fresh balance check (`PriceUnpaidXPost::executeIfBilled()`, none off X or with the wallet off), and `ChannelOverPlan`, a post held back on a channel past a legacy plan's cap. The post must also pass `RetryFailedPost` (retryable, no check pending, not held by a block): `canRetry()` reads the block once, before the balance check, and the retry then runs `RetryFailedPost::executeUnblocked()`. Every other failure keeps the duplicate-only rule; a new category that a user may retry is one line in that `match`.
- **Emails** (Maizzle, all locales, to the account owner, always sent): `wallet-topped-up`, `wallet-auto-topped-up`, `wallet-auto-top-up-failed`, `wallet-auto-top-up-limit-reached`, `wallet-low-balance` (below $5 or the auto top-up threshold, whichever is higher (`Wallet::isBelowLowBalance()`), once until a top-up, or an adjustment that adds money (an admin credit, a restored credit) and lifts the balance back over that line (`RecordWalletEntry`); a refund of a usage charge never re-arms it, never for a wallet that was never credited), `wallet-posts-at-risk` (`WarnXPostsAtRisk`, hourly, through `WarnOwnerOfXPostsAtRisk`: X posts of the next 24 hours the balance cannot cover, unless an auto top-up already in flight, or due because the balance is under its threshold, funds them within its monthly limit (`Wallet::autoTopUpWouldCover()`), at most once a day per account; the cost covers every post of the window, and the email lists only the posts not warned about yet, so each post is listed once; the queued email lists only those still scheduled when it is sent, and is dropped when none is) and `wallet-posts-blocked` (`SendWalletPostsBlockedDigest`, one per account per hour, listing the posts that failed in that hour: the digest is queued for the hour of the post's `publication_updated_at`, and an hour already sent is never sent again (`Cache::add`), even when a late post queues another digest for it). A post blocked for balance before anything went out sends `wallet-posts-blocked` instead of `post-publish-failed` (`FinalizePostPublication::notify()`, `BalanceBlock::stoppedBeforeSending()`), except on an account without an active subscription (the no-card trial, a cancelled plan): it cannot add funds, so the digest stays silent and the members get `post-publish-failed`; a thread blocked after its first post is live keeps the category for Retry (which resumes it) but emails its members as a failed post and stays out of `wallet-posts-blocked`.
- **Admin**: the user's billing card shows the wallet, its ledger and the integrity check (`BuildWallet`). An adjustment (credit or debit with a reason, `AdjustWallet`) carries an idempotency key from the form, so a double submit records it once, and goes to the activity log.
- **API and MCP read only:** `GET /api/balance` and `get-balance-tool`, open to whoever holds a workspace token (workspace admins). Top-up stays on the web. Publishing through the API or MCP is charged and blocked by the same publisher. Neither exposes micros (owner decision December 2026): `BalanceResource` returns `balance` (US dollars, `Micros::toDollars()`), `balance_formatted` (`Micros::format()`) and `auto_top_up` with `threshold`, `amount` and `monthly_limit` in whole dollars; the ledger stays in micros, converted only on output. With the wallet off `get-balance-tool` is not registered (`shouldRegister()`), so it is missing from `tools/list` and cannot be called.
    - The post preview (`PostPreviewer`, behind `preview-post-tool` and `GET /api/posts/{post}/preview`) returns `x_cost`: what sending the post to X still costs, in US dollars (`PriceUnpaidXPost::executeIfBilled()` through `Micros::toDollars()`, the number the publisher checks the balance against), null off X, with the wallet off, and for a post that can no longer go out (published, or failed for anything but the balance or the daily posting limit, which can go out again). Each post writing tool says, in its own description, that an X post is paid when it goes out and where to check its cost.
    - The accounts list (`Api\SocialAccountResource`, the API and `list-social-accounts-tool`) returns `analytics_enabled` (`SocialAccount::isAnalyticsEnabled()`); each analytics tool explains it in its own description. No MCP description names a price.
- **On or off:** the wallet has its own switch, `WALLET_ENABLED` (`trypost.wallet.enabled`), off by default (owner decision December 2026): TryPost Cloud turns it on, and a self-hosted install that never sets it publishes to X for free. It is never derived from `trypost.self_hosted`, and it is Cloud only: the balance tab lives on the billing page, which a self-hosted install does not have. `App\Support\Wallet\WalletBilling::isEnabled()` is the only read of the switch. Off, nothing is charged or blocked, X analytics is always on, the wallet routes 404 (`EnsureWalletEnabled`), the wallet schedules never run (`->when(WalletBilling::isEnabled(...))` in `routes/console.php`) and no wallet UI shows. The check sits at those entry points and in what still runs with the wallet off: `ChargeWallet::execute()`, `assertCovers()` and `affordableQuantity()` (called by the X publisher and collectors), `ChargesXWrites::startChargingWrites()` (so an X publish prices nothing), `PriceUnpaidXPost::executeIfBilled()` (retry, post preview), the pages and payloads that show the wallet (`ShowWalletStatus`, `ShowBalanceLostWithAccount`, `HandleInertiaRequests::xPublishPricingProps()`, `BillingController`, the admin `BuildWallet` and the Quotas "Charged vs X" comparison, not sent while it is off, `comparesCharges`), `SocialAccount` (X analytics always on, X reads not billed) and `GetBalanceTool::shouldRegister()`. Code only the wallet or its schedules reach (`ReconcileXCharges`, `CheckWalletBalance`, `TopUpWalletAutomatically`, `WarnXPostsAtRisk`, …) does not check it again. Never read the switch anywhere else.
- **Every money path is tested on the whole ledger** (owner decision December 2026): a test that charges, refunds, credits or reverses money asserts the wallet balance after, the transaction rows (operation, amount, refunds) and that the ledger holds (`walletLedgerFailedChecks($wallet)` is `[]`), never only the post's or the payment's status. Fund the wallet through a ledger row (`fundWalletThroughLedger()`), not by writing `balance_micros`, so the check can pass. A new charged request, X outcome or Stripe event ships with that test for each of its outcomes (sent, refused, never sent, unanswered, out of funds), and a fix ships with one that fails without it. The scenarios already pinned are those of `tests/Feature/App/Wallet`; a money bug found later means a scenario was missing there.

## Legacy queued-job compatibility (TryPost 2.0 deploy)

Jobs, mails and broadcasts queued by the pre-2.0 `main` release are still in the queues when 2.0 is deployed, and a worker that cannot unserialize one fails it. These classes exist only so those payloads finish:

- `App\Enums\Notification\Channel` (`SendNotification` payloads from main).
- `App\Enums\Notification\Type::PostReady` and `Type::MentionedInComment`.
- `App\Events\NotificationCreated`, `App\Events\PostCommentCreated`, `App\Events\Ai\PostCreationReady` and `App\Events\Ai\PostMediaRegenerated` (queued broadcasts that finish without broadcasting).
- `App\Mail\MentionedInComment` (dropped without sending).

No new code may use them. The two `Type` cases never appear in a user-facing list (preferences UI, validation rules, `cases()` iteration) and `User::wantsEmailFor()` answers `false` for them; `tests/Feature/App/Jobs/LegacyQueuedPayloadsTest.php` covers both. Remove all of it one release after 2.0, once the queues hold no main-era payloads.

## Git

- NEVER add `Co-Authored-By` lines to commit messages.
- NEVER commit, push, or open PRs unless explicitly asked by the user.
- Always create a new branch for feature work before making changes.
- **Exception — TryPost 2.0:** while the checked-out branch is `codex/independent-social-posts`, every change belongs to TryPost 2.0 and stays on that branch. Do not create new branches or worktrees for features, fixes or follow-ups there. This exception ends when that branch is merged into `main`; from then on the rule above applies again.

## Issues and pull requests (contributors and their agents)

Most issues and pull requests reach this repository through someone's coding agent. These rules hold for every agent working for someone outside the `trypostit` organization, and the release notes rule for everyone; `CONTRIBUTING.md` is the full version, and the `Contribution policy` and `Release notes` workflows enforce it.

- **Check what you may send first** (`CONTRIBUTING.md`, "What you can send"). A bug fix, a small improvement that changes no behavior, a translation or docs may go straight to a pull request. A new feature, a new network or post type, a behavior change, a new dependency, a migration, or a change to the REST API, MCP, webhooks, OAuth scopes or billing needs an issue with the `approved` label first. Without one, stop and tell the person to open a feature request; never open the pull request anyway.
- **An issue follows its form even when it is not opened in the browser.** `gh issue create` and the API skip the form, so write the body with every field of `.github/ISSUE_TEMPLATE/bug_report.yml` or `feature_request.yml` as a `### <label>` heading, in its order, with a real answer under each required one and the required checkboxes as `- [x] <label>`. An issue without them is closed by the workflow. A vulnerability never goes in an issue: `SECURITY.md`.
- **Titles follow one pattern, for everyone, maintainers included.**
    - An issue title starts with its type, `[Bug]: `, `[Feature]: ` or `[Task]: ` (work a maintainer plans), and the issue gets the same issue type (`gh api -X PATCH repos/trypostit/trypost/issues/<number> -f type=Bug`). After it comes one sentence in the user's words: for a bug, what goes wrong and where (`[Bug]: A LinkedIn video post fails after two minutes of processing`); for a feature, what the user wants to do (`[Feature]: Choose who can see a Mastodon post`); for a task, the work (`[Task]: Move the LinkedIn API to version 202611`).
    - A pull request title is one imperative sentence that says what the user can do now or what stops going wrong (`Let users choose who can see a Mastodon post`, `Retry a LinkedIn video that is still processing`). No `fix:`, `feat:` or `chore(...)` prefix, no class or file names, no issue number, about 70 characters at most. It becomes the squash commit and the line of the GitHub release.
- **A pull request body is `.github/PULL_REQUEST_TEMPLATE.md`, every section filled** or removed where the template says so, with `Closes #<number>` for the issue it closes. Report the checks you ran (the narrowest tests, Pint, ESLint); CI runs the rest.
- **Every pull request writes its release notes**, maintainers' included: `changelog.d/<branch>.md` as `changelog.d/README.md` describes, for every change a user can see. A pull request with nothing a user sees gets the `no-changelog` label instead (`gh pr create --label no-changelog`); the `Release notes` check fails without one or the other. Someone outside the organization cannot add labels, so they ask a maintainer.
- **What you post shows under the person's GitHub account.** Write as them, do not state a decision they did not make, and never include tokens, `.env` values, private URLs or personal data in an issue, a pull request, a log or a screenshot.

## Repurpose account health

A repurpose depends on social accounts it does not own the lifecycle of. Three
decisions govern how it reacts, and each exists because the obvious alternative
was tried and was wrong.

- **A destination is only checked for tenancy.** There is no switched-off
  state: an account is either in the workspace or it is not.
  `ActivateRepurpose::assertDestinationsPublishable()` requires **one** usable
  destination, not all of them, and the destination rule in the repurpose
  FormRequests carries only the `workspace_id` clause — that is tenancy, not
  health. `ProcessRepurposeItem` skips a destination that no longer resolves in
  the workspace. The `source_social_account_id` rules stay strict: a source
  genuinely must work.
- **`repurposes.paused_reason` is not UI copy.** NULL means the user paused it.
  Its only two jobs are deciding the watermark on resume (a system pause starts
  from `now()`, a user pause keeps its place) and deciding whether the system may
  auto-resume. Banners derive from current account health instead, so they can
  say "ready to resume" once the cause is fixed. **Never clear it in
  `UpdateRepurpose`** — that destroys the record that the pause was systemic, and
  the next Resume replays the entire backlog.
- **Source and destination are deliberately asymmetric.** A dead source stops the
  automation; a dead destination keeps flowing to the publisher, which fails the
  post visibly and lets the user retry it after reconnecting. Skipping a
  destination at job time would be permanent for that item, since items are never
  retried.

`RepurposeAccountSync` runs from `SocialAccountObserver` and must never throw:
`deleting` runs inside `$account->delete()`, and `persistIdentity()` wraps a
reconnect in a transaction, so an exception there would 500 a disconnect or roll
back a reconnect. It reads account health **from the database**, not from the
model it was handed — strict mode exempts recently-created models from the
missing-attribute exception, so an attribute absent from the factory read back
as `null` and silently skipped auto-resume.

No email is sent when a repurpose stops. `markAsTokenExpired()` and
`VerifyWorkspaceConnections` already email about the account, and reconnecting is
what auto-resumes the repurpose; deleting an account is
something the user just did, so the flash on the accounts page reports the count
instead.

`VerifyWorkspaceConnections` is the **only** thing that promotes an account back
to `Connected`, because it does so after a real `verify()` call. A successful
token refresh is not that proof — the refresh token being valid says nothing
about whether publishing still works — so `RefreshSocialToken` must not promote,
even though it would let a paused repurpose resume sooner.
