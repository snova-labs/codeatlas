# codeatlas/analyzer-middleware

Middleware analyzer for CodeAtlas. Extracts middleware classes, aliases, groups, priority, and global registration from Laravel applications — **via AST, never regex, never executing code**.

## Both registration styles supported

| Style           | Source                                                            | Extracted                                                                                                                  |
| --------------- | ----------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------- |
| **Laravel 11+** | `bootstrap/app.php` → `->withMiddleware(fn (Middleware $m) => …)` | `alias()`, `append()`/`prepend()` (global), `appendToGroup()`/`prependToGroup()`, `web()`/`api()` shorthands, `priority()` |
| **Laravel ≤10** | `app/Http/Kernel.php` properties                                  | `$middleware` (global), `$middlewareGroups`, `$middlewareAliases` / `$routeMiddleware`, `$middlewarePriority`              |

Class discovery adds per-middleware detail from `app/Http/Middleware/*`: the FQCN, source file, and the `handle()` parameters after `$next` (the runtime parameters behind `auth:sanctum`-style usage).

## Middleware Laravel supplies

Registration says what an application declares. Routes say what it uses,
and the two are not the same set. A Laravel 11+ app writing
`->middleware('can:view,order')` or `'auth'` names a real class it never
registered, because Laravel supplies those aliases itself.

So the analyzer also reads route files for middleware references, and for
a referenced name in Laravel's own alias table it emits a node carrying
the framework class, tagged `framework`, with no file — there is no file
here to point at.

|                                          |                                                       |
| ---------------------------------------- | ----------------------------------------------------- |
| Referenced and in the app's registration | the app's class, with its file                        |
| Referenced and one of Laravel's          | the framework class, tagged `framework`, `file: null` |
| Referenced and neither                   | no node — unresolved, not invented                    |
| One of Laravel's but never referenced    | no node — the table is not a list to emit             |

`throttle` follows `$middleware->throttleWithRedis()`. `subscribed` is
deliberately absent: Laravel adds it only when Spark is installed, which
an app's source does not show. On Laravel ≤10 these aliases live in the
app's own `Kernel.php`, so they arrive as ordinary registrations.

The table is asserted against Laravel's own `Middleware::defaultAliases()`
by reflection, so the test fails when Laravel changes it rather than when
someone notices.

## Output

- One **middleware node** per alias or discovered class. Node IDs use the alias (`middleware::auth`) — exactly what the route analyzer's `UsesMiddleware` edges target.
- One **middleware_group node** per group (`middleware_group::web`), with `UsesMiddleware` edges to each member.
- Metadata per JSON_SCHEMA.md: `alias`, `fqcn`, `parameters`, `groups`, `priority`, `global`, `framework`.

A route may still reference a **group** by name (`->middleware('api')`), which
the route analyzer emits as `middleware::api`. Laravel 11 defines `web` and
`api` implicitly, so in an app that does not redeclare them that endpoint has
no node. Reconciling group references is not solved here.

## Identity rules

| Middleware                                      | Node ID                              |
| ----------------------------------------------- | ------------------------------------ |
| Aliased (`'auth' => Authenticate::class`)       | `middleware::auth`                   |
| Registered by class only                        | `middleware::LogRequests` (basename) |
| Discovered on disk, never registered            | `middleware::ClassName` (basename)   |
| One of Laravel's, referenced but not registered | `middleware::can` (the alias)        |

Runtime parameters are never part of identity: a route using `auth:sanctum` produces an edge to `middleware::auth`; the full string stays in the route's metadata.

## Fault isolation

A broken `bootstrap/app.php` or middleware class is logged, recorded as a warning-severity `AnalysisError`, and skipped — class discovery and the rest of the run continue.

## Installation

```bash
composer require codeatlas/analyzer-middleware
```

Part of the [CodeAtlas](https://github.com/novaprime-code/codeatlas) monorepo. MIT © Snova Labs.
