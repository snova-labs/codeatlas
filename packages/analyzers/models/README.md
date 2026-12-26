# codeatlas/analyzer-models

Model analyzer for CodeAtlas. Extracts Eloquent models, **how they relate to one another**, and **which table each one maps to** — via AST, never regex, never executing code.

This is the analyzer the graph has been pointing at since v0.2.0. Controllers, services and repositories all emit `DependsOn` edges to `model::{fqcn}`, and until now every one of those endpoints was a placeholder the UI synthesized from the edge alone. With this package the request path terminates somewhere the graph knows something about.

## What it extracts

| Feature         | Detail                                                                             |
| --------------- | ---------------------------------------------------------------------------------- |
| Identity        | FQCN, short name, namespace, `abstract` flag, declaration line                     |
| Table           | The table the model maps to, **plus whether that was read or derived**             |
| Relationships   | Name, type, related model, keys, pivot table, through model, declaration line      |
| Scopes          | Local scopes, reported under the name a caller writes (`scopeActive` → `active`)   |
| Casts           | From `$casts` **and** from Laravel 11's `casts()` method                           |
| Mass assignment | `$fillable`, `$guarded`, `$hidden`, `$appends`, with declared-vs-absent kept apart |
| Events          | `$dispatchesEvents`, as Eloquent event → event class                               |
| Observers       | From `#[ObservedBy]`, `$observers`, **and** `Model::observe()` in a provider       |
| Factory         | The factory implied by `HasFactory`                                                |
| Inheritance     | Parent class, interfaces, traits (all FQCN-resolved)                               |

## Relationships are read, not inferred

A relationship is a method whose body calls `$this->hasMany(...)` or one of its siblings. The call _is_ the declaration, so unlike the repository analyzer's model inference, there is no provenance to record — it is reading the code, not interpreting it.

What _is_ interpreted is argument position, and only the unambiguous positions are read:

| Relationship                                            | Reported from arguments                                                       |
| ------------------------------------------------------- | ----------------------------------------------------------------------------- |
| `hasOne`, `hasMany`, `belongsTo`                        | related model, `foreign_key`, `local_key`                                     |
| `belongsToMany`                                         | related model, `pivot_table` (position 1 is the table, **not** a foreign key) |
| `hasOneThrough`, `hasManyThrough`                       | related model, `through_model`                                                |
| `morphOne`, `morphMany`, `morphToMany`, `morphedByMany` | related model only                                                            |
| `morphTo`                                               | nothing — it names no class at all                                            |

Undeclared keys stay `null` rather than being filled in with the convention Laravel would apply. Named arguments are skipped, because their position carries no meaning and reading them positionally would attach the wrong value to a key.

`morphTo` gets no `HasRelationship` edge: its target is decided at runtime by a stored type column, so there is nothing to point at and inventing one would be a fabrication.

## `table_source`, and why it exists

Laravel derives an undeclared table name at runtime as `Str::snake(Str::pluralStudly(class_basename($model)))`, which runs the class name through Doctrine's inflector. CodeAtlas never executes application code, so it cannot call that inflector and reproduces the convention itself.

That reproduction is approximate. English pluralization has a long tail — `roof` is `roofs` but `leaf` is `leaves`, `photo` is `photos` but `potato` is `potatoes` — and no static rule set gets all of it.

| `table_source` | Meaning                      |
| -------------- | ---------------------------- |
| `declared`     | Read from `protected $table` |
| `convention`   | Derived from the class name  |

Rather than hide the difference, every derived name is reported as `convention` and its node tagged `table-inferred`, so a consumer can tell a guess from a declaration and a reviewer knows which names to check. A model whose table matters exactly should declare `$table`.

## Casts come from two places

Laravel 11 moved casts from a `$casts` property to a `casts()` method. Both are read, with the method winning when both are present — a property-only reader reports nothing at all for a current model, which looks identical to a model that casts nothing.

## Declared-empty is not absent

`fillable` and `guarded` are `null` when the model does not declare them and an array when it does, **including the empty array**. `protected $guarded = []` disables mass-assignment protection; a model that never mentions `$guarded` has not done that. The two are different facts, and a model with `guarded: []` and no `fillable` is tagged `mass-assignable`.

## Observers span files

`Model::observe(SomeObserver::class)` lives in a service provider, not in the model, so a model-only pass cannot see it. The analyzer reads providers first and hands the result to the model extractor — the same shape the repository analyzer uses for container bindings. The `#[ObservedBy]` attribute form (single or array) and an `$observers` property are read from the model itself.

## Output

| Node type            | Emitted for                              |
| -------------------- | ---------------------------------------- |
| `model`              | Each model class, at `model::{fqcn}`     |
| `trait`, `interface` | Traits and interfaces a model references |
| `factory`            | The factory `HasFactory` implies         |

| Edge type          | Meaning                                   |
| ------------------ | ----------------------------------------- |
| `has_relationship` | Model → related model, **one per target** |
| `dispatches`       | Model → an event in `$dispatchesEvents`   |
| `extends`          | Model → parent **application** model      |
| `uses_trait`       | Model → trait                             |
| `implements`       | Model → interface                         |
| `depends_on`       | Model → its factory                       |

One `has_relationship` edge per related model, not one per relationship: edge identity is source + target + type, so a model declaring both `orders()` and `paidOrders()` against the same target would otherwise produce two edges that collapse into one and silently lose a label. The single edge is labelled `hasMany orders` or `3 relationships`, with every relationship in its metadata.

No `Extends` edge to `Illuminate\Database\Eloquent\Model`: that every model extends it is a fact about Laravel, not about the codebase being mapped. Traits are _not_ filtered this way — `SoftDeletes` and `HasFactory` change what a model does, so they are worth a node and an edge even though they ship with the framework.

## Usage

```php
use CodeAtlas\Analyzers\Models\ModelAnalyzer;
use CodeAtlas\Core\Parser\PhpParser;
use CodeAtlas\Scanner\Scanner;

$context = Scanner::default()->scan('/path/to/laravel-app');
$result = (new ModelAnalyzer(new PhpParser()))->analyze($context);
```

Output conforms to the **Models Result** section of `JSON_SCHEMA.md`.

## Testing

```bash
./vendor/bin/pest --testsuite=analyzer-models
```

## License

MIT
