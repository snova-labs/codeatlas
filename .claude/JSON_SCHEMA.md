# CodeAtlas JSON Schema

> This is the contract. PHP analyzers produce it. The UI consumes it. Nothing else crosses the boundary.

## Top-Level Schema

Every analysis run produces a single JSON document:

```json
{
  "$schema": "https://codeatlas.dev/schema/v1/analysis.json",
  "version": "1.0.0",
  "project": {
    "name": "my-laravel-app",
    "path": "/Users/dev/projects/my-app",
    "framework": "laravel",
    "framework_version": "11.x",
    "php_version": "8.3.12"
  },
  "analysis": {
    "timestamp": "2026-07-05T14:30:00Z",
    "duration_ms": 1250,
    "analyzers": ["routes", "controllers", "models"]
  },
  "graph": {
    "nodes": [],
    "edges": []
  },
  "results": {
    "routes": { ... },
    "controllers": { ... },
    "models": { ... }
  },
  "errors": []
}
```

## Node Schema

Every entity in the codebase is a Node:

```json
{
    "id": "route::get::/api/users",
    "type": "route",
    "label": "GET /api/users",
    "group": "api",
    "file": {
        "path": "routes/api.php",
        "line_start": 15,
        "line_end": 15
    },
    "metadata": {},
    "tags": ["api", "authenticated"]
}
```

### Node ID Convention

Node IDs must be globally unique and deterministic:

```
{type}::{qualifier}
```

Examples:

- `route::get::/api/users`
- `controller::App\\Http\\Controllers\\UserController`
- `controller_method::App\\Http\\Controllers\\UserController::index`
- `model::App\\Models\\User`
- `service::App\\Services\\UserService`
- `event::App\\Events\\UserRegistered`
- `job::App\\Jobs\\SendWelcomeEmail`
- `middleware::auth`
- `policy::App\\Policies\\UserPolicy`
- `migration::2024_01_01_create_users_table`
- `interface::App\\Contracts\\Auditable`
- `trait::App\\Concerns\\LogsActivity`

**Referenced-only nodes.** An analyzer emits `interface::` and `trait::`
nodes for the types a class it analyzed implements or uses, even though
the declaring file is usually outside its scan scope (vendor interfaces,
`app/Concerns` traits). These nodes carry `fqcn` and
`"referenced_only": true` in metadata, a `referenced` tag, and a null
`file`. Because node IDs are deterministic and the graph is ID-keyed,
several analyzers emitting the same interface or trait collapse into one
node without coordinating.

### Node Types (enum)

```
route
controller
controller_method
interface
trait
middleware
middleware_group
service
repository
model
model_relationship
event
listener
job
notification
policy
policy_method
command
schedule_entry
migration
factory
seeder
provider
config
view
```

## Edge Schema

Every relationship between entities is an Edge:

```json
{
    "id": "edge::route::get::/api/users->controller::App\\Http\\Controllers\\UserController",
    "source": "route::get::/api/users",
    "target": "controller::App\\Http\\Controllers\\UserController",
    "type": "routes_to",
    "label": "handles",
    "metadata": {}
}
```

### Edge Types (enum)

```
routes_to          → route → controller
calls              → controller → service, service → repository
depends_on         → constructor injection dependency
extends            → class inheritance
implements         → interface implementation
uses_trait         → trait usage
uses_middleware    → route/controller → middleware
has_relationship  → model → model (hasMany, belongsTo, etc.)
dispatches        → class → event
listens_to        → listener → event
queues            → class → job
notifies          → class → notification
authorizes        → controller → policy
schedules         → scheduler → command
migrates          → migration → table
```

## Analyzer-Specific Result Schemas

### Routes Result

```json
{
    "routes": [
        {
            "id": "route::get::/api/users",
            "uri": "/api/users",
            "methods": ["GET"],
            "name": "users.index",
            "controller": "App\\Http\\Controllers\\UserController",
            "action": "index",
            "middleware": ["api", "auth:sanctum"],
            "prefix": "api",
            "domain": null,
            "where": {},
            "parameters": [],
            "file": {
                "path": "routes/api.php",
                "line_start": 15,
                "line_end": 15
            }
        }
    ]
}
```

### Controllers Result

```json
{
    "controllers": [
        {
            "id": "controller::App\\Http\\Controllers\\UserController",
            "fqcn": "App\\Http\\Controllers\\UserController",
            "name": "UserController",
            "namespace": "App\\Http\\Controllers",
            "parent": "App\\Http\\Controllers\\Controller",
            "interfaces": [],
            "traits": ["App\\Http\\Traits\\HasApiResponse"],
            "methods": [
                {
                    "id": "controller_method::App\\Http\\Controllers\\UserController::index",
                    "name": "index",
                    "visibility": "public",
                    "parameters": [
                        {
                            "name": "request",
                            "type": "Illuminate\\Http\\Request",
                            "nullable": false,
                            "default": null
                        }
                    ],
                    "return_type": "Illuminate\\Http\\JsonResponse",
                    "attributes": [],
                    "line_start": 25,
                    "line_end": 35
                }
            ],
            "dependencies": [
                {
                    "fqcn": "App\\Services\\UserService",
                    "parameter": "userService",
                    "type": "constructor"
                }
            ],
            "file": {
                "path": "app/Http/Controllers/UserController.php",
                "line_start": 10,
                "line_end": 80
            }
        }
    ]
}
```

### Models Result

```json
{
    "models": [
        {
            "id": "model::App\\Models\\User",
            "fqcn": "App\\Models\\User",
            "name": "User",
            "namespace": "App\\Models",
            "table": "users",
            "table_source": "declared",
            "relationships": [
                {
                    "id": "model_relationship::App\\Models\\User::orders",
                    "name": "orders",
                    "type": "hasMany",
                    "related_model": "App\\Models\\Order",
                    "foreign_key": "user_id",
                    "local_key": "id",
                    "pivot_table": null,
                    "through_model": null,
                    "to_many": true,
                    "polymorphic": false,
                    "line": 42
                }
            ],
            "scopes": ["active", "verified"],
            "casts": {
                "email_verified_at": "datetime",
                "password": "hashed"
            },
            "fillable": ["name", "email", "password"],
            "guarded": null,
            "hidden": ["password", "remember_token"],
            "appends": ["full_name"],
            "observers": ["App\\Observers\\UserObserver"],
            "events": {
                "created": "App\\Events\\UserCreated"
            },
            "factory": "Database\\Factories\\UserFactory",
            "parent": null,
            "interfaces": ["Illuminate\\Contracts\\Auth\\Authenticatable"],
            "traits": ["Illuminate\\Database\\Eloquent\\Factories\\HasFactory"],
            "methods": [],
            "abstract": false,
            "file": {
                "path": "app/Models/User.php",
                "line_start": 10,
                "line_end": 95
            }
        }
    ]
}
```

#### `table_source`

How the table name was determined:

| Value        | Meaning                                                    |
| ------------ | ---------------------------------------------------------- |
| `declared`   | Read from `protected $table`                               |
| `convention` | Derived from the class name by Laravel's naming convention |

A `convention` name is a reproduction of what Laravel's inflector would
compute at runtime. CodeAtlas never executes application code, so it
cannot call that inflector; English pluralization has a long tail that
no static rule set covers (`roof` → `roofs` but `leaf` → `leaves`).
Consumers should present a `convention` table as derived, not as read —
the UI tags the node `table-inferred` and labels the value accordingly.

#### Relationship fields

`type` is the Eloquent method name exactly as written: `hasOne`,
`hasMany`, `belongsTo`, `belongsToMany`, `hasOneThrough`,
`hasManyThrough`, `morphTo`, `morphOne`, `morphMany`, `morphToMany`,
`morphedByMany`. `to_many` and `polymorphic` are derived from it so a
consumer need not keep its own table.

`related_model` is `null` for `morphTo`, whose target is decided at
runtime by a stored type column. No `HasRelationship` edge is emitted
for such a relationship.

`foreign_key` and `local_key` are reported only where the method
signature places them unambiguously — `hasOne`, `hasMany` and
`belongsTo`. `belongsToMany`'s second argument is the pivot table, which
is reported as `pivot_table`; the `*Through` relations name an
intermediate class, reported as `through_model`. Undeclared keys are
`null` rather than filled in with the convention Laravel would apply.

#### Mass assignment

`fillable` and `guarded` are `null` when the model does not declare
them, and an array when it does — including the empty array. The
distinction matters: `protected $guarded = []` disables mass-assignment
protection, while a model that never mentions `$guarded` has not done
that. A model with `guarded: []` and no `fillable` is tagged
`mass-assignable`.

#### Omissions

`parent` records the parent class even when it is
`Illuminate\Database\Eloquent\Model`, but no `Extends` edge is emitted
for a framework parent: that every model extends `Model` is a fact about
Laravel, not about the codebase being mapped, and the edge would invent
a `model::` node for a framework class. A model extending another
application model is single-table inheritance and does get an edge.

`factory` is reported only for a model that uses `HasFactory`, since the
naming convention is what that trait applies. A `newFactory()` override
is not followed — it returns a factory at runtime.

### Services Result

```json
{
    "services": [
        {
            "id": "service::App\\Services\\UserService",
            "fqcn": "App\\Services\\UserService",
            "name": "UserService",
            "interface": "App\\Contracts\\UserServiceInterface",
            "dependencies": [
                {
                    "fqcn": "App\\Repositories\\UserRepository",
                    "parameter": "userRepository",
                    "type": "constructor"
                },
                {
                    "fqcn": "App\\Services\\EmailService",
                    "parameter": "emailService",
                    "type": "constructor"
                }
            ],
            "methods": [
                {
                    "name": "createUser",
                    "visibility": "public",
                    "return_type": "App\\Models\\User",
                    "calls": [
                        "App\\Repositories\\UserRepository::create",
                        "App\\Services\\EmailService::sendWelcome"
                    ]
                }
            ],
            "file": {
                "path": "app/Services/UserService.php",
                "line_start": 8,
                "line_end": 65
            }
        }
    ]
}
```

### Repositories Result

A repository is the layer between a service and a model, so its result answers
two questions the other analyzers cannot: **which model does this repository
speak for**, and **which of its methods actually run queries**.

```json
{
    "repositories": [
        {
            "id": "repository::App\\Repositories\\UserRepository",
            "fqcn": "App\\Repositories\\UserRepository",
            "name": "UserRepository",
            "namespace": "App\\Repositories",
            "interface": "App\\Contracts\\UserRepositoryInterface",
            "model": "App\\Models\\User",
            "model_source": "constructor",
            "parent": "App\\Repositories\\BaseRepository",
            "interfaces": ["App\\Contracts\\UserRepositoryInterface"],
            "traits": ["App\\Repositories\\Concerns\\Paginates"],
            "query_methods": ["find", "findByEmail", "activePaginated"],
            "methods": [
                {
                    "name": "findByEmail",
                    "visibility": "public",
                    "parameters": [
                        {
                            "name": "email",
                            "type": "string",
                            "nullable": false,
                            "default": null
                        }
                    ],
                    "return_type": "?App\\Models\\User",
                    "attributes": [],
                    "line_start": 28,
                    "line_end": 34,
                    "calls": ["App\\Models\\User::query"],
                    "queries": ["query", "where", "first"]
                }
            ],
            "dependencies": [
                {
                    "fqcn": "App\\Models\\User",
                    "parameter": "model",
                    "type": "constructor"
                }
            ],
            "abstract": false,
            "file": {
                "path": "app/Repositories/UserRepository.php",
                "line_start": 12,
                "line_end": 88
            }
        }
    ]
}
```

#### `model` and `model_source`

`model` is the model FQCN this repository is inferred to operate on, and
`model_source` records **how that was inferred**, because the four routes to it
are not equally reliable. The analyzer takes the first that yields a result, in
this order:

| `model_source` | Inferred from                                      | Example                                |
| -------------- | -------------------------------------------------- | -------------------------------------- |
| `constructor`  | A constructor dependency in the model namespace    | `__construct(private User $model)`     |
| `property`     | A class-constant or string property naming a model | `protected $model = User::class;`      |
| `static_call`  | Static calls on a model class inside method bodies | `User::query()->where(...)`            |
| `return_type`  | A method return type in the model namespace        | `public function find(int $id): ?User` |

`model` and `model_source` are both `null` when none of the four applies. A
repository with no inferable model is reported as such rather than guessed at:
`model_source` exists so a consumer can tell a declared relationship from an
inferred one, and the UI can present a `return_type` inference more tentatively
than a `constructor` one.

When a model is inferred, the repository emits a `DependsOn` edge to
`model::{fqcn}` carrying `model_source` in its metadata. Where the inference
came from a static call, the usual `Calls` edge to that model is emitted too.

#### `queries` and `query_methods`

`queries` lists the query-builder and model method names invoked in a method
body, in source order, after the receiver resolves to the repository's model or
to a query builder. `query_methods` is the list of method names whose `queries`
is non-empty — the repository's actual data-access surface, as opposed to its
mapping and formatting helpers.

Neither field claims to be SQL. CodeAtlas does not execute code, so a query
assembled dynamically, or one reached through a receiver the call-site resolver
cannot type, contributes nothing to either field rather than a guess.

### Events Result

The `listeners[].source`, `dispatch_sites`, `namespace`, `abstract`,
`interfaces` and `traits` fields were added when the analyzer shipped in
v0.4.0; everything that was already specified is unchanged.

```json
{
    "events": [
        {
            "id": "event::App\\Events\\UserRegistered",
            "fqcn": "App\\Events\\UserRegistered",
            "name": "UserRegistered",
            "namespace": "App\\Events",
            "listeners": [
                {
                    "fqcn": "App\\Listeners\\SendWelcomeEmail",
                    "name": "SendWelcomeEmail",
                    "queued": true,
                    "queue": "emails",
                    "connection": "redis",
                    "source": "declared"
                }
            ],
            "dispatched_by": ["App\\Services\\UserService::createUser"],
            "dispatch_sites": [
                {
                    "origin": "App\\Services\\UserService::createUser",
                    "class": "App\\Services\\UserService",
                    "method": "createUser",
                    "style": "helper",
                    "line": 42
                }
            ],
            "properties": [
                {
                    "name": "user",
                    "type": "App\\Models\\User"
                }
            ],
            "implements_should_broadcast": false,
            "abstract": false,
            "interfaces": [],
            "traits": [],
            "file": {
                "path": "app/Events/UserRegistered.php",
                "line_start": 8,
                "line_end": 25
            }
        }
    ],
    "listeners": [
        {
            "id": "listener::App\\Listeners\\SendWelcomeEmail",
            "fqcn": "App\\Listeners\\SendWelcomeEmail",
            "name": "SendWelcomeEmail",
            "namespace": "App\\Listeners",
            "handles": "App\\Events\\UserRegistered",
            "source": "declared",
            "queued": true,
            "queue": "emails",
            "connection": "redis",
            "abstract": false,
            "methods": ["handle", "failed"],
            "file": {
                "path": "app/Listeners/SendWelcomeEmail.php",
                "line_start": 10,
                "line_end": 30
            }
        }
    ]
}
```

#### `source` — how a listener was paired to its event

Nothing in PHP states the pairing uniformly, so the analyzer reports how
it learned of each one rather than flattening three different kinds of
knowledge into one claim. `null` means nothing in the project pairs the
listener at all.

| Value       | Read from                     | Strength                                                            |
| ----------- | ----------------------------- | ------------------------------------------------------------------- |
| `declared`  | a provider's `$listen` array  | Stated outright; both sides named.                                  |
| `type_hint` | the `handle()` parameter type | Inferred. Relies on auto-discovery, which a project can switch off. |
| `runtime`   | an `Event::listen()` call     | Inferred. Only the line that runs decides it.                       |

When more than one source names the same pairing, the strongest wins, in
that order. A listener paired by anything but `declared` carries the
`listener-inferred` tag, and the UI labels it "(inferred)".

#### `dispatch_sites[].style` — how an event is dispatched

| Value               | Form                                              |
| ------------------- | ------------------------------------------------- |
| `helper`            | `event(new OrderPlaced($order))`                  |
| `static`            | `OrderPlaced::dispatch($order)`                   |
| `facade`            | `Event::dispatch(new OrderPlaced($order))`        |
| `instance`          | `$dispatcher->dispatch(new OrderPlaced($order))`  |
| `model_declaration` | `$dispatchesEvents = ['created' => …]` on a model |

`model_declaration` is the one that is not a call site: Laravel fires it,
so the model really does dispatch the event, and omitting it would report
such an event as never dispatched. Its `method` names the Eloquent hook —
`created`, `updated`, `deleted` — because no method exists to name.

Dispatches whose event cannot be named without executing the application,
such as `$dispatcher->dispatch($event)` with a variable, are reported as
nothing rather than guessed at.

#### Edges

`listens_to` runs **listener → event**, as fixed above. `dispatches` runs
**dispatcher → event**, one edge per dispatching class rather than per
call site: `Edge::make` derives an edge's ID from source, target and type,
so two edges between the same pair would collapse into one and lose a
label. The per-site detail lives in `dispatch_sites`.

The `dispatches` edge for a `model_declaration` belongs to the **model
analyzer**, which emits it from the same declaration; the event analyzer
reads it for `dispatched_by` and emits no edge, so the two packages never
write the same source→target→type.

### Jobs Result

```json
{
    "jobs": [
        {
            "id": "job::App\\Jobs\\SendInvoice",
            "fqcn": "App\\Jobs\\SendInvoice",
            "name": "SendInvoice",
            "namespace": "App\\Jobs",
            "queue": "invoices",
            "connection": "redis",
            "tries": 5,
            "timeout": 120,
            "backoff": [10, 30, 60],
            "unique": true,
            "uniqueness": "until_processing",
            "batch": true,
            "queued": true,
            "abstract": false,
            "chain": ["App\\Jobs\\SettleOrder"],
            "chains": [
                {
                    "jobs": [
                        "App\\Jobs\\SendInvoice",
                        "App\\Jobs\\SettleOrder"
                    ],
                    "origin": "App\\Services\\OrderService::chained",
                    "line": 42
                }
            ],
            "middleware": ["Illuminate\\Queue\\Middleware\\RateLimited"],
            "methods": ["handle", "failed"],
            "dispatched_by": ["App\\Http\\Controllers\\OrderController::store"],
            "dispatch_sites": [
                {
                    "class": "App\\Http\\Controllers\\OrderController",
                    "method": "store",
                    "origin": "App\\Http\\Controllers\\OrderController::store",
                    "style": "static",
                    "delayed": false,
                    "line": 18
                }
            ],
            "referenced_only": false,
            "file": {
                "path": "app/Jobs/SendInvoice.php",
                "line_start": 10,
                "line_end": 45
            }
        }
    ]
}
```

#### Job fields

| Field             | Type           | Meaning                                                                                                                                                 |
| ----------------- | -------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `queue`           | `string\|null` | `$queue`, or null when undeclared. Laravel's default lives in config, which static analysis cannot see — null means "not stated here", never "default". |
| `connection`      | `string\|null` | `$connection`, same rule.                                                                                                                               |
| `tries`           | `int\|null`    | `$tries`, read as a number. A literal `3` and the string `"3"` are different values, and only the first is a `tries`.                                   |
| `timeout`         | `int\|null`    | `$timeout`, in seconds.                                                                                                                                 |
| `backoff`         | `int[]`        | `$backoff`. Laravel accepts `15` and `[15]` alike; both are reported as a list. `[]` means undeclared.                                                  |
| `queued`          | `bool`         | Implements `ShouldQueue`.                                                                                                                               |
| `unique`          | `bool`         | Implements either uniqueness contract.                                                                                                                  |
| `uniqueness`      | `string\|null` | `unique` or `until_processing`. The distinction decides whether a crashed worker blocks the job forever, so it is not flattened into `unique`.          |
| `batch`           | `bool`         | Uses the `Batchable` trait.                                                                                                                             |
| `abstract`        | `bool`         | An abstract base job, never dispatched directly.                                                                                                        |
| `chain`           | `string[]`     | The jobs that run after this one, across every chain it appears in.                                                                                     |
| `chains`          | `object[]`     | Each chain in full, in declared order, with where it was declared.                                                                                      |
| `middleware`      | `string[]`     | Classes returned by `middleware()`. A dynamically built list reports `[]` rather than a partial reading.                                                |
| `dispatched_by`   | `string[]`     | Deduped `Class::method` origins, in first-seen order.                                                                                                   |
| `dispatch_sites`  | `object[]`     | Every call site, with its style and whether a `delay()` was chained.                                                                                    |
| `referenced_only` | `bool`         | True for a job named by a dispatch or a chain whose class is not in the scanned source — a package's job, or one outside `app/Jobs`.                    |

#### Dispatch styles

`style` records how the job was dispatched, because it decides whether the job
queues at all.

| Style            | Source                                            | Queues |
| ---------------- | ------------------------------------------------- | ------ |
| `helper`         | `dispatch(new Job)`                               | yes    |
| `static`         | `Job::dispatch()`, `dispatchIf`, `dispatchUnless` | yes    |
| `facade`         | `Bus::dispatch(new Job)`                          | yes    |
| `instance`       | `$this->bus->dispatch(new Job)`                   | yes    |
| `chain`          | `Bus::chain([...])`                               | yes    |
| `batch`          | `Bus::batch([...])`                               | yes    |
| `sync`           | `dispatchSync`, `dispatch_sync`, `dispatchNow`    | no     |
| `after_response` | `dispatchAfterResponse`                           | no     |

A `ShouldQueue` job every one of whose dispatches is `sync` or
`after_response` never reaches a queue, and is tagged `not-actually-queued`.

#### Job edges

One `queues` edge per dispatching class, not per call site: edge identity is
source + target + type, so two edges between the same pair would collapse and
lose a label. A chain additionally emits `queues` edges job → job for each
link, labelled `then`, and one from the class that declared the chain to its
head job — `Bus::chain([...])` is not a dispatch call, so without it the chain
would float in the graph with nothing pointing into it.

### Middleware Result

```json
{
    "middleware": [
        {
            "id": "middleware::auth",
            "alias": "auth",
            "fqcn": "App\\Http\\Middleware\\Authenticate",
            "type": "route",
            "parameters": ["guard"],
            "groups": ["web", "api"],
            "priority": 1,
            "global": false,
            "framework": false,
            "used_by_routes": [
                "route::get::/api/users",
                "route::post::/api/users"
            ],
            "file": {
                "path": "app/Http/Middleware/Authenticate.php",
                "line_start": 8,
                "line_end": 22
            }
        },
        {
            "id": "middleware::can",
            "alias": "can",
            "fqcn": "Illuminate\\Auth\\Middleware\\Authorize",
            "type": "route",
            "parameters": [],
            "groups": [],
            "priority": null,
            "global": true,
            "framework": true,
            "used_by_routes": ["route::get::/orders/{order}"],
            "file": null
        }
    ]
}
```

#### Middleware Laravel supplies

`framework: true` marks middleware that Laravel provides and the
application never registered. A route writing `->middleware('can:view,order')`
or `'auth'` names a real class that lives in the framework and appears in
no scanned file, so `file` is `null` while `fqcn` still names the class.

Such an entry appears only when something in the application refers to it:
a route, or a group member such as `appendToGroup('api', ['throttle:60,1'])`.
The alias table is not a list of nodes to emit — an application that never
writes `precognitive` does not carry it in its map.

Two names deliberately produce no entry. `subscribed` exists only when
Laravel Spark is installed, which an application's source does not show.
And a name that is neither the application's nor Laravel's — a deleted
alias, or one registered somewhere CodeAtlas does not read — stays
unresolved rather than being given an invented class.

The `throttle` alias resolves to `ThrottleRequestsWithRedis` when the
application calls `$middleware->throttleWithRedis()`, and to
`ThrottleRequests` otherwise.

Laravel 10 and earlier list these aliases in the application's own
`app/Http/Kernel.php`, so there they are ordinary registrations and
`framework` is `false`.

### Policies Result

```json
{
    "policies": [
        {
            "id": "policy::App\\Policies\\OrderPolicy",
            "fqcn": "App\\Policies\\OrderPolicy",
            "name": "OrderPolicy",
            "namespace": "App\\Policies",
            "model": "App\\Models\\Order",
            "model_source": "registered",
            "registered": true,
            "abilities": [
                {
                    "name": "view",
                    "parameters": ["App\\Models\\User", "App\\Models\\Order"],
                    "return_type": "bool",
                    "line_start": 18,
                    "line_end": 21
                }
            ],
            "before_hook": true,
            "after_hook": false,
            "checked_by": ["App\\Http\\Controllers\\OrderController"],
            "checks": [
                {
                    "class": "App\\Http\\Controllers\\OrderController",
                    "method": "show",
                    "ability": "view",
                    "style": "authorize",
                    "subject": "App\\Models\\Order",
                    "enforces": true,
                    "route": null,
                    "line": 32
                }
            ],
            "unchecked_abilities": ["delete"],
            "unimplemented_abilities": ["archive"],
            "parent": null,
            "interfaces": [],
            "traits": ["Illuminate\\Auth\\Access\\HandlesAuthorization"],
            "abstract": false,
            "file": {
                "path": "app/Policies/OrderPolicy.php",
                "line_start": 12,
                "line_end": 60
            }
        }
    ],
    "gates": [
        {
            "id": "gate::view-admin-dashboard",
            "ability": "view-admin-dashboard",
            "defined_in": "App\\Providers\\AuthServiceProvider",
            "handler": "App\\Policies\\AdminPolicy::dashboard",
            "closure": false,
            "checked_by": [],
            "checks": [],
            "file": {
                "path": "app/Providers/AuthServiceProvider.php",
                "line_start": 41,
                "line_end": 41
            }
        }
    ]
}
```

#### Policy fields

| Field                     | Type           | Notes                                                                 |
| ------------------------- | -------------- | --------------------------------------------------------------------- |
| `model`                   | string \| null | The model this policy guards; `null` when nothing determined it       |
| `model_source`            | string \| null | How `model` was determined — see below; `null` with no model          |
| `registered`              | bool           | Named by `$policies`, `Gate::policy()` or `#[UsePolicy]`              |
| `abilities`               | array          | Public methods other than `before`, `after` and the constructor       |
| `before_hook`             | bool           | Declares `before()`, which can grant every ability at once            |
| `after_hook`              | bool           | Declares `after()`                                                    |
| `checked_by`              | array          | The classes that check this policy, each named once                   |
| `checks`                  | array          | Every authorization check that resolves to this policy, with its line |
| `unimplemented_abilities` | array          | Abilities checked against this policy that it declares no method for  |

#### Model sources

Ordered by confidence, highest first. The first that yields a result wins,
and which one it was travels with the model.

| Source       | Read from                                                    | Declared? |
| ------------ | ------------------------------------------------------------ | --------- |
| `registered` | `$policies` map, or `Gate::policy(Order::class, ...)`        | yes       |
| `attribute`  | `#[UsePolicy(OrderPolicy::class)]` on the model              | yes       |
| `type_hint`  | An ability's second parameter: `view(User $u, Order $order)` | yes       |
| `convention` | `OrderPolicy` → `App\Models\Order`, Laravel's auto-discovery | no        |

#### Check styles

A check that throws stops the request; one that returns a boolean only
informs a branch, so an ignored result is a bug the graph can show.

| Style            | Written as                         | Throws? |
| ---------------- | ---------------------------------- | ------- |
| `authorize`      | `$this->authorize('view', $order)` | yes     |
| `gate_authorize` | `Gate::authorize('view', $order)`  | yes     |
| `gate_allows`    | `Gate::allows('view', $order)`     | no      |
| `gate_denies`    | `Gate::denies('view', $order)`     | no      |
| `gate_any`       | `Gate::any([...], $order)`         | no      |
| `gate_none`      | `Gate::none([...], $order)`        | no      |
| `can`            | `$user->can('view', $order)`       | no      |
| `cannot`         | `$user->cannot('view', $order)`    | no      |
| `middleware`     | `->middleware('can:view,order')`   | yes     |
| `middleware`     | `->middleware('can:view,order')`   | yes     |

#### Policy and gate edges

- `Authorizes`: `policy::{fqcn}` → `model::{fqcn}`, one per policy with a
  model. Labelled `model` when declared and `model (inferred)` when read
  from convention, so a guess never reads as a fact.
- `Calls`: the checking node → `policy::{fqcn}` or `gate::{ability}`, one
  edge per checking node rather than per call site, labelled with the
  ability or a count. `Edge::make` derives identity from source, target and
  type, so two edges between the same pair would collapse and lose a label.
- A `can:` route middleware check starts at the route, not at the route
  file: `route::{verb}::{uri}` → `policy::{fqcn}`. A route file is not a
  class and has no node, so without this a policy authorized only by
  middleware would have nothing pointing at it — which is exactly the
  finding worth seeing. The `route` field on the check carries the
  qualifier, and `null` there means the check sits in a class body.
- `Calls`: `gate::{ability}` → `policy::{fqcn}` when a gate is backed by a
  policy method, labelled with the method name. A policy behind a gate that
  something checks is reached, so it is not reported as unchecked.
- A gate emits no `Authorizes` edge: a gate ability is not model-scoped.

### Schedule Result

```json
{
    "schedule": [
        {
            "id": "schedule::prune-expired-tokens",
            "command": "sanctum:prune-expired",
            "type": "artisan",
            "expression": "0 * * * *",
            "frequency": "hourly",
            "timezone": "UTC",
            "without_overlapping": true,
            "run_in_background": false,
            "output": "/dev/null",
            "file": {
                "path": "app/Console/Kernel.php",
                "line_start": 18,
                "line_end": 18
            }
        }
    ]
}
```

### Dependencies Result

```json
{
    "dependencies": [
        {
            "source": "controller::App\\Http\\Controllers\\UserController",
            "target": "service::App\\Services\\UserService",
            "type": "constructor_injection",
            "depth": 0
        },
        {
            "source": "service::App\\Services\\UserService",
            "target": "service::App\\Services\\EmailService",
            "type": "constructor_injection",
            "depth": 1
        },
        {
            "source": "service::App\\Services\\UserService",
            "target": "model::App\\Models\\User",
            "type": "method_call",
            "depth": 2
        }
    ]
}
```

## Errors Schema

```json
{
    "errors": [
        {
            "analyzer": "routes",
            "severity": "warning",
            "message": "Could not parse routes/channels.php",
            "file": "routes/channels.php",
            "line": null,
            "exception": "PhpParser\\Error"
        }
    ]
}
```

## Versioning

The JSON schema is versioned independently:

- `1.x.x` — stable, backward-compatible additions only
- Breaking changes → major version bump
- The `$schema` URL must always be present
- UI must check `version` and handle unknown fields gracefully
