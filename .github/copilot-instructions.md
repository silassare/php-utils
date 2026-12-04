# PHP Utils Copilot Instructions

> **IMPORTANT:** No hallucination or invention. Go through the entire codebase to understand before generating code, updating `.github/copilot-instructions.md`, or writing docs. Focus on what can be directly observed in the codebase, not on idealized practices or assumptions.
> When a bug or issue is found in the codebase, do not fix it directly — ask for feedback and approval first.
> If `AGENTS.md`, `CLAUDE.md`, or `GEMINI.md` do not exist, symlink them to `.github/copilot-instructions.md`.

## Project Overview

PHP 8.3+ utility library providing reusable components across projects. Strict typing throughout.

## Architecture Patterns

### Namespace & Organization

- Root namespace: `PHPUtils\`
- Functional groupings: `Str`, `ClassUtils`, `FuncUtils`, `Json`, `DOM\`, `Env\`, `Events\`, `Exceptions\`, `FS\`, `Lock\`, `Store\`, `Traits\`
- **A map a writer means as a JSON object is `Json::map()`** (`Json::maps()` for a map of maps): an
  empty PHP array is written `[]`, which a reader of a map refuses. Never a `(object)` cast by hand.
- Mirror structure between `src/` and `tests/` directories
- PSR-4 autoloading with test namespace `PHPUtils\Tests\`

### Interface + Trait Pattern

Core design pattern used throughout:

- `ArrayCapableInterface` + `ArrayCapableTrait` for array/JSON conversion
- `MetaCapableInterface` + `MetaCapableTrait` for metadata management
- `RichExceptionInterface` + `RichExceptionTrait` for enhanced exceptions
- `Lock\Interfaces\LockInterface` + `Lock\Interfaces\LockableInterface` + `Lock\Traits\LockableTrait` for the lock system (see `src/Lock/`)
- `EventInterface` for event system contracts

### DotPath

Value object (`src/DotPath.php`) that parses JS-like dot/bracket path strings into segments. Used by `Store` and `StoreTrait`.

- Plain: `foo.bar` — segments must match `[a-zA-Z0-9_]+`
- Bracket-integer: `items[0]`
- Bracket-quoted: `map['my.key']` or `map["my.key"]` — `\'`/`\"` for escaping
- Optional `.` after `]`: `foo[0]bar` == `foo[0].bar`
- Throws `InvalidArgumentException` for: empty path, trailing dot, consecutive dots, empty quoted segment (`['']`), invalid plain chars
- `__toString()` round-trips: plain segments joined by `.`, special-char segments as `['...']`; integer bracket segments round-trip as `.0`

### Store System

Generic data container with:

- `Store<T>` — editable; `StoreNotEditable<T>` — read-only (throws `RuntimeException` on any mutation)
- `Map` — typed `Store<array<string, TOf>>` that serialises an empty result as `{}` instead of `[]`
- All path keys go through `DotPath::parse()` — use bracket notation for keys with dots or special chars
- `DataAccess<T>` (`@internal final`) — raw single-key operations; object lookup order differs per method: `has()` checks ArrayAccess first, `get()`/`set()`/`next()` check instance properties first (see class docblock)
- `StoreTrait` — `has()`, `get()`, `set()`, `remove()`, `parentOf()` with `DotPath` traversal
- `Store::set()` auto-creates intermediate segments as empty arrays
- `Store::merge()` deep-merges: if both sides are array/object at a key, recurse; otherwise the incoming value replaces the existing one
- Implements `ArrayAccess`, `IteratorAggregate`, `ArrayCapableInterface`

### Recursion and re-entrancy

- **A symlink is listed, never followed.** `is_dir()` answers for the target, so a recursive walk
  that trusts it leaves the tree it was given, and one pointing at an ancestor never ends while
  opening a directory per turn. `FSUtils::rmdir()`, `walk()` and `cp()` each check `is_link()` first;
  `getIterator()` and `FilesFilter::find()` do not pass `FOLLOW_SYMLINKS`, because
  `FSUtils::canRemove()` reads `find()` and a safety check that cannot return is worse than none.
- **A directory handle is closed by the frame that opened it**, in a `finally`: `walk()` recurses
  while holding its parent's handle, so an early return or a throw used to hold one per level for the
  life of the process.
- **A recursion whose depth is the caller's data carries a limit that names itself**:
  `Store::MAX_MERGE_DEPTH`, `EventManager::MAX_DISPATCH_DEPTH`. For events it is a depth and not a
  refusal to re-enter, because a listener that answers, sets a flag and re-dispatches is legitimate
  and shallow, while one that writes what makes it fire is not.
- **A memo is filled before the work when the work is a consumer's code**: `LockableTrait::getLock()`
  refuses a `createLock()` override that asks for the lock being created. A memo written after the
  work says "not done" for the whole time the work runs, which makes it a memo and never a
  re-entrancy guard.

### Event System

- `EventManager` for centralized static event listener registry with priorities and channels
- Three priority levels: `RUN_FIRST = 1`, `RUN_DEFAULT = 2`, `RUN_LAST = 3` (reversed)
- `EventManager::listen()` returns a detach `Closure`
- Event classes extend `Event` which implements `EventInterface`
- Propagation can be stopped via `stopPropagation()`; stopper callable tracked for debugging

## Code Style Requirements

### File Structure

```php
<?php

/**
 * Copyright (c) 2021-present, Emile Silas Sare
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PHPUtils\[ComponentName];
```

### Key Conventions

- Always use `declare(strict_types=1)`
- PHP 8.3+ features allowed: `readonly` classes and properties, enums, intersection types, `never`
  return type, typed class constants, `#[\Override]`
- PHP union types: `object|string`, `array|ArrayAccess`
- Method visibility defaults to `public static` for utilities
- Use `self::` for static calls within class, `static::` when subclass instantiation is intended
- Prefer `\is_string()` over `is_string()` (leading backslash for all built-ins)
- Use `null !== $x` / `false !== $x` for explicit null/false checks — avoid truthiness checks on mixed types
- Never use `empty()` on typed variables — use explicit `=== null || === ''` checks
- PHPDoc `@param non-empty-string` for all regex patterns passed to `preg_match`
- Add `/** @psalm-suppress Reason */` inline above the specific statement when suppressing known-safe Psalm coercions, not on the block

## Development Workflow

### Quality Tools

- **Every change**: `make check` (`cs` then `lint`, both cached; `make check-full` ignores the caches)
- **Code style**: `make fix` (runs Psalm then `vendor/bin/oliup-cs fix`, NOT standard PHP CS Fixer)
- **Code style check only**: `make cs` (`vendor/bin/phpcs`, forked over this machine's cores)
- **Tests**: `make test` (PHPUnit with `--testdox --do-not-record-test-run-history`); `FILE=tests/StrTest.php`
  runs one file and `FILTER=testTrim` one case
- **Static analysis**: `make lint` / `vendor/bin/psalm` (level 4, 0 errors expected)
- **Standards**: Uses Oliup CS ruleset, not PSR standards

**Three tiers of re-running**, the cadence of every repository of the suite, with the same words
everywhere (the `Makefile`'s own comments say what each one skips):

- `make check` -- **every change**: code style and static analysis, both cached (phpcs also forks
  over this machine's cores). `make check-full` is the same two with the caches ignored.
- `make test FILE=... FILTER=...` -- **a feature is done**: one file or one case. The whole suite
  runs in about a second here, so this buys focus rather than time.
- `make test` -- **end of a cycle, and before anything is handed over**.

The tiers are about re-running, never about writing: a feature's test is written with the feature.
A failure in a narrowed run is repeated with the full target before it is believed or reported.

### Testing Patterns

- Test classes in `tests/` mirror `src/` structure
- Extend `PHPUnit\Framework\TestCase`
- Use the `@internal` annotation and the `#[CoversNothing]` attribute (PHPUnit reads attributes
  only; a doc-comment `@coversNothing`, `@covers` or `@dataProvider` is ignored silently)
- Test methods follow `testMethodName()` convention
- Use `self::assertSame()` for strict comparisons
- When testing `RichExceptionTrait::getData()`, keys prefixed with `_` are **sensitive** and hidden by default — use `getData(true)` to retrieve them; `_suspect` is always sensitive
- `FuncUtils::getCallerLocation()` must be tested through a non-test helper method — when called directly from a PHPUnit test method, `$trace[1]` points to PHPUnit internals

### Key Files

- `composer.json`: Defines `PHPUtils\` autoloading and dev dependencies
- `phpcs.xml.dist`: References `vendor/oliup/oliup-cs-php/src` rules
- `psalm.xml`: Error level 4, analyzes `src/` and `tests/` (the suite is as much ours as the sources)
- `Makefile`: `make check`, `make test`, `make lint`, `make cs`, `make fix`
- `tests/assets/`: `.env` fixture files used by `EnvParserTest` and `EnvEditorTest`

## Component-Specific Notes

### PortablePattern Class

`assertPortable()` refuses a regular expression PCRE accepts and JavaScript would read differently (so a
server rule can be checked again in the browser); `toPcre()` adds `u`, and `D` unless `m`, so PHP matches
what JavaScript matches. It throws `InvalidArgumentException` with the reason and the offset. The contract
is shared with the JavaScript side in oliup-suite `docs/specs/patterns.md`; a schema's string type that
takes a pattern is the caller it is for.

### Str Class

Static utility methods for string manipulation: encoding conversion, URL slug generation, accent removal, interpolation, method/class name conversion, callable name introspection via reflection.

### ClassUtils Class

Deep trait inspection with result caching in `$cache['deep_traits']`. Accepts both object instances and class-name strings. The do-while parent traversal uses the resolved `$c` string (not the original `$class` which may be an object) as the argument to `get_parent_class()`.

### FuncUtils Class

Stack trace utilities. `getCallerLocation()` returns `array{file: string, line: int}` describing where the **caller of the caller** is. Requires at least 2 frames in the debug backtrace and throws `RuntimeException` if file/line info is missing.

### PathUtils Class

Path resolution and normalisation with pluggable protocol resolvers via `registerResolver()`. Uses `DIRECTORY_SEPARATOR` as `DS`. `isRelative()` detects relative paths including `./`, `../`, and bare names. `resolve()` handles Unix, Windows drive letters, and custom protocols. `getProtocol()` returns the protocol prefix (e.g. `https`, `C`) or an empty string.

### FSUtils Class

Filesystem operations rooted at a configurable base path. All path arguments are resolved relative to the current root. Key methods: `cd()`, `cp()`, `mv()` (rename), `rm()`, `rmdir()`, `mkdir()`, `wf()`, `append()`, `prepend()`, `download()`, `walk()`, `info()`, `fullPathInfo()`. Default permissions: `0770` for directories, `0660` for files.

### FilesFilter Class

Chainable file filter/finder. All regex patterns (`name()`, `notName()`, `path()`, `notPath()`) are typed `@param non-empty-string` and validated with `preg_match` before storage. `check()` returns `bool`; `assert()` throws on failure. `find()` yields `string => SplFileInfo` pairs.

### EnvParser Class

Tokenising `.env` parser. Constructor parses immediately. `cast_bool` casts unquoted `true`/`false`; `cast_numeric` casts unquoted numbers — quoted values are always strings. Static factories `fromString()` and `fromFile()` use `new static()` to support subclassing. `mergeFromFile()` and `mergeFromString()` append with a separator comment and re-parse. `edit()` returns an `EnvEditor` instance backed by the token list.

### EnvEditor Class

Token-level `.env` editor. `upset()` updates the last occurrence of a key (or first if `$first_occurrence = true`), or appends a new key-value pair. Casting to string re-serialises all tokens preserving comments and whitespace.

### Event / EventManager Classes

`EventInterface` constants: `RUN_FIRST = 1`, `RUN_DEFAULT = 2`, `RUN_LAST = 3`. Listeners at `RUN_LAST` are called in reverse registration order. `listen()` returns a detach closure. `dispatch()` accepts an optional `$executor(callable, EventInterface): void` for wrapping each listener call. Use `null !== $executor` (not truthiness) when checking the executor.

### RichExceptionTrait / RuntimeException

Constructor signature: `__construct(string $message, ?array $data = null, ?Throwable $previous = null, int $code = 0)`. Suspect helpers: `suspect(array $source)`, `suspectLocation(array{file, line?, start?, end?})`, `suspectCallable(callable)`, `suspectArray(array, ?string $path)`, `suspectObject(object, ?string $path)`. All suspects are stored under `data['_suspect']` which is a sensitive key. `getData(bool $show_sensitive = false)` hides keys whose first character is `_` unless `$show_sensitive = true`.

### RecordableTrait

Records dynamic method calls (name, args, caller location) in `$this->calls`. `play(object $target)` replays them, throwing a `RuntimeException` with `suspectLocation()` set if the method is missing or throws.

### ArrayCapableTrait

Provides `jsonSerialize()` delegating to `toArray()`. Set `$json_empty_array_is_object = true` to serialise an empty result as `{}` rather than `[]`.

### MetaCapableTrait

Default implementation of `MetaCapableInterface`. Provides `getMeta(): Map` (lazy-initialised), `setMetaKey(string $key, mixed $value): static` and `mergeMeta(array|Map $meta): static`. Both mutation methods call `assertNotLocked()` before mutating if the host class implements `LockableInterface`.

### Lock Package (`src/Lock/`)

Four-part design separating the lock token from the lockable entity:

- `Interfaces\LockInterface` — lock token contract: `acquire(): static`, `isAcquired(): bool`
- `Interfaces\ReleasableLockInterface extends LockInterface` — adds `release(): static` for reversible locks
- `Interfaces\LockableInterface` — lockable entity contract: `getLock()`, `lock()`, `unlock()`, `isLocked()`, `assertNotLocked()`
- `Lock` — default in-memory, releasable `ReleasableLockInterface` implementation
- `PermanentLock` — irreversible `LockInterface` implementation (no `release()`)
- `Traits\LockableTrait` — default `LockableInterface` implementation; lazy-creates a `Lock` via `protected createLock(): LockInterface` which subclasses can override to inject a custom or shared lock token
- `Traits\PermanentlyLockableTrait` — variant of `LockableTrait` that overrides `createLock()` to return a `PermanentLock`; `unlock()` always throws `RuntimeException`

Key properties:

- `lock()` acquires the underlying lock token (idempotent)
- `unlock()` releases the lock — throws `RuntimeException` if the underlying lock does not implement `ReleasableLockInterface` (e.g. when using `PermanentLock`)
- `assertNotLocked()` throws `RuntimeException` with the class name in the message
- Acquiring the underlying `LockInterface` directly (`getLock()->acquire()`) is equivalent to calling `lock()` on the entity
- Shared locks: pass the same `LockInterface` instance to multiple entities via `createLock()` override

---

When adding new components, follow the established Interface + Trait pattern and maintain strict typing throughout.
