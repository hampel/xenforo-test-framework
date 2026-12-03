# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## What this package is

`hampel/xenforo-test-framework` is a PHPUnit test framework for **XenForo add-ons**. It is a
library, not an application: add-on developers `require-dev` it, copy the `tests/` scaffold and
`phpunit.xml` into their add-on, and run PHPUnit from the add-on root inside a working XenForo
installation.

It ships two distinct things:

- **`src/`** — the framework itself, namespaced `Hampel\Testing\` (PSR-4, the only autoloaded code).
- **`tests/`** — a **template that is copied into consuming add-ons**, namespaced `Tests\`. It is
  not this package's own test suite and is not autoloaded. `tests/TestCase.php` is the one file
  add-on authors edit and own, so a change to it is a **breaking change** that must be called out
  in `CHANGELOG.md` and `UPGRADING.md` with merge instructions. **Keep that file to declarations** —
  a release cannot update a copied file, which is why the boot lives in
  `Hampel\Testing\TestCase::createApplication()` rather than in the scaffold.

## There is no runnable test suite here

`./vendor/bin/phpunit` in this repository fails with `Class "Tests\TestCase" not found`, by design:
the scaffold needs a XenForo install above it (`$rootDir` points at the forum root) and a `Tests\`
autoload mapping that only the consuming add-on provides. **Do not "fix" this** by making `tests/`
autoloadable or rewriting it — that would break the copy-into-your-addon contract. (The
`autoload-dev` entry in `composer.json` is for `integration/`, below, and does not cover `tests/`.)

### There IS an integration suite — `integration/`

It is this package's own, not the scaffold, and it is export-ignored so it never reaches a
consumer. It boots a real XenForo application, so it needs a forum:

```bash
XF_ROOT=/srv/www/myforum composer integration
```

Without `XF_ROOT`, or with one that has no `src/XF.php`, every test **skips** and the run exits 0.
It does not run in CI, because XenForo's source is licensed and a public workflow cannot fetch it.

Two things in there are load-bearing and easy to undo by accident:

- **`$addonsToLoad = ['None/None']`** loads no add-ons at all. An empty array loads *every*
  installed add-on, and any that ship their own PHPUnit and Mockery then collide with this
  package's, failing tests with expectation counts of zero.

  **Listeners are filtered by `App::setup()`, and the ordering is load-bearing.** It installs the
  filtered extension *before* calling `parent::setup()`, because `XF\App::setup()` fires
  `app_setup` as its last step. Do not move that call after `parent::setup()`, and do not rely on
  filtering `addon.composer` instead — add-on classes also load through XenForo's own autoloader.
  `integration/AddOnIsolationTest.php` fails if this regresses.
- **`TestCase` hands PHPUnit back its error and exception handlers** in teardown. `XF::start()`
  installs its own and never removes them, which would mark every XF-booting test risky. Don't
  remove that restoration without turning `failOnRisky` off in both configs at the same time.

  While a test is running, XenForo's handler is what a deprecation meets, not PHPUnit's:
  `E_USER_DEPRECATED` arrives as an `ErrorException` and fails the test outright, whether or not
  `failOnDeprecation` is set. Adding a `<source>` element does not change this.

  **Read the exit status, and capture it without a pipe** — `vendor/bin/phpunit; echo $?`. A
  failing run can still print `OK, but there were issues!`, and `phpunit | tail` reports `tail`'s
  status.

### One command for the three checks

```bash
XF_ROOT=/srv/www/myforum composer check
```

Style, then PHPStan, then the integration suite; Composer stops at the first failure.
`check:lowest` stays out of it, since it installs a second dependency tree.

### Before a release, run the suite at the declared floor

```bash
XF_ROOT=/srv/www/myforum composer check:lowest
```

It copies the working tree to a temporary directory, resolves every dependency at the bottom of its
constraint, and runs the integration suite there, leaving this tree's `vendor/` alone.

The CI `lowest` job only proves the declared constraints *resolve*, since CI has no forum. A
constraint can resolve and still fail at runtime, so run this before tagging.

### One tree holds one PHPUnit, and the package supports four

```bash
XF_ROOT=/srv/www/myforum composer check:phpunit -- '^12.0'
XF_ROOT=/srv/www/myforum PHP=php8.3 composer check:phpunit -- '^11.0'
```

`composer update` installs the newest PHPUnit the PHP it ran on allows: 13 on PHP 8.4 and later,
12 on 8.3. This copies the working tree, resolves the PHPUnit line named, optionally with another
PHP binary, and runs the integration suite there. Before a release, run it for each major that
`composer check` and `check:lowest` did not cover.

### And on a forum of its own, where nothing skips

```bash
XF_ZIP=/path/to/xenforo_2.3.x_full.zip composer check:sandbox
```

It builds a disposable XenForo in Docker with XenForo's own command line tool
([xenforo-ltd/cli](https://github.com/xenforo-ltd/cli), `xf` unless `XF_CLI` names it), installs
the fixture add-on from `integration/sandbox/`, runs the suite inside the container against that
forum, and removes the lot. It needs Docker, that tool and a full XenForo zip.

**A few tests need an add-on on the forum to have anything to assert on**: an `app_setup`
listener, a class extension on a pre-2.3 class name, a template modification that applies and one
that is disabled. On the forum `XF_ROOT` names they use whatever is installed and skip when there
is none. The fixture add-on supplies each, so this run passes `--fail-on-skipped`: **a new test
that skips here needs the fixture extended, not the flag removed.**

The fixture ships `_data/` alone and is copied into the forum, never mounted, so installing it
cannot write to this tree. Do not install it on a forum other suites use.

**`XF_ZIP` can name any XenForo 2.3 release, and 2.3.0 is the floor worth running before a
release:**

```bash
XF_ZIP=/path/to/xenforo_2.3.0_full.zip PHP=php8.3 composer check:sandbox
```

XenForo 2.3.0 does not start on PHP 8.4 or later, and this tree's `vendor/` was resolved for the
PHP on the path. `PHP` names another binary: the script copies the working tree, resolves it with
that PHP (which on 8.3 means PHPUnit 12), runs the forum on the same PHP and the suite from the
copy, and leaves this tree alone. Four things differ on 2.3.0, and the tests that meet them say
so: 2.3.0 does not mask `E_DEPRECATED`; its error logger writes nothing from the command
line; it adds the `Controller` suffix to a class name whether or not that class exists; and its
`src/utf8.php` cannot be required twice, so a consumer's own `\XF::start()` is a fatal error.

**Check a change to the fakes against the integration suite.** Their defects are invisible to
PHPStan.

Verification against a consuming add-on, when that is what you need:

```bash
cd /srv/www/<forum>/src/addons/<Vendor>/<AddonId>
./vendor/bin/phpunit                              # whole suite
./vendor/bin/phpunit --testsuite Unit
./vendor/bin/phpunit tests/Unit/SomeTest.php      # one file
./vendor/bin/phpunit --filter test_name           # one test
```

### PHPStan

PHPStan needs a XenForo install to analyse against — almost every class here extends one of XF's,
and the source is licensed and not on Packagist. So the forum root comes from the environment:

```bash
XF_ROOT=/srv/www/myforum composer generate   # once per forum, and again after a XenForo upgrade
XF_ROOT=/srv/www/myforum composer analyse
```

`phpstan.neon.dist` is committed and expands `%env.XF_ROOT%`; copy it to `phpstan.neon`
(gitignored) to hard-code your own path. The scan of the forum comes from
`hampel/xenforo-phpstan`, which also types XenForo's container shortcuts. `generate` writes what
it needs to know about the install into the forum's `internal_data/phpstan/`, and a set written
for another XenForo version is refused with the command to rerun. The committed level is 4; keep
it clean.

The three `instanceof` guards after `repository('XF:...')` are reported as always true, because
the shortcut is typed, and are kept under scoped `ignoreErrors` entries rather than removed: the
type is the extension's claim about the install, and the guard turns an undefined-method fatal
on a forum that resolves the identifier to something else into a named error.

**`extension.neon` at the root is shipped to consumers**, and is the one PHPStan fragment this
package publishes: a return-type extension under `src/PHPStan/` that types `makeEntity()` and
`createEntity()` from the entity name, through `hampel/xenforo-phpstan`'s `ShortcutTypes` service.
That is a dependency on a class in a `0.x` package, coordinated with that package: a signature
change there is a minor there and a move here. The fragment is included from `phpstan.neon.dist` so
this package's own analysis exercises it, which is why four entity guards after `makeEntity()` sit
under scoped ignores beside the three repository ones. `integration/PhpStanEntityHelpersTest.php`
runs PHPStan over a marked fixture and asserts what a consumer's analysis reports.

### Do not add the dependency checks

`composer-require-checker` and a dev-free PHPStan run can never be green here, and are deliberately
absent. Every symbol they report is undeclarable rather than undeclared:

- `XF\*` and XenForo's global helpers come from XenForo itself, which is not on Packagist.
- `GuzzleHttp\*`, `League\Flysystem\*` and `Symfony\Component\Mailer\*` are supplied by the
  **forum's** vendor directory. Declaring them would install a second copy alongside the forum's.
- `Carbon\*` is optional and is in `suggest`.

A whitelist would have to grow with every XenForo class the code starts using. The extensions the
checker would catch are already guaranteed by XenForo's own requirements. PHPStan, reading
XenForo's source, covers the same ground.

### `league/flysystem` is pinned to 1.x on purpose

`swapFs()` swaps an in-memory adapter into the filesystem the forum supplies, so the version here
has to be the version XenForo bundles - 2.3 ships flysystem 1.x, and a 2.x or 3.x adapter cannot be
mounted alongside it. Hence `league/flysystem-memory: ^1.0` in `require-dev`, the `conflict` on
`>=2.0`, and `league/flysystem: ^1.1.4`, whose floor is above a remote-code-execution advisory
affecting `<1.1.4`.

`composer outdated` therefore shows both as majors behind, permanently. **The pin comes off when
XenForo bundles a newer flysystem**, which 2.3 does not; a new XenForo line is where to look.

`config.policy.advisories.ignore-id` carries one advisory for the same reason - CVE-2026-102601
affects every flysystem up to 3.35.2 and is fixed in 3.36.0, which this package cannot take while
the forum supplies 1.x. Composer blocks an affected package at resolve time, so without the entry
nothing here installs at all.

## Version compatibility is the release axis

Each major line targets one XenForo version, and `master` is always the current line — 5.x today.
3.x, 4.x and 5.x all target XF 2.3; 3.x is for PHP 8.1 and 8.2. The README's compatibility table is
the published statement of this.

Maintenance happens on a branch per line — `1.x`, `3.x`, `4.x` — and nothing merges back to
`master`. A XenForo point release can break the framework, since it subclasses XenForo internals;
the fix is a new tag on the matching branch, never a runtime version check.

## Architecture

Boot path: `Hampel\Testing\TestCase::setUpBeforeClass()` calls `\XF::start()` once per process,
on the real path of the default of the test class's `$rootDir` (XenForo builds every path from
its root, and its own entry points start it on an absolute one). Each test's `createApplication()` then requires
`{$rootDir}/src/XF.php`, repeats the steps of `\XF::start()` apart from two, and calls
`\XF::setupApp(Hampel\Testing\App::class, ['xf-addons' => $this->addonsToLoad])`.
It is an ordinary method; a consumer's own `CreatesApplication` trait still overrides it, because a
trait method beats an inherited one. `integration/LegacyCreatesApplicationTest.php` pins that.

**`\XF::start()` must not run inside a test.** `XF::standardizeEnvironment()` closes every open
output buffer, PHPUnit's among them, and from PHPUnit 13.2 a test that closes it is risky even
when another is opened in its place. So the per-test boot skips that call and the require of
`src/utf8.php` (which XenForo 2.3.0 cannot survive twice), and puts back the four settings
`standardizeEnvironment()` made as the first start left them: PHPUnit lowers `error_reporting` for
the length of a test, and without the restore XenForo's handler never sees a template error. It
also unregisters the `phar` stream wrapper again, which a test may have restored.

Three kinds of test class still start XenForo inside a test: a consumer's own
`createApplication()` calling `\XF::start()`, a `setUpBeforeClass()` that skips the parent's, and
`#[RunTestsInSeparateProcesses]`, where PHPUnit calls `setUpBeforeClass()` inside the test (the
early start sees a buffer with a handler of its own there and leaves the start to the test's
boot). `refreshApplication()` puts the closed buffers back for those.

**Putting PHPUnit's buffer back reads two of PHPUnit's private properties**
(`phpunitOutputBuffer()`): the `OutputBuffer` object on `PHPUnit\Framework\TestCase` and its
level, so that the buffer is restarted through `OutputBuffer::start()`, the only restart 13.2 and
later do not report. When either is not there to read, a plain buffer is opened instead, which is
all an earlier PHPUnit needs. **A later PHPUnit that moves them makes those three risky again,
and nothing else**: each is a probe that `integration/` runs in a process of its own, where
`failOnRisky` fails the run, so the suite says so on the first PHPUnit that does it.

**The harness hands its root over** (`integration/TestCase::setUpBeforeClass()`), because it comes
from the environment. The path a consumer takes, the declared default, is exercised only by
`test_a_suite_that_declares_its_root_is_started_from_the_declaration`.

`Hampel\Testing\App` extends `XF\App` to make the container usable from PHPUnit — it forces the CLI
class type with a `public` default, allows manual jobs, and makes `run()` throw. Its `setup()`
implements **add-on isolation**: when `$addonsToLoad` is non-empty, it filters `addon.composer` down
to those ids and installs the filtered `extension` before `parent::setup()`.
`TestCase::setUp()` throws if `$addonsToLoad` is set but the application was booted without it, and
again if the list would **extend a class the run has already resolved** — the widening half of the
cache below, which is order-dependent and otherwise silent.

Everything else works by **swapping container keys**. `Concerns\InteractsWithContainer::swap()` is
the primitive; `mock()`/`spy()`/`mockFactory()`/`mockService()` wrap it with Mockery. `swap()` also
accepts `[$subcontainerKeyOrObject, $key]` to reach into an `XF\SubContainer\AbstractSubContainer`.

### A swap does not reach anything already built from the key — decache the consumer

`XF\Container::set()` clears the cache for **its own key only**. A resolved entry constructed from
that key keeps the value it was handed, so it never sees the swap: the fake is installed, nothing
consults it, and the test fails as though the code under test were wrong. Assume any new fake has
this problem until a test shows otherwise.

| swap | held by value in | fixed by |
|---|---|---|
| `client`, `clientUntrusted` | `reader`, `metadataFetcher` | `decache('reader')`, `decache('metadataFetcher')` |
| `mailer.transport`, `config['enableMailQueue']` | `mailer` | `decache('mailer')` |
| `config['fsAdapters'][…]` | `fs` | `decache('fs')` |
| the visitor's admin permissions | `navigation.admin` | `setAppClassType()` and `renderReplyPage()` decache it |

- **A second fake of the same thing in one test** has the same problem. Every fake wants a
  `test_a_second_fake_replaces_the_first`.
- **For the filesystem it is worse than a silent pass**: an un-decached `swapFs()` returns the real
  adapter, and the test writes to the forum's `data/` directory.
  `integration/FilesystemResolveOrderTest` covers it and cleans up after itself.

To find the consumer: grep XenForo's `App.php` for the key you are swapping and see which other
container closure reads it.

`Hampel\Testing\TestCase` composes the `Concerns\*` traits and drives the lifecycle:

- `setUpBeforeClass()` → `\XF::start()`, once per process, with XenForo's two handlers popped
  afterwards so that they belong to no test.
- `setUp()` → `refreshApplication()` (which puts back any output buffer the boot closed), the
  add-on isolation check, the widening check, disable the auto job runner, then
  `setUpTraits()`.
- **`setUpTraits()` is an explicit allow-list**, matched by trait name via
  `UsesReflection::classUsesRecursive()`. Only EntityManager, Language, Options, Routes, Time and
  Visitor get a `setUp*()` call, plus `UsesDatabaseTransactions`, which is opt-in per test class and
  not composed into `TestCase`. A new concern needing per-test setup must be registered there or its
  hook never runs. Anything that must happen before `app_setup` fires belongs in `App::setup()`, not
  in a hook.
- `tearDown()` closes the DB connection (unless mocked), destroys `\XF::$app` by reflection
  (`UsesReflection::destroyProperty()`), closes Mockery and resets Carbon.

The `src/` classes outside `Concerns/` are the fakes and subclasses that get swapped in — `Error`,
`Logger`, `DataRegistry`, `SimpleCache`, `Job\Manager`, `Mail\TestTransport`,
`Mvc\Entity\Manager`, `Extension`. Two are worth knowing before touching:

- **`Extension`** keeps `static` extension, inverse-extension and class-alias maps that deliberately
  **persist across tests in a run**, so a class is not re-extended for every test. Do not make them
  instance state. `Extension::forAddOns()` must key class extensions by
  `\XF::getClassForAlias($from_class)`, as XenForo 2.3's own cache builder does.

  **`$globalExtensionsApplied` records the extension set each resolution was made with, and has to
  stay in lockstep with `$globalExtensionMap`.** It is what `extensionsThatCannotApply()` compares a
  later list against. A record left behind after its resolution is cleared makes that check refuse a
  class that is about to be resolved afresh, which fails every test in a class for nothing — so
  every `unset()` of a map entry unsets the record beside it.
- **`Job\Manager` and `Mail\TestTransport`** track queued jobs / sent mail in memory for the
  corresponding `assert*` helpers. Mail queueing is switched off rather than faked, so everything
  goes through `TestTransport`. `enableMailQueue` is a **config.php value, not an option**.

Naming convention across the concerns: `fakes*()` installs an in-memory implementation with
assertion helpers, `mock*()` installs a Mockery double, `set*()` mutates state that is restored in
teardown, and `create*Fixture()` writes real rows a test needs and relies on the transaction to
undo them.

### `InteractsWithNodes` suppresses a rebuild, and both halves are load-bearing

Saving an `XF:Node` the ordinary way schedules a nested-set rebuild and enqueues `permissionRebuild`
on **every insert** - the breadcrumb field is empty on an insert, and `_fillInsertDefaults()` puts
every defaulted column in `_newValues`, so both of the behaviour's rebuild conditions are true. The
rebuild writes every row in `xf_node`, which inside a test's transaction locks the forum's whole
node tree. **The values it writes are usually identical, so comparing values reports nothing wrong;
the cost is the write.**

Two things follow, and neither is cosmetic:

- **`rebuildCache` off means nothing computes `lft`, `rgt`, `depth` or `breadcrumb_data`**, so the
  helper sets all four with `setTrusted()`. A node left with `lft` 0 is not a tree member.
- **The ranges have to be tight.** `Node::hasChildren()` is `(rgt - lft) > 1`, so a range wider than
  the node needs makes a childless node claim children. That is why `createNodeFixture()` refuses a
  parent and `createNodeTreeFixture()` exists: a child is numbered inside its parent, and the
  parent's range is not known until its children are numbered, so a tree can only be numbered in
  one pass.

`integration/NodeFixturesTest.php` pins both. It never saves a node the ordinary way - on a shared
forum that would lock every node row for the length of the test - so the controls recorded in the
commit are what show its assertions discriminate.

### An assertion that passes because the thing is absent

This package's recurring defect: a check that passes because what it tests is *missing*. Almost
everything here installs a fake, and a fake that fails to install produces a green test.

| the check | what made it pass |
|---|---|
| a test asserting on a mocked service | `mockService()` built an untyped double for a class that does not exist |
| a whole suite | a suite that collects no tests exits 0 — `failOnEmptyTestSuite` catches it |
| `hasPermission()` on a built user | every built user landed on the real guest permission combination |
| `hasAdminPermission()` on a built user | it inherited the test forum's own administrator record |
| `hasAdminPermission()` on a built user | its `user_id` was changed after building, so its relations reloaded from the forum |
| `assertReplyIsError($reply, 403)` | two different guards both deny with 403 |
| `assertDontSee($html, …)` | a template that cannot be found, or that fails, renders as an empty string |
| `assertDontSee($html, …)` | a rendered template had no `$xf`, so a block reading `$xf.options` did not render |

Rules that follow:

- **A helper that can return "nothing" must refuse instead of returning it** — as `renderTemplate()`
  does for a missing template and `mockService()` for a missing class.
- **Check every route to "nothing".** When something can return nothing, read what the upstream
  class does in its `catch`.
- **Every negative assertion needs a positive beside it**, in tests here and in DOCS examples.
- **When adding a fake, write `test_a_second_fake_replaces_the_first` and a test that fails
  without the fake.** PHPStan cannot catch this class of defect.
- **A control needs a subject that can exhibit the defect.** Reverting the code and watching the
  suite stay green proves nothing if the thing under test could not have shown the difference either
  way - `requireClassNotExtended()` was first controlled against a class nothing extends, where its
  correct and its broken resolution agree.
- **Check the order the subject was constructed in, because the natural order is the safe one.** A
  test gets written in the order its author is thinking in, and that order is usually the one that
  works - so a subject built after everything that acts on it cannot show a defect in how they
  interact. `test_a_second_fake_replaces_the_first` built its client after both fakes, in the test
  written for exactly that hazard. Vary the construction order, or say which one was tested.

**Every test starts with the error fake installed** (`refreshApplication()`), so a template error
or a logged exception is held for the test's assertions and nothing is written to the forum's
`xf_error_log`. A test that needs the forum's own logger calls `usesRealErrorLog()`. An assertion
that nothing reached `xf_error_log` is vacuous while the fake is installed, here and in a
consumer's suite: `integration/TemplateErrorLoggingTest.php` asserts both sides.

**The real logger writes nothing unless XenForo finds `install-lock.php` in internal-data**, and
`XF\Util\File::installLockExists()` keeps its first answer in a function static for the life of
the process. So `refreshApplication()` asks once, before any test can swap internal-data, and
decaches `fs` afterwards if asking built it; `usesRealErrorLog()` refuses when the answer is no.
Both are probes run in a process of their own, since the order of the first two tests is the
subject. **A probe for this must not call `installLockExists()` before the swap**: that is the
asking under test, and the probe then passes without the framework's.

## Documentation

- `README.md` — the tutorial: theory, installation, `build.json` cleanup, limitations.
- `DOCS.md` — the API reference, one `###` section per public helper.
- `TIPS.md` — writing testable code, and what to reach for instead of mocking XenForo. **The only
  copy.** The README carried these as its section 13 until 2026-10-15 and the two had drifted — the
  README's was missing four tips and still told a reader not to write feature tests, which 5.15.0
  made ordinary. Section 13 is now a link; do not restore the text there.
- `UPGRADING.md` — what a consumer must do, per version.

All are published. **A new or changed helper needs its `DOCS.md` section updated in the same
change**, and removed helpers stay listed struck-through with the removing version (see
`### ~~isolateAddon~~`). **Run every example as written before committing it.**

Published documents describe the package and how to use it. They do not record how a behaviour was
found, what earlier versions did, measurements, or the reasoning behind a decision — that belongs
in commit messages.

## CHANGELOG

Entries state what changed and, where something is required, what to do. No mechanism, provenance
or reasoning.

**Mark up identifiers with backticks** - `` `fakesMail()` ``, `` `TypeError` ``,
`` `enableMailQueue` ``. Releases are announced as BBCode posts on xenforo.com, converted
mechanically from this file, which can only mark up what the source marks up.

## Style

**`xenforo-ltd/xf-cs-fixer` decides style** — XenForo's own PHP-CS-Fixer configuration (PER-CS plus
their house rules). Run it before committing:

```bash
composer format          # apply
composer format:check    # report, changing nothing
```

That means tabs, Allman braces, and `<?php` on its own line with `namespace` below it. Do not
hand-tune formatting or add rule overrides.

**Neither check sees a docblock that has come adrift from its method.** Inserting a new docblock
above an existing one rather than replacing it leaves two stacked on the same method, and inserting
one at the wrong offset leaves the old one describing the method below it while its own is bare.
`format:check` reports placement not at all, and PHPStan has never flagged one. A closing `*/`
with an opening `/**` on the next line is the signature of both:

```bash
grep -n -A1 '^[[:space:]]*\*/$' src/Concerns/*.php | grep -B1 '/\*\*'
```
