# Upgrading

What you need to do to move an add-on's test suite from one release to the next, newest first.
Most releases need nothing beyond `composer update`. `CHANGELOG.md` lists everything that changed.

`tests/TestCase.php` is copied into your add-on, so a change to it has to be merged by hand.

## 5.47.1

Nothing to change unless a test starts failing. A mock from `mockEntity()`, and on XenForo 2.3.0
one from `mockRepository()`, was ignored when the code under test named the class in a different
way from the test. It is now used, so a test that passed on the real entity or repository can meet
a call the mock does not expect. Give the mock the expectations the code needs, or
remove it if the test never needed it.

## 5.47.0

`swapMailTransport()` is a new protected method on the test case. A helper of that name in your own
`tests/TestCase.php` or a trait it uses has to be compatible with it, or renamed:

```bash
grep -rnE 'function swapMailTransport\(' tests/
```

A test that swaps `mailer.transport` and decaches `mailer` itself goes on working, and can call
`swapMailTransport()` with its transport instead.

## 5.46.1

Nothing to do beyond the steps for 5.46.0, which now name one more case.

`usesRealErrorLog()` throws a `LogicException` where XenForo would write nothing because it finds
no `install-lock.php` in internal-data. A test that meets it writes that file to the internal-data
it uses before the call.

## 5.46.0

Every test now starts with the error fake installed. A constraint of `^5.0` or later already
allows this release, so the change arrives with a plain `composer update`. Three things to check:

```bash
grep -rnE 'xf_error_log|XF:ErrorLog' tests/
grep -rnE 'xf_error_log|XF:ErrorLog' --include='*.php' --exclude-dir=vendor --exclude-dir=tests .
grep -rnE 'function usesRealErrorLog\(' tests/
```

* **A test that reads `xf_error_log` to see what the code under test logged** calls
  `$this->usesRealErrorLog()` first. That includes a test asserting that nothing was written:
  with the fake installed it passes whatever the code does. A test that inserts its own rows into
  the table and reads them back needs no change.
* **So does a test of code that reads `xf_error_log` itself**, which the second grep finds: a
  command or check that logs a probe error and looks for its row, or compares the newest
  `error_id` before and after. The test may never name the table.
* **Code under test that acts on whether the error was logged** sees the fake's answer:
  `logException()` returns `false` from the fake. Call `usesRealErrorLog()` where the test depends
  on the forum's answer.
* Rename a `usesRealErrorLog()` of your own. `TestCase` now has a method of that name, and a
  differently declared one of the same name is a fatal at class load.

**A test that calls `usesRealErrorLog()` writes real rows to the forum's error log.** Put its
class under `UsesDatabaseTransactions`, or delete the rows it wrote.

Calls to `fakesErrors()` can stay. One made part-way through a test installs an empty fake, so
errors logged earlier in that test are no longer there to assert on; before, they were in the
forum's log.

## 5.45.4

Nothing to do.

## 5.45.3

Nothing to do. A test that relied on an earlier test having restored the `phar` stream wrapper
now starts without it, as it did before 5.44.0, and calls `stream_wrapper_restore('phar')`
itself.

## 5.45.2

Nothing to do. If a test makes a user with `makeEntity('XF:User')` and then sets its `user_id`,
that user reads its `Option`, `Profile`, `Privacy`, `Auth` and `Admin` relations from the forum's
user of that id, so the test can pass on one forum and fail on another. Where the code under
test reads any of them, build the user instead:

```php
$user = $this->buildVisitor(['user_id' => 42, 'username' => 'Alice']);
```

```bash
grep -rnE "setTrusted\(\s*['\"]user_id['\"]" tests/
```

## 5.45.1

Nothing to do, unless a test changes the `user_id` of a user it built with `actingAsMember()`,
`actingAsGuest()` or `buildVisitor()`. That test now stops with a `LogicException` naming both
ids. Give the id when building instead:

```php
$this->actingAsMember(['user_id' => 42]);
```

```bash
grep -rnE "setTrusted\(\s*['\"]user_id['\"]" tests/
```

A match on an entity from `makeEntity()` or `createEntity()` is unaffected.

## 5.45.0

Nothing to do, unless a test compares something with the relative root.
`\XF::getRootDirectory()` now returns the absolute path of the forum, where it used to return
`$rootDir` as declared (`'../../../..'`), so:

- a path built from `$this->rootDir` no longer equals one XenForo built; build the expected
  value from `\XF::getRootDirectory()`, or compare `realpath()` of both
- an assertion that the root does **not** appear in some output used to pass against the
  relative string whatever the output held, and now checks the real path

```bash
grep -rnE 'rootDir|getRootDirectory' tests/
```

A `tests/CreatesApplication.php` of your own that calls `\XF::start($this->rootDir)` keeps the
relative root. Pass `realpath($this->rootDir)` there for the same behaviour.

## 5.44.4

Nothing to do. The shipped `extension.neon` works with `hampel/xenforo-phpstan` `^0.11` and
`^1.0` alike; to move your add-on to the stable line, change its own constraint to `^1.0`.

## 5.44.3

Nothing to do, unless a test reads a property from what `setOptions()` returns
(`$this->setOptions([...])->boardTitle`): PHPStan now reports that as a property `ArrayObject`
does not have. Read it as an array offset, or from `$this->app()->options()`.

## 5.44.2

Nothing to do.

## 5.44.1

Nothing to do. On PHPUnit 13.2 and later, the three kinds of test class that 5.44.0 left risky
are no longer reported: a `tests/CreatesApplication.php` kept from an earlier version, a
`setUpBeforeClass()` that does not call the parent's, and `#[RunTestsInSeparateProcesses]`.

## 5.44.0

Nothing to do on PHPUnit 10.5, 11 or 12, unless one of your test classes declares
`setUpBeforeClass()` or a method named `startXenForoBeforeTheFirstTest()`:

```bash
grep -rnE 'function (setUpBeforeClass|startXenForoBeforeTheFirstTest)\(' tests/
```

* A `setUpBeforeClass()` of your own calls `parent::setUpBeforeClass()` first. `TestCase` now has
  one, which starts XenForo before the first test. Without the call your tests still run, each
  starting XenForo itself as before.
* Rename a `startXenForoBeforeTheFirstTest()` of your own. `TestCase` now has a method of that
  name, and a differently declared one of the same name is a fatal at class load.

**To move to PHPUnit 13**, which needs PHP 8.4.1, run `composer update` with `phpunit/phpunit`
allowed to reach `^13.0`, and take 5.44.1 or later with it. Composer resolves for
`config.platform.php` where your `composer.json` sets it, so with a pin below 8.4.1 the update
stays on PHPUnit 12, or fails when `^13.0` is the only line allowed. From 13.2 PHPUnit reports a
test as risky when XenForo is started inside it, and the shipped `phpunit.xml` fails the run on a
risky test. On 5.44.0 itself that applies to:

* a test class whose own `createApplication()` calls `\XF::start()` - usually a
  `tests/CreatesApplication.php` kept from an earlier version. Delete the file and its `use` line,
  or have the method call `parent::createApplication()`
* a test class whose `setUpBeforeClass()` does not call the parent's
* a test class given `#[RunTestsInSeparateProcesses]`

## 5.43.2

Nothing to do.

## 5.43.1

Nothing to do. A test that renders or dispatches two admin pages as administrators with different
permissions now gets each one's own navigation, so a `decache('navigation.admin')` added between
them can go.

## 5.43.0

Nothing to do, unless one of your test classes already defines a method named
`collectDeprecations()`, `assertNoDeprecations()` or `addOnDirectory()`. Rename it: `TestCase` now
has methods of those names, and a private or differently declared one of the same name is a fatal
at class load.

```bash
grep -rnE 'function (collectDeprecations|assertNoDeprecations|addOnDirectory)\(' tests/
```

## 5.42.0

Nothing to do. An add-on that extends a class from another add-on as an optional integration, and
could not use `assertAddOnClassExtensionsApply()` on a forum without that add-on, can now name
the class in the second argument.

## 5.41.9

Nothing to do. A check that each class `assertConsoleCommandsLoad()` returns is a `Command`,
written to satisfy PHPStan, is no longer needed.

## 5.41.8

Nothing to do. A helper written to assert the type of what `getHttpRequests()` or `getErrors()`
returns is no longer needed.

## 5.41.7

Nothing to do. A test given an explicit scope because the default `actingAsApiKey()` key was
refused on XenForo 2.3.0 can go back to the default.

## 5.41.6

Nothing to do.

## 5.41.5

Nothing you must do. If you analyse `tests/` with PHPStan, a callback given to one of the `assert*`
helpers that reads a key or calls a method its argument does not have is now reported. The mail
callbacks are given a `Symfony\Component\Mime\Email` and the HTTP ones a
`Psr\Http\Message\RequestInterface`.

## 5.41.4

Nothing you must do. If you analyse `tests/` with PHPStan:

- an ignore for `assign.propertyType` on a mock kept from `mock()` or `spy()` no longer matches
  and can be removed
- `mock()` or `spy()` given something other than a class name as its second argument, such as
  Mockery's `'alias:...'` form, is reported as `argument.type`. Call `\Mockery::mock()` and
  `swap()` for those
- using the result of `mockFactory()` or `mockService()` is reported. Neither has ever returned a
  value; set expectations in the closure

## 5.41.3

Nothing you must do. If you analyse `tests/` with PHPStan, two docblocks in your copy of
`tests/TestCase.php` are reported, the first from level 3 and the second from level 6. Change them
by hand:

```php
	 * @var string[] $addonsToLoad an array of XenForo addon ids to load
```

```php
	 * @param string $file
```

## 5.41.2

Nothing to do.

## 5.41.1

Nothing to do. `composer update` brings `mockery/mockery` to 1.6.10 or later, which is the new
floor.

## 5.41.0

Nothing to do, unless your suite overrides `createApplication()` - the `CreatesApplication` trait
the scaffold carried before 5.0 - and runs against a XenForo whose `src/utf8.php` has no
`function_exists()` guards. The second boot in a process now goes through `replayXenForoStart()`
when the file is unguarded, and an override of `createApplication()` that calls `\XF::start()`
itself bypasses that. Delete the override, or call `parent::createApplication()` from it.

```bash
grep -rn 'function createApplication' tests/
```

## 5.40.2

Nothing to do.

## 5.40.1

Nothing to do, unless a closure you pass to one of the mock helpers declares its parameter with
a class other than `Mockery\MockInterface`. PHPStan now reports it; drop the type, or use
`Mockery\MockInterface`.

```bash
grep -rnE '(mock|mockFactory|mockService|spy|mockDatabase|mockRepository|mockFinder|mockEntity|mockFs|mockRequest)\(.*function \([A-Za-z\\]+ \$' tests/
```

## 5.40.0

Nothing to do.

## 5.39.0

Nothing to do.

## 5.38.0

Nothing to do, unless one of your test classes already defines a method named
`renderReplyPage()`. Rename it: `TestCase` now has a method of that name, and a private one of the
same name is a fatal at class load.

```bash
grep -rn 'function renderReplyPage(' tests/
```

A test that ends in a deadlock, a lock wait that timed out or a row that changed since the
transaction read it is now followed in the run's output by a line naming the cause. 5.37.0 said
the error reached PHPUnit wrapped with the cause named; it did not, because PHPUnit records an
error before the test case can see it. The error is reported as it was thrown.

## 5.37.0

Nothing to do.

## 5.36.0

Nothing to do. To type the entities `makeEntity()` and `createEntity()` return under PHPStan,
include the shipped fragment in your `phpstan.neon` beside `hampel/xenforo-phpstan`'s, which
supplies what it needs:

```neon
includes:
    - vendor/hampel/xenforo-phpstan/extension.neon
    - vendor/hampel/xenforo-test-framework/extension.neon
```

With it included, an `instanceof` guard on an entity built from a short name is reported at level
4 as always true, because the type now says what the guard checked. The guard is redundant in a
test and can go.

## 5.35.0

Nothing to do, unless one of your test classes already defines a method named `runDeferred()`.
Rename it: `TestCase` now has a method of that name, and a private one of the same name is a fatal
at class load.

```bash
grep -rn 'function runDeferred(' tests/
```

A test that calls `\XF::triggerRunOnce()` itself keeps working. Replace the call with
`runDeferred()`: an exception in deferred work then fails the test instead of being logged with a
rollback, and XenForo's `autoJobRun` registry write stays out of the test's transaction. A test
that asserts on what the deferred work produces fails either way, on that assertion; the exception
decides the result only where nothing is asserted afterwards.

```bash
grep -rn 'triggerRunOnce' tests/
```

## 5.34.0

Nothing to do, unless one of your test classes already defines a method named
`createAdministratorFixture()` or `requireAdminPermissionsExist()`. Rename it: `TestCase` now has
methods of those names, and a private one of the same name is a fatal at class load.

```bash
grep -rnE 'function (createAdministratorFixture|requireAdminPermissionsExist)\(' tests/
```

**Re-copy `phpunit.xml`, or add its `<source>` block to yours**, if you want a coverage report:

```bash
cp vendor/hampel/xenforo-test-framework/phpunit.xml .
```

Without the block the suite runs as before; only `--coverage-text` and its siblings read it.

## 5.33.0

Nothing to do, unless one of your test classes already defines a method named
`assertTemplateModificationAppliedTimes()`, `assertAddOnTemplateModificationsApplyTimes()`,
`assertAddOnTemplateModificationFindsMatch()`, `addOnTemplateModificationArtifacts()` or
`assertReplyIsLoginRequired()`. Rename it: `TestCase` now has protected methods of those names,
and a private one of the same name is a fatal at class load.

```bash
grep -rnE 'function (assert(AddOn)?TemplateModifications?(Appl(ied|y)Times|FindsMatch)|addOnTemplateModificationArtifacts|assertReplyIsLoginRequired)\(' tests/
```

`assertExceptionNotLogged()` now refuses a count. It never accepted one - an int reached the
filter and failed as not callable - so no passing test changes.

## 5.32.0

Nothing to do. `createNodeTreeFixture()` takes an optional `key` per node, and a spec that names
none behaves as it did.

Two nodes sharing a title are no longer refused where their keys differ, and the refusal names the
key rather than the title. Two nodes with the same title and no keys are still refused, since a
key defaults to its node's title.

## 5.31.0

Nothing to do. If one of your test classes already defines a method named `renderWidgetHtml()`,
rename it: `TestCase` now has a protected method of that name, and a private one of the same name
is a fatal at class load.

```bash
grep -rnE 'function renderWidgetHtml\(' tests/
```

The name avoids `renderWidget()` deliberately, which is already taken in a consuming suite as a
private method - that would have been a fatal rather than something a grep could warn about.

Worth reaching for in place of a hand-written widget render. A test that asserts a widget renders
nothing cannot otherwise tell a widget that declined to show itself from one whose template has
been renamed, deleted or broken, because all four produce an empty string.

Those refusals reach only a render where the widget named a template, and a widget that declines
names none - so a decline test still wants the showing case rendered beside it.

## 5.30.1

Nothing to do unless a test passed `createThreadFixture()` a `user_id` of 0 and asserted on the
author it got: the thread's first post was attributed to user 1 and is now the guest's, and the
thread carries the `username` given rather than user 1's. A guest thread now needs a `username`,
and is refused without one rather than failing at the save.

```bash
grep -rnE "'user_id' *=> *0[^0-9]" tests/
```

That searches for the value rather than the call, because the usual spelling puts the array over
several lines and a grep for the call site then matches nothing. Most of what it finds will be
something else, so check each hit for the helper.

## 5.30.0

Nothing to do. If one of your test classes already defines a method named `createNodeFixture()`,
`createNodeTreeFixture()` or `createThreadFixture()`, rename it: `TestCase` now has protected
methods of those names, and a private one of the same name is a fatal at class load.

```bash
grep -rnE 'function (createNodeFixture|createNodeTreeFixture|createThreadFixture)\(' tests/
```

The names avoid `createNode()` and `createThread()` deliberately: both are already taken in
consuming suites, with signatures that are not compatible with an inherited method, so either would
have been a fatal rather than something a grep could warn about.

Worth replacing a hand-written node fixture with these. A node saved the ordinary way writes every
row in `xf_node`, so a suite that creates nodes is locking the forum's whole node tree for the
length of each test.

## 5.29.0

Nothing to do. If one of your test classes already defines a method named
`assertAddOnTemplateModificationsApply()`, `sideNavHtml()` or `sidebarHtml()`, rename it: `TestCase`
now has protected methods of those names, and a private one of the same name is a fatal at class
load.

```bash
grep -rnE 'function (assertAddOnTemplateModificationsApply|sideNavHtml|sidebarHtml)\(' tests/
```

Worth adding to a suite that isolates one add-on and owns template modifications, as a single test:

```php
$this->assertAddOnTemplateModificationsApply();
```

It exists so that a XenForo release changing a template your modification searches turns that into
a failure, rather than into markup that quietly stops being inserted - XenForo records such a
modification as `ok` with an apply count of zero.

`assertNoUnresolvedPhrases()` now searches the side navigation and the sidebar as well. That can
only find keys it could not see before, so it turns a passing assertion red where a phrase really
did fail to resolve inside `<xf:sidenav>` or `<xf:sidebar>`. No grep finds those: the condition is
in rendered output rather than at a call site.

## 5.28.0

Nothing to do. If one of your test classes already defines an `assertAddOnClassExtensionsApply()`
method, rename it: `TestCase` now has a protected method of that name.

```bash
grep -rnE 'function assertAddOnClassExtensionsApply\(' tests/
```

Worth adding to a suite that isolates one add-on, as a single test:

```php
$this->assertAddOnClassExtensionsApply();
```

It passes today. It exists so that a XenForo release which renames or removes a class one of your
extensions targets turns that into a failure rather than into code that quietly stops running.

## 5.27.0

Nothing to do. If one of your test classes already defines a `describeReply()` method, rename it:
`TestCase` now has a protected method of that name, where it was private before.

```bash
grep -rnE 'function describeReply\(' tests/
```

## 5.26.0

Nothing to do. This release adds protected methods to `TestCase`, and a test class that already
defines one of these names has to rename it - a trait method cannot be redeclared with a narrower
visibility or an incompatible signature without a fatal at class load.

```bash
grep -rnE 'function (getLoggedMessages|assertNothingLoggedContains|recordsLog|getLogRecorder|getLogRecords|assertLogged|assertNotLogged|assertNothingLogged|createTempDirectory|removeTempDirectories)\(' tests/
```

A read-only or auto-increment column passed to `makeEntity()`, `createEntity()` or
`createUserAccount()` is now refused by the framework rather than by XenForo, so the message names
the `setTrusted()` call to make instead of `forceSet`. Such a call already failed, so nothing goes
from passing to failing - but a test asserting on the old `InvalidArgumentException` now sees a
`LogicException`.

An array passed to `buildVisitor()` or `actingAsMember()` for a column XenForo stores as a string -
`secondary_group_ids` - is now encoded rather than reaching the entity as an array. The stored
string form is unchanged, so a suite passing either shape needs nothing.

## 5.25.0

**`assertNoUnresolvedPhrases()` now catches a phrase key that ends exactly at the prefix**, so a
suite that has one goes red where it used to pass. That is exposure rather than a regression: every
key XenForo structures for an add-on puts the add-on's own id last - `option.<optionId>`,
`option_group.<groupId>`, `permission.<permissionId>` - so if your id is your prefix, those keys
were never being checked.

**No grep finds the affected suites**, because the condition is in rendered output rather than in a
call site. Run the suite; the failure names the key.

**One new false positive comes with it, on the admin option page.** With development mode on,
XenForo displays each option's id as ordinary text, so a bare prefix over that page now reports
every option whose id is the prefix, whether or not its phrase resolved. Tell the two apart by
whether the phrase's text is on the page as well:

```php
// the phrase resolved - its text is there - so a report of its key is the option id
$this->assertSee($html, 'Hide signatures');
```

The remedy is to pass the keys rather than the prefix:

```php
$this->assertNoUnresolvedPhrases($html, [
	'option.myaddon_hide_signatures',
	'option_explain.myaddon_hide_signatures',
]);
```

The ids are displayed only in development mode, so a bare prefix over that page passes on an
install with development off and fails on one with it on - worth changing even where it is green
today.

**The key the failure names has changed shape.** A dotted segment in front of the prefix is now
part of it, so a failure reads `option_explain.myaddon_thing` where it used to read
`myaddon_thing`. A test asserting on the failure message itself wants the fuller string.

**If one of your test classes already defines a `followRedirect()` or `globalTemplateData()`
method, rename it**: `TestCase` now has protected methods of those names.

**A suite whose test classes declare different `$addonsToLoad` lists can go red**, where one class
names an add-on that extends a class another class has already resolved. That test class was
getting the extension only when it happened to run first; the rest of the time it exercised
XenForo's own class with the extension's methods missing, and failed somewhere inside XenForo with
a `Call to undefined method` - or passed, if nothing it asserted needed the extension. `setUp()`
now refuses instead, naming the class and the extension:

```text
    XF\Entity\User is not extended by XFRM\XF\Entity\User
```

**Declare one list for the whole suite**, in `tests/TestCase.php`, naming every add-on whose class
extensions or content types any of your tests reach:

```php
protected $addonsToLoad = ['MyVendor/MyAddOn', 'XFRM'];
```

Naming an add-on that vendors its own PHPUnit is the one case to think about: booting it registers
its Composer autoloader, which puts a second PHPUnit on XenForo's class loader. XenForo's own
add-ons do not, so `XFRM` and `XFMG` are free; a sibling of yours may. The README's section on
running a suite inside a forum has the symptoms.

A grep lists the declarations, and for most suites there should be exactly one:

```bash
grep -rn 'protected \$addonsToLoad' tests/
```

Running one such class on its own still passes, so the refusal is about the suite rather than
about that class. Only widening is refused - a list that cannot *remove* an extension already
resolved is unchanged, and `requireClassNotExtended()` is still what a test asserting on that uses.

**A command name carrying whitespace or braces is now refused**, so a suite running such a command
goes red. The command still runs on the command line, which is why nothing caught it: Symfony
validates a command name against colons and nothing else, so an argument placeholder written into
`setName()` is accepted. What it breaks is `cmd.php list`, which prints the name as written, and
reaching the command at all once a second one shares its prefix. Declare the arguments separately:

```php
$this->setName('myaddon:thing')
    ->addArgument('subject', InputArgument::REQUIRED);
```

A grep finds the names written as a literal:

```bash
grep -rnE "setName\(['\"][^'\"]*[{}[:space:]]" .
```

**It cannot find a name composed in `configure()`** - `setName('myaddon:' . $this->suffix())` - and
those are the ones most likely to be wrong, since no one place shows the finished string. Running
the suite is what finds them.

## 5.24.0

**Rendered templates now have a style, so a render can produce more markup than it did.** `$xf.style`
used to be null, and a core template calling a method on it rendered nothing for that block - so a
test asserting that block's markup is *absent* was passing because the block never rendered, and
that assertion now fails. It is the assertion that was wrong, not the render. A test that scoped
`assertNoTemplateErrors()` to avoid the `isVariationsEnabled` error can drop the scope.

**`assertNoUnresolvedPhrases()` searches displayed text rather than the whole markup**, so it no
longer reports a phrase key that appears only in an attribute - a field name, an id, a `for` or a
CSS class. That can only turn a failing assertion into a passing one. The one thing it stops
catching is a phrase that failed to resolve inside an attribute, such as a submit button's `value`;
assert on that one directly.

`assertExceptionLogged()` and `assertExceptionNotLogged()` renamed their second parameter from
`$callback` to `$filter`. **A positional call needs nothing** - the value, its forms and the
behaviour are all unchanged - so for nearly every suite this release is a `composer update`.

Only a call that passes the argument **by name** is affected, and it cannot fail quietly: PHP
refuses it with `Error: Unknown named parameter $callback`. To find them ahead of the failure:

```bash
grep -rnE 'assertException(Not)?Logged\([^)]*callback:' tests/
```

Change `callback:` to `filter:` in anything it lists.

## 5.23.0

Five refusals, each of which can only turn red a test that was already not checking what it looked
like it checked.

**A `REQUEST_METHOD` value in `$server` now throws, in `dispatch()`,
`dispatchWithoutCsrfToken()` and `callAction()`.** It never had any effect there - the method comes
from the `$method` argument - so a test passing one was sending a different method from the one it
named. Move the value to `$method`. A `GET` test that was passing `'POST'` this way becomes a real
`POST`, which reaches the CSRF check and the action behind it; use `dispatchWithoutCsrfToken()`
where sending no token is the point.

**Only those three helpers are affected, and a search for the key finds a pattern that must be
left alone.** Building an `XF\Http\Request` yourself and swapping it into the container is the
other way to give a controller or a service a request, and there `REQUEST_METHOD` in the server
array is exactly how the method gets set - `Request::getRequestMethod()` reads it. Such a test has no
`$method` argument to move the value to, and removing the key would leave it with no method at all:

```php
// untouched by this release - the key is load-bearing here
$this->swap('request', new Request($this->app()->inputFilterer(), [], [], [], [
    'REQUEST_METHOD' => 'POST',
]));
```

So `git grep -n REQUEST_METHOD tests/` answers the wrong question: on the suites checked here every
hit was that pattern and none was a case this refusal governs. What tells them apart is whether the
value is going to one of the three helpers. Run the suite - the refusal names the helper it came
from.

**`assertNoUnresolvedPhrases()` now reads the page parameters too.** A suite can go red here, and
the key it reports is a phrase that genuinely came out unresolved in a `<xf:title>`,
`<xf:description>`, `<xf:h1>` or `<xf:pageaction>` - somewhere the old call could not see. The
failure names the parameter it came from, since searching the HTML for that key will not find it.

**An empty value is refused by the output assertions.** `assertSee($html, '')` used to pass against
anything and `assertDontSee($html, '')` used to fail against anything, so a test reaching this was
asserting nothing either way. The usual cause is a value built from something that came back empty
itself, which is the thing worth looking at.

**Every assertion in `InteractsWithTemplates` now takes a failure message last**, which the five
output assertions did not take at all - so a third argument passed to `assertSeeText()` or
`assertDontSeeText()` was discarded in silence, and one passed to `assertSee()` became its
`$escape` flag, where a non-empty string is merely truthy and therefore the default. Both are now
refused rather than accepted:

* a string where `assertSee()`, `assertDontSee()` or `assertSeeInOrder()` take `$escape`;
* a bool where `assertSeeText()` or `assertDontSeeText()` take their message. Those two strip the
  markup before searching, so there is nothing for an escaping flag to do and they do not have one.

A test doing either was passing, and goes from passing to a `LogicException` naming the helper and
which argument is which. **A grep will not find these for you** - an expected value containing a
comma looks exactly like a third argument, and on the suites checked here every hit of that search
was one. Run the suite: both refusals name the assertion and the argument.

A message is prefixed to what the assertion found rather than replacing it, so nothing that a
failure used to say is lost by supplying one. `assertNoUnresolvedPhrases()` already took a message
and used to substitute it for the list of unresolved keys; it now prefixes it like the rest, so a
test of yours that supplies one will start seeing the keys as well.

## 5.22.0

Nothing to do, unless a test of yours installs a second `fakesHttp()` or `fakesHttpByUrl()` and the
code under test holds a client built under the first one - an add-on's sub-container is the usual
case. That second fake did nothing, so such a test was either failing with
`OutOfBoundsException: Mock queue is empty` or passing against responses the first fake supplied. It
now gets the responses it queued.

Where a test worked around this by queueing every response in one call, that still works. Each
`fakesHttp()` replaces the queue rather than adding to it, so remove the extra responses if you
split the calls up again.

## 5.19.0

If your development forum has the *Use full friendly URLs* option **on**, dispatches that were
answered with a redirect to their own canonical url now return the page. A test written around that
redirect - the board index is the clearest case - should assert the page instead.

Otherwise nothing to do, unless a test of yours asserts the url of a redirect from an `admin` or
`api` dispatch. Those urls were built by the public router, so they carried `index.php` and a route that
router does not know; they are now `admin.php` or `api.php` urls, as the forum itself produces. A
test asserting the old value was asserting the defect.

## 5.15.0

**If a test of yours asserts that a `POST` dispatch is refused, it will now see the controller's own
reply instead.** `dispatch()` sends a valid CSRF token for any non-GET, so the check passes. Use
`dispatchWithoutCsrfToken()` where the refusal is the point.

Such a test does not fail - it changes meaning, because a refusal it was getting from the CSRF check
now has to come from your own code. Every one is in this list:

```bash
git grep -nE "dispatch\(.*'POST'" -- tests/
```

Read each: if the assertion is a refusal, decide which layer you meant to be refusing.

**Then check your own testing notes.** A `TESTING.md`, a `CLAUDE.md` or a comment explaining why a
write path had to be tested through `callAction()` is now wrong, and prose does not fail a test the
way a stale assertion does.

And worth a grep even though nothing breaks: `assertReplyParam($reply, $key, 'some value')` has
always taken that third argument as a failure message, so it asserts only that the parameter exists.
If you have one of those, `assertReplyParamSame($reply, $key, $expected)` is what it meant.

A grep only finds the ones written as a literal. Where the value is a variable or a method call there
is nothing to match on, and the refusal added in 5.14.0 is what finds those - on the next run of the
test, with the helper named in the message.

## 5.14.0

Two changes can turn a passing test red, and in both cases the test was not asserting what it looked
like it was:

* a reply assertion given a value as its last argument now throws. `assertReplyParam($reply, $key,
  $value)` never compared that value - use `assertSame($expected, $this->replyParam($reply, $key))`.
* `mockFinder()` given a name that is not `Vendor:Name` shaped, or a finder class, now throws with
  that name in the message. Placeholder strings left in older suites are the usual cause.

## 5.13.1

Nothing to do, unless your add-on declares `league/flysystem-memory` for `swapFs()` and
`composer update` has started refusing to resolve it. The README's installation section has the two
lines your own `composer.json` needs.

## 5.13.0

**Re-copy `phpunit.xml`.** It no longer sets `failOnPhpunitDeprecation`: PHPUnit 10.5 has no such
attribute, so a suite running on it fails configuration validation, and `failOnWarning` turns that
warning into a failed run with every test passing.

If your suite is locked to a PHPUnit between 10.0 and 10.4, `composer update` will move it within
10.5 - the shipped `phpunit.xml` has always needed 10.5.

Otherwise nothing to do, unless a `callAction()` call of yours names your own extension of a controller - it is
now refused, with the class to name instead. Passing the class your add-on extends is equivalent and
order-independent, because XenForo resolves it to the most derived class.

## 5.12.0

Nothing to do, unless a transactional test of yours runs code that calls `rollbackAll()` - running a
failing job through the job manager is the common case. That test was leaving rows in the database;
it now fails. Test the method directly, or leave `UsesDatabaseTransactions` off that class and undo
its writes yourself.

## 5.11.0

Nothing to do, unless a test of yours added a class extension and a later test relied on it still
being applied. Each test that needs it now adds it - and if more than one does, extend a class no
other test resolves, because the same class cannot be extended twice in one run.

## 5.10.0

Nothing to do. A suite that was failing intermittently with
`Cannot declare class ... XFCP_... because the name is already in use` should stop.

`setStaticProperty()` now restores the original value after each test. A test that relied on a static
it set persisting into a later test will need to set it in both.

If one of your test classes already defines a `runConsoleCommand()` method, rename it.

## 5.9.0

Nothing to do. If one of your test classes already defines a `renderJsonReply()` method, rename it,
and if one overrides `dispatch()`, add the new trailing `$method = 'GET'` parameter to your
signature.

## 5.8.0

Nothing to do, with two things to know.

`makeEntity()` now throws when a value it was given did not land, rather than returning an entity
missing it. A test relying on the old silence will fail where the value is set; use `setTrusted()`
for a value XenForo's verifiers reject.

`dispatch()` and `callAction()` now fire `app_pub_setup`, `app_admin_setup` or `app_api_setup` for
the type being dispatched, so a listener of your own on those events runs during tests where it
previously did not.

If one of your test classes already defines a `setAppClassType()` method, rename it.

## 5.7.0

If one of your test classes already defines a `renderBbCode()` or `mockFind()` method, rename it:
`TestCase` now has protected methods of those names.

Otherwise nothing to do, unless a test of yours deliberately runs schema changes inside
`UsesDatabaseTransactions`. That committed the transaction silently before; it now fails the test.
Move the schema change out of the transactional class, or clean up after it and reopen a
transaction for teardown to roll back.

## 5.6.0

Nothing to do. If one of your test classes already defines an `uploadedFile()`,
`uploadedFileFromPath()`, `assertNoUnresolvedPhrases()` or `renderRawReply()` method, rename it:
`TestCase` now has protected methods of those names. If one overrides `callAction()`, add the new
trailing `array $files = []` parameter to your signature.

## 5.5.0

Nothing to do, but check any test that both fakes HTTP and expects a request to be sent for real.
A client built with `$app->http()->createClient()` after the fake is installed is now faked, where
it previously made a live request.

## 5.4.0

**A template rendered by `renderTemplate()` now sees `$xf`.** A template that called into `$xf.app`
or `$xf.visitor` previously rendered that part as nothing; it now runs it. If a render starts
failing after upgrading, pass the parameter the template needs - `admin:user_edit` needs `user`:

```php
$html = $this->renderTemplate('admin:user_edit', ['user' => \XF::visitor()]);
```

A `templater_global_data` listener in your add-on now runs on every render.

## 5.3.0

Nothing to do. If one of your test classes already defines a `runJobToCompletion()` method, rename
it: `TestCase` now has a protected method of that name.

## 5.2.0

Nothing to do. If one of your test classes overrides `dispatch()` or `callAction()`, add the new
trailing `array $server = []` parameter to your signature.

## 5.1.0

Nothing to do. If one of your test classes already defines a `callAction()` method, rename it:
`TestCase` now has a protected method of that name.

## 5.0.0

**`tests/CreatesApplication.php` is no longer needed.** The framework boots the application itself,
reading `$rootDir` and `$addonsToLoad` from your test class. Keeping your copy works. To use the
framework's boot instead:

- delete `tests/CreatesApplication.php`;
- delete the `use CreatesApplication;` line from `tests/TestCase.php`.

To keep a boot of your own, override `createApplication()` in `tests/TestCase.php` and pass the
add-on ids on:

```php
return \XF::setupApp('Hampel\Testing\App', ['xf-addons' => $this->addonsToLoad]);
```

**Add-on isolation now filters code event listeners.** With `$addonsToLoad` set, listeners belonging
to other add-ons, `app_setup` included, no longer run.

**The symptom is not always a failure, and that half is worth checking deliberately.** A test that
fails names itself. What does not is a suite with an *optional* integration - an add-on that uses
another add-on's container entry when it is there and falls back when it is not. Before this
release that entry was always registered, because `app_setup` ran for every installed add-on
whatever `$addonsToLoad` said, so **present** was the default; now **absent** is. So a workaround
that forced the fallback becomes dead code that still passes, a test that simulates the other
add-on being absent simulates nothing, and the present branch loses its only coverage - with
nothing going red. **A green suite after upgrading is consistent with having stopped testing half
of an optional integration.** Check which branch each such test now exercises.

**Adding the other add-on to `$addonsToLoad` is the obvious remedy and is often unsafe.** Booting
it registers its Composer autoloader, so an add-on that vendors its own PHPUnit puts a second copy
on XenForo's class loader mid-run - two patch versions apart is enough to break the run, and most
add-ons vendor one. Where what your code reads is the other add-on's container entry, test your own
side of it instead: call your `app_setup` listener yourself, with a stand-in for that entry in the
container, and assert what your listener asked of it. That covers the decision your add-on owns
rather than the other add-on's behaviour.

Note a swap in the test body is too late to change that decision: `app_setup` fires while the
application boots, which is before the test method runs.

**A half-upgraded scaffold now fails.** If `tests/TestCase.php` sets `$addonsToLoad` and
`tests/CreatesApplication.php` does not pass it to `XF::setupApp()`, every test errors with:

```text
This suite sets $addonsToLoad to [...], but the application was booted without it, so no add-on
isolation is in effect
```

Delete `tests/CreatesApplication.php` and its `use` line, as above.

**`Concerns\InteractsWithExtension` has been removed.** If one of your test classes uses it
directly, remove that line.

## 4.3.1

Nothing to do.

## 4.3.0

If your own `composer.json` requires `mockery/mockery` below 1.6, raise it to `^1.6`.

If you pass `assertReplyIsError()`'s third argument by name, rename it from `message` to
`errorText`.

`renderTemplate()` now throws when a template renders nothing because it raised an error. A render
that raised an error but still produced markup is returned as before; use `assertNoTemplateErrors()`
to fail on those as well.

`dispatch()` now runs work queued with `\XF::runOnce()`, such as a cache rebuild in an entity's
`postSave()`.

## 4.2.0

Nothing to do.

## 4.1.0

Nothing to do.

## 4.0.3

A user built by `actingAs()` no longer inherits an administrator record from your forum. A test that
relied on one needs to pass a loaded user to `actingAs()`, or from 4.1.0 grant admin permissions
with `setVisitorAdminPermissions()`.

## 4.0.2

Nothing to do.

## 4.0.1

Nothing to do.

## 4.0.0

Four things need action.

### 1. PHP 8.3 is now the minimum

If your add-on pins `config.platform.php` below 8.3, Composer cannot install 4.x. Raising the pin
can also let Composer select runtime dependencies above your add-on's own PHP floor, which then ship
in your release, so check the `packages` array in `composer.lock` afterwards.

### 2. PHPUnit 12 is now allowed

`composer update` will usually select PHPUnit 12, which ignores doc-comment metadata. Convert
`@dataProvider`, `@depends`, `@covers` and `@group` to attributes - `#[DataProvider]` and the others
work on PHPUnit 10, 11 and 12 - or pin `phpunit/phpunit` yourself.

### 3. Re-copy `phpunit.xml`

```bash
cp vendor/hampel/xenforo-test-framework/phpunit.xml .
```

Diff it against yours instead if you have customised it. It declares a Feature test suite, so
`tests/Feature` must exist and be committed: copy it from the scaffold, whose `ExampleTest.php`
keeps the directory in git.

### 4. Rename any `makeEntity()` or `createEntity()` of your own

Both are new protected methods on `TestCase`. If you delete yours to use these instead,
`createEntity()` saves and `makeEntity()` does not.

## 3.0.7

If your own `composer.json` requires `mockery/mockery` below 1.6, raise it to `^1.6`.

## 3.0.6

Nothing to do.

## 3.0.5

If you created `tests/Feature` by hand and your add-on is in git, copy `tests/Feature/.gitkeep` from
the package and commit it.

## 3.0.4

If your mail assertions use Swiftmailer's `email => name` array, update them: captured mail is a
`Symfony\Component\Mime\Email`, and `getTo()` returns `Address` objects.

```php
$to = $mail->getTo();

$to[0]->getAddress() == 'foo@example.com';   // not array_key_exists('foo@example.com', $to)
$to[0]->getName()    == 'Foo';               // not $to['foo@example.com'] == 'Foo'
```

## 2.1.0

`tests/TestCase.php` and `tests/CreatesApplication.php` both changed and need merging by hand. From
5.0.0 `tests/CreatesApplication.php` is no longer needed - see 5.0.0.

A new property in `tests/TestCase.php`:

```php
protected $addonsToLoad = [];
```

And new code in `tests/CreatesApplication.php`:

```php
$options['xf-addons'] = $this->addonsToLoad ?: [];

return \XF::setupApp('Hampel\Testing\App', $options);
```
