# Changelog

All notable changes to CodeAtlas will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added — Job analyzer (Sprint 7.4)

- **`codeatlas/analyzer-jobs`** — the eighth analyzer. `job::` endpoints
  had been emitted by the event analyzer since v0.4.0, where a job
  dispatches an event; they now carry their own queue configuration,
  retry policy, uniqueness contract, chains and dispatch sites
- **Eight dispatch forms read**, and the style is kept because it decides
  whether the job queues at all: `dispatch()`, `Job::dispatch`,
  `dispatchIf`/`dispatchUnless`, `Bus::dispatch`, an injected dispatcher,
  `dispatchSync`/`dispatch_sync`/`dispatchNow` and
  `dispatchAfterResponse`. A `ShouldQueue` job reached only by the last
  three never reaches a queue — invisible from the class, and tagged
  `not-actually-queued`
- **Chains and batches**, with a chain's order kept as written: its second
  job runs only if the first succeeded, so the order becomes job → job
  edges labelled `then`. A batch's order carries no meaning and produces
  none. `Bus::chain([...])` is not a dispatch call, so the class that
  declares one also gets an edge to the chain's head; without it a chain
  floats in the graph with nothing pointing into it
- **A `delay()` chained onto a dispatch** is recorded per call site
- **The two uniqueness contracts are kept apart.** `ShouldBeUnique` holds
  its lock until the job finishes; `ShouldBeUniqueUntilProcessing`
  releases it when the job starts — the difference between a crashed
  worker blocking the job forever and not. The suffix test for the first
  also matches the second, so the order of checking is what preserves it
- **`PropertyReader::int()` and `::ints()` in `codeatlas/core`**, promoted
  on the second need rather than the first: queued listeners carry the
  same `$tries` and `$backoff`. `string()` returns `"3"` for both a
  literal `3` and the string `"3"`, which would put the wrong type in the
  JSON contract
- **A typed job view in the inspector**, and the demo fixture regenerated
  from all eight analyzers — 23 nodes, 35 edges, no dangling endpoint
- **The `### Jobs Result` schema section rewritten** to match what the
  analyzer emits; it predated the analyzer and described fields it does
  not produce. Two tests hold it there: the emitted metadata keys must be
  exactly the documented ones, and every dispatch style must have a row
  in the styles table

### Fixed

- **A chained job was reported as never dispatched** while an edge in the
  same graph queued it. The tag counted dispatch call sites, and a chained
  job has none — the chain is what queues it. Fixing that exposed a worse
  reading underneath: with no call sites, the "every dispatch runs inline"
  test is vacuously true, so every chain-only job was then tagged
  _not actually queued_, claiming the opposite of the truth
- **Class names in the jobs extractors resolved twice.** `Name::toString()`
  drops a leading backslash, so an inline `\App\Jobs\X` in a listener
  became `job::App\Listeners\App\Jobs\X`, a node ID nothing can match.
  All three extractors now go through `TypeRenderer::resolve`, as every
  other analyzer already did

### Changed — Formatting gate (Sprint 7.3)

- **Prettier now runs on TypeScript, and a PR cannot land unformatted.**
  `.prettierrc` has set `printWidth: 100` since the repo was created, and
  nothing enforced it: `lint-staged` ran Prettier on `*.{json,md,yml,yaml}`
  only, `*.{ts,tsx}` got `eslint --fix` alone, the frontend CI job had no
  format step, and the `format` script is `--write`, so it could never fail
  a build. `lint-staged` now runs Prettier before `eslint --fix` on
  `*.{ts,tsx}` and covers `*.css`; a `format:check` script and a CI step
  ahead of ESLint make it enforceable. Verified by watching `format:check`
  exit 1 on a misformatted file, and by staging a misformatted `.ts` and
  seeing the hook rewrite it
- **Every TypeScript and CSS file reformatted** — fifteen files differed,
  almost entirely in line wrapping. No behaviour change: `vite build` emits
  the same content-hashed bundle before and after

### Added — Event analyzer (Sprint 7.2)

- **`codeatlas/analyzer-events`** — the seventh analyzer, and the one that
  empties the UI's placeholder list. `event::` endpoints had been emitted
  by the model and service analyzers since v0.2.0, and every one was a node
  the frontend synthesized from an edge alone. **No endpoint in the merged
  graph is synthesized any more**, asserted by a seven-analyzer join test
  and by the UI fixture contract
- **Events**: payload (promoted constructor params, then public declared
  properties), `ShouldBroadcast` / `ShouldBroadcastNow`, interfaces, traits,
  abstract flag
- **Listeners**: queued flag, queue, connection, methods, and what each one
  handles
- **Three ways a listener is paired to its event, reported as `source`
  rather than flattened**: a `$listen` array (`declared`), a `handle()`
  type-hint (`type_hint`), or an `Event::listen()` call (`runtime`). The
  first states the pairing; the others infer it, and the second relies on
  auto-discovery a project can switch off. The strongest source wins,
  the provenance travels into node metadata and a `listener-inferred` tag,
  and the UI labels it "(inferred)". A listener nothing wires is shown as
  such rather than hidden
- **Five dispatch forms**: the `event()` helper, `Event::dispatch`,
  `OrderPlaced::dispatch` (and `dispatchIf` / `dispatchUnless`, whose event
  is found past the leading condition), an injected dispatcher, and a
  model's `$dispatchesEvents`. A dispatch whose event cannot be named
  without executing the application yields nothing rather than a guess
- **`EventView` and `ListenerView`** in the inspector, with the inferred
  readings marked as readings and "no dispatch found" worded as what it
  is — no dispatch CodeAtlas can see, not a claim that none exists

### Changed

- **Node-type group labels are pluralized properly.** The sidebar appended
  a bare "s", so twenty-five node types read as Factorys, Repositorys and
  Policys, and Laravel's already-plural "middleware" became "middlewares".
  The rule now lives in `src/lib/plurals.ts`, where the eight analyzers
  still to come inherit it
- The event analyzer reads a model's `$dispatchesEvents` for
  `dispatched_by` but leaves the **edge** to the model analyzer, which
  emits it from the same declaration. `Edge::make` derives an edge's ID
  from source, target and type, so both emitting it would collapse to one
  edge and lose a label

### Fixed

- An event dispatched only through a model's `$dispatchesEvents` was tagged
  `never-dispatched` while the graph beside it showed the model dispatching
  it — the tag counted call sites, and Laravel fires that declaration
  itself
- `ModelDispatchExtractor` resolved an already-resolved class name a second
  time, inventing `App\Models\App\Events\OrderPlaced` — a node ID
  nothing in the graph could match. `PropertyReader` resolves `::class`
  against the file's imports when it reads the map
- The event view listed `ShouldBroadcast` twice, once in its own row and
  again under Implements

### Changed — Graph layout (Sprint 7.1)

- **The graph is laid out by its own structure, not by node type.** Columns
  came from a fixed list of node types, so the canvas was a function of how
  many analyzers existed rather than of the code being mapped: every
  analyzer added a column and the graph grew wider and shorter with each
  release. It now uses layered (Sugiyama-style) placement — cycles broken,
  layers by longest path, barycentre ordering within each layer — so
  siblings stack vertically and a new analyzer adds a column only when it
  genuinely deepens the architecture. The demo graph went from nine columns
  to seven
- **The app no longer zooms out below a readable size.** Fitting the whole
  graph sounds right and reads badly: the demo graph is 2160px of layout in
  a ~1040px pane, so fit-to-view landed at 0.42 zoom and rendered 14px
  labels at six pixels. The opening view is clamped at 0.75 and allowed to
  overflow. The Controls' fit button still frames everything on demand
- **An overflowing graph opens on its leading edge** — the routes — rather
  than centred with the entry points clipped off the left
- **Selecting a node can no longer scroll it off-screen.** Framing a chain
  too wide to fit centred its bounding box and clipped both ends; a
  selection at either end could land outside the canvas, measured at 290px
  past the left edge. Chains that cannot be framed legibly now centre the
  selected node instead

### Fixed

- The opening viewport was recomputed on every selection, because chain
  highlighting rebuilds each node object. Selecting a node snapped the view
  straight back to the opening position

### Added — Model analyzer (Sprint 7.0)

- **`codeatlas/analyzer-models`**: Eloquent models become real nodes. The
  `model::{fqcn}` endpoints that controllers, services and repositories have
  emitted since v0.2.0 were placeholders the UI synthesized from the edge
  alone; they now carry the table, relationships, scopes, casts, mass-assignment
  rules, dispatched events, observers and factory of the model they name
- **Relationships between models**, as `has_relationship` edges — one per
  related model, carrying every relationship that reaches it, because edge
  identity is source + target + type and two edges would collapse into one
- **`table_source`**: whether a model's table was read from `$table` or derived
  from the class name. CodeAtlas cannot call Laravel's inflector without
  executing the application, so the convention is reproduced here and every
  derived name is reported as a derivation
- **Casts from both forms**: the `$casts` property and Laravel 11's `casts()`
  method, which a property-only reader would miss entirely
- **Observers from all three sources**: the `#[ObservedBy]` attribute, an
  `$observers` property, and `Model::observe()` in a service provider — which
  lives in a different file from the model it watches
- **`CodeAtlas\Core\Ast\PropertyReader`**: reads declared property values from
  a class. Generic AST capability in core; the Laravel property names stay in
  the analyzer
- **Model inspector view** in the UI, with derived tables and polymorphic
  targets marked as such, and unguarded mass assignment called out

### Changed

- The UI demo fixture is generated from `fixtures/demo-app`, an application of
  its own, rather than from the repository analyzer's test fixture

### Fixed

- The minimap drew no nodes. React Flow sizes minimap rects from each node's
  declared or measured size, and `AtlasNode` sizes itself from its content; the
  layout now declares node dimensions

## [0.3.0] — 2026-12-25 — "Depth"

The chain reaches the database. Two new analyzers — **services** and
**repositories** — extend the graph past the controller, and the UI can trace a
request from route to model in one view.

### Added — Web UI (Sprint 6.3)

- **Dependency chain highlighting**: selecting a node highlights the transitive
  path through it in both directions — everything that reaches it and
  everything it reaches — and dims the rest. Hierarchy edges (`extends`,
  `implements`, `uses_trait`) are excluded from traversal, since sharing an
  abstract base or a trait is not a dependency path; `includeHierarchy` opts
  back in. Toggleable from the header
- **Service inspector view**: container binding, hierarchy, constructor
  dependencies, and methods with their resolved call sites
- **Repository inspector view**: model and **inference provenance** — declared
  sources render plainly, inferred ones are labelled and colored as such, and a
  repository with no detectable model says so rather than showing a guess —
  plus query methods and per-method query-builder chains
- Inspector split into per-type views over shared primitives, dispatching on
  node type rather than metadata shape
- UI fixture regenerated from the five-analyzer backend (13 nodes, 16 edges)
  via a committed, deterministic generator: `composer fixture:ui`
- `test-support/document` builders, so UI behaviour tests state the graph they
  need instead of asserting against whichever demo app was last analyzed

### Added — Phase 6 Repository Analyzer (Sprint 6.2)

- **RepositoryAnalyzer** (`CodeAtlas\Analyzers\Repositories`): repository
  classes with their model, query methods, call sites, bindings, hierarchy, and
  constructor dependencies
- **Model inference with recorded provenance**: nothing in PHP declares which
  model a repository is for, so it is inferred four ways — constructor
  parameter, declared property, static call, return type — and which one was
  used travels with the model into node metadata, edge metadata, a
  `model-inferred` tag, and the edge label
- **Query detection** via fluent call chains (`$this->model->newQuery()->where()
->get()`), including `DB::` facade roots
- **RepositoryAnalyzerPlugin** registered in `CodeAtlasFactory`

### Added — Phase 6 Service Analyzer (Sprint 6.1)

- **ServiceAnalyzer** (`CodeAtlas\Analyzers\Services`): service classes with
  constructor dependencies, methods, hierarchy, and resolved call sites
- **Container bindings** from service providers: `bind`, `singleton`, `scoped`,
  `bindIf`, `singletonIf`, `instance`, including closure factories — a service
  bound to an interface records the interface callers depend on
- **Calls edges** from resolved call sites, one per target rather than one per
  method, since edge identity is source + target + type and per-method edges
  would silently collapse in the merged graph
- **ServiceAnalyzerPlugin** registered in `CodeAtlasFactory`

### Added — Core (Sprint 6.0–6.2)

- **`CodeAtlas\Core\Ast`**: shared class-shape extraction (`ClassShape`,
  `MethodShape`, `ParameterShape`, `DependencyShape`, `ClassShapeExtractor`,
  `TypeRenderer`), call-site resolution (`CallSite`, `CallSiteExtractor`),
  fluent chain reading (`CallChain`, `CallChainExtractor`), and class-pair
  extraction (`ClassPairExtractor`). Analyzers may not import from one another,
  and thirteen more are planned, so the generic half lives in core while each
  analyzer keeps its own framework-specific vocabulary
- **`NodeType::Interface`** and **`NodeType::Trait`** as first-class node types
- `### Repositories Result` section added to `JSON_SCHEMA.md`

### Fixed

- **`analyzer-middleware` and `analyzer-controllers` were registered in none of
  `phpstan.neon.dist`, `phpunit.xml.dist` or `split.yml`** — a standing
  violation of the "PHPStan level max on every package" and "every package has
  tests" rules. Registering them turned on 33 previously unrun tests
- `CodeAtlasFactoryTest` now names the bundled analyzers instead of counting
  them; a count is satisfied by any N plugins, which is how the gap above
  survived a release
- Controller analyzer: `metadata.controllers` counted every emitted node,
  including the new interface and trait nodes, rather than controllers
- `CallSiteExtractor` skips `self::`/`static::`/`parent::` on the written name;
  resolving first produced `App\Services\self`, which no builtin check catches
- Graph canvas: selecting a node framed the node rather than its chain, and the
  minimap rendered as an unreadable grey block on the dark theme

### Testing

430 backend tests (910 assertions) across 10 packages; 70 frontend tests.
PHPStan level max, Pint, ESLint and `tsc` clean.

## [0.2.0] — 2026-07-12 — "Connections"

### Added — Web UI typed inspector views (v0.2.0 polish)

- **Controller inspector view**: FQCN, hierarchy (extends/implements/traits, short names), constructor dependencies with parameter names, and full method signatures — visibility-colored, with shortened types, defaults, and PHP attribute badges
- **Middleware inspector view**: alias, FQCN, runtime parameters, group membership, priority, and global flag
- `middleware_group` nodes placed in their own layout column beside middleware
- UI fixture regenerated from the three-analyzer backend output (7 nodes, 10 edges); all component tests now run against it

### Added — Phase 5 Controller Analyzer (Sprint 5.2)

- **ControllerAnalyzer** (`CodeAtlas\Analyzers\Controllers`): extracts controller classes with methods, constructor-injected dependencies, traits, interfaces, and inheritance
- Method extraction includes visibility, line ranges, typed parameters (nullable/union/intersection types rendered to source form), pretty-printed default values, and PHP 8 attributes resolved through aliased imports
- **Typed DependsOn edges** by namespace convention: `App\Services\*` → `service::`, `App\Repositories\*` → `repository::`, `App\Models\*` → `model::` — labeled with the constructor parameter name
- **Extends / Implements / UsesTrait** edges for the class hierarchy
- Controller node IDs (`controller::{fqcn}`) match the route analyzer's `RoutesTo` targets: with all three analyzers running, the merged graph has zero dangling endpoints and the UI no longer needs placeholder nodes
- **ControllerAnalyzerPlugin** registered in `CodeAtlasFactory`

### Added — Phase 5 Middleware Analyzer (Sprint 5.1)

- **MiddlewareAnalyzer** (`CodeAtlas\Analyzers\Middleware`): extracts middleware classes, aliases, groups, priority, and global registration
- **Both registration styles**: Laravel 11 `bootstrap/app.php` `withMiddleware()` closures (alias/append/prepend/appendToGroup/web/api/priority) and Laravel ≤10 `Kernel.php` properties (including legacy `$routeMiddleware`)
- **ClassExtractor**: middleware FQCN + the `handle()` parameters after `$next` (the runtime parameters behind `auth:sanctum` usage)
- **middleware_group nodes** with `UsesMiddleware` edges to each member
- Identity rules matching the node-ID convention: alias when present, class basename otherwise — route and middleware graphs join with zero dangling endpoints
- **MiddlewareAnalyzerPlugin** registered in `CodeAtlasFactory`; `codeatlas:analyze` now runs both analyzers

### Fixed

- **analyzer-routes**: `UsesMiddleware` edge targets now strip runtime parameters (`auth:sanctum` → `middleware::auth`) per the JSON_SCHEMA node-ID convention; the full string remains in route metadata
- **analyzer-routes / analyzer-middleware**: absolute class references (`\Fully\Qualified::class`) no longer have the file's namespace wrongly prepended during FQCN resolution

## [0.1.0] — 2026-07-11 — "First Light"

### Added — Phase 4 Web UI MVP (Sprint 4.2)

- **LoadScreen**: drag-and-drop or file-picker loading of `codeatlas-analysis.json` with human-readable validation errors
- **Document loader** with schema-version negotiation: rejects unsupported future majors, accepts newer minors, per JSON_SCHEMA.md versioning rules
- **Sidebar**: graph nodes grouped by type with counts, live search, collapsible sections, and click-to-select
- **GraphCanvas**: React Flow canvas with custom `AtlasNode` (UI_GUIDELINES node colors, accent borders), deterministic columnar layout, minimap, controls, and select-to-center
- **Placeholder-node synthesis**: edge endpoints without real nodes (e.g. controllers before the controller analyzer exists) are derived from the `{type}::{qualifier}` ID convention and rendered as ghosts — every edge is always renderable
- **Inspector**: typed route detail view (URI, methods, name, controller, action, middleware, parameters, where-constraints, file) with incoming/outgoing connections, plus a generic metadata fallback for other node types
- TypeScript types synchronized with actual backend output (nullable fields, `absolute_path`, route metadata shape)
- UI test fixture is genuine PHP-pipeline output, not handwritten JSON
- 26 Vitest tests (loader, layout, sidebar, inspector, load screen, app shell)

### Added — Phase 4 Laravel Bridge (Sprint 4.1)

- **CodeAtlasFactory** (`CodeAtlas\Laravel`): framework-free composition root wiring container, parser, scanner, all bundled plugins, and a ready `PipelineRunner` — reusable by any future framework bundle or CLI binary
- **CodeAtlasServiceProvider**: thin Laravel entry point (config merge, publish tag `codeatlas-config`, command registration, package auto-discovery)
- **`codeatlas:analyze`** artisan command with `--analyzer` filter, `--output` override, and `--compact` flag
- **`codeatlas:scan`** artisan command for discovery-only dry runs
- **AnalysisWriter**: framework-free disk writer for exporter outputs with auto-created directories
- Publishable `config/codeatlas.php` (scan paths, exclusions, output path, pretty-print)
- Orchestra Testbench integration test suite

### Changed

- **PipelineRunner** now enriches the `ExportConfig` with project metadata (from the scanned `ProjectContext`) and elapsed duration before invoking exporters; caller-provided options win on conflict
- **Container**: optional class-typed constructor parameters (e.g. `?Parser $parser = null`) now fall back to their default value when the type cannot be resolved, instead of throwing

### Added — Phase 3 JSON Exporter (Sprint 3.2)

- **JsonExporter** (`CodeAtlas\Exporters\Json`): the canonical exporter producing the complete JSON_SCHEMA.md document — `$schema`, `version`, `project`, `analysis`, `graph`, `results`, `errors`
- Schema version stamping (`1.0.0`) on every export
- `prettyPrint` honoured from `ExportConfig`; compact output for production
- Project metadata supplied via `ExportConfig::$options['project']` (the Laravel bridge maps this from `ProjectContext`)
- Merged pipeline results (`analyzer === 'pipeline'`) pass through as the per-analyzer map; single-analyzer results wrapped under their own name
- Empty-map normalization: empty `metadata`/`where` maps serialize as `{}` instead of PHP's default `[]`, keeping TypeScript `Record<string, T>` types parseable
- **JsonExporterPlugin** for container registration
- Round-trip integration test: real Scanner → Parser → RouteAnalyzer → JsonExporter → decode → schema assertions

**The backend pipeline is complete: Source → Scanner → AST → Analyzer → DTO → JSON.**

### Added — Phase 3 Route Analyzer (Sprint 3.1)

- RouteAnalyzer with full group/resource/closure support, fault isolation, graph output

### Added — Phase 2 Scanner (Sprint 2.1)

- Scanner, DirectoryWalker, FileClassifier, ComposerReader, FrameworkDetector

### Added — Phase 1 Core (Sprint 1.2)

- Container, Config, EventBus, Logger, PhpParser, PluginLoader, PipelineRunner

### Added — Phase 1 Contracts (Sprint 1.1)

- Interfaces, enums, graph primitives, value objects, exception hierarchy

### Added — Phase 0 Infrastructure (Sprint 0.1)

- Monorepo scaffolding, tooling, CI, git hooks, project management setup
