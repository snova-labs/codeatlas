/**
 * TypeScript mirror of the CodeAtlas JSON schema (JSON_SCHEMA.md).
 * The UI only ever consumes this shape — never PHP.
 */

export type NodeType =
  | 'route'
  | 'controller'
  | 'controller_method'
  | 'interface'
  | 'trait'
  | 'middleware'
  | 'middleware_group'
  | 'service'
  | 'repository'
  | 'model'
  | 'model_relationship'
  | 'event'
  | 'listener'
  | 'job'
  | 'notification'
  | 'policy'
  | 'policy_method'
  | 'gate'
  | 'command'
  | 'schedule_entry'
  | 'migration'
  | 'factory'
  | 'seeder'
  | 'provider'
  | 'config'
  | 'view';

export type EdgeType =
  | 'routes_to'
  | 'calls'
  | 'depends_on'
  | 'extends'
  | 'implements'
  | 'uses_trait'
  | 'uses_middleware'
  | 'has_relationship'
  | 'dispatches'
  | 'listens_to'
  | 'queues'
  | 'notifies'
  | 'authorizes'
  | 'schedules'
  | 'migrates';

export interface FileReference {
  path: string;
  absolute_path?: string;
  type?: string;
  line_start: number | null;
  line_end: number | null;
}

export interface AnalysisNode {
  id: string;
  type: NodeType;
  label: string;
  group: string | null;
  file: FileReference | null;
  metadata: Record<string, unknown>;
  tags: string[];
}

/** Route analyzer node metadata (JSON_SCHEMA.md routes result). */
export interface RouteMetadata {
  uri: string;
  methods: string[];
  name: string | null;
  controller: string | null;
  action: string | null;
  is_closure: boolean;
  middleware: string[];
  prefix: string | null;
  domain: string | null;
  where: Record<string, string>;
  parameters: string[];
  line: number | null;
}

export function isRouteMetadata(
  m: Record<string, unknown>,
): m is Record<string, unknown> & RouteMetadata {
  return typeof m['uri'] === 'string' && Array.isArray(m['methods']);
}

/** Controller analyzer node metadata (JSON_SCHEMA.md controllers result). */
export interface ControllerParameter {
  name: string;
  type: string | null;
  nullable: boolean;
  default: string | null;
}

export interface ControllerMethod {
  name: string;
  visibility: string;
  parameters: ControllerParameter[];
  return_type: string | null;
  attributes: string[];
  line_start: number;
  line_end: number;
  /** Resolved call sites — services and repositories only. */
  calls?: string[];
  /** Query-builder methods invoked — repositories only. */
  queries?: string[];
}

export interface ControllerDependency {
  fqcn: string;
  parameter: string;
  type: string;
}

export interface ControllerMetadata {
  fqcn: string;
  name: string;
  namespace: string | null;
  parent: string | null;
  interfaces: string[];
  traits: string[];
  methods: ControllerMethod[];
  dependencies: ControllerDependency[];
  abstract: boolean;
  invokable: boolean;
}

export function isControllerMetadata(
  m: Record<string, unknown>,
): m is Record<string, unknown> & ControllerMetadata {
  return (
    typeof m['fqcn'] === 'string' && Array.isArray(m['methods']) && Array.isArray(m['dependencies'])
  );
}

/** Middleware analyzer node metadata (JSON_SCHEMA.md middleware result). */
export interface MiddlewareMetadata {
  alias: string | null;
  fqcn: string | null;
  parameters: string[];
  groups: string[];
  priority: number | null;
  global: boolean;
  /**
   * True when Laravel supplies this middleware and the application never
   * registered it. Such a node has a real class but no file in the scanned
   * project, so the UI says where it comes from rather than leaving the
   * missing source looking like a gap in the analysis.
   */
  framework: boolean;
}

export function isMiddlewareMetadata(
  m: Record<string, unknown>,
): m is Record<string, unknown> & MiddlewareMetadata {
  return 'alias' in m && 'global' in m && Array.isArray(m['groups']);
}

/** Service analyzer node metadata (JSON_SCHEMA.md services result). */
export interface ServiceMetadata {
  fqcn: string;
  name: string;
  namespace: string | null;
  parent: string | null;
  /** The interface this service is bound to in the container, if any. */
  interface: string | null;
  interfaces: string[];
  traits: string[];
  methods: ControllerMethod[];
  dependencies: ControllerDependency[];
  abstract: boolean;
}

export function isServiceMetadata(
  m: Record<string, unknown>,
): m is Record<string, unknown> & ServiceMetadata {
  return typeof m['fqcn'] === 'string' && 'interface' in m && Array.isArray(m['methods']);
}

/**
 * How a repository's model was determined. Declared sources are facts about
 * the code; inferred ones are a reading of it, so the UI says which it had.
 * See JSON_SCHEMA.md "Repositories Result".
 */
export type ModelSource = 'constructor' | 'property' | 'static_call' | 'return_type';

export const DECLARED_MODEL_SOURCES: ModelSource[] = ['constructor', 'property'];

export function isModelSourceDeclared(source: ModelSource): boolean {
  return DECLARED_MODEL_SOURCES.includes(source);
}

/** Repository analyzer node metadata (JSON_SCHEMA.md repositories result). */
export interface RepositoryMetadata {
  fqcn: string;
  name: string;
  namespace: string | null;
  parent: string | null;
  interface: string | null;
  model: string | null;
  model_source: ModelSource | null;
  interfaces: string[];
  traits: string[];
  query_methods: string[];
  methods: ControllerMethod[];
  dependencies: ControllerDependency[];
  abstract: boolean;
}

export function isRepositoryMetadata(
  m: Record<string, unknown>,
): m is Record<string, unknown> & RepositoryMetadata {
  return typeof m['fqcn'] === 'string' && 'model_source' in m && Array.isArray(m['query_methods']);
}

/** How a model's table name was determined (JSON_SCHEMA.md models result). */
export type TableSource = 'declared' | 'convention';

/**
 * Every Eloquent relationship method the model analyzer recognises.
 * The value is the method name exactly as it is written in the model.
 */
export type RelationType =
  | 'hasOne'
  | 'hasMany'
  | 'belongsTo'
  | 'belongsToMany'
  | 'hasOneThrough'
  | 'hasManyThrough'
  | 'morphTo'
  | 'morphOne'
  | 'morphMany'
  | 'morphToMany'
  | 'morphedByMany';

export interface ModelRelationship {
  id: string;
  name: string;
  type: RelationType;
  related_model: string | null;
  foreign_key: string | null;
  local_key: string | null;
  pivot_table: string | null;
  through_model: string | null;
  to_many: boolean;
  polymorphic: boolean;
  line: number;
}

/** Model analyzer node metadata (JSON_SCHEMA.md models result). */
export interface ModelMetadata {
  fqcn: string;
  name: string;
  namespace: string | null;
  table: string;
  table_source: TableSource;
  relationships: ModelRelationship[];
  scopes: string[];
  casts: Record<string, string>;
  /** null when the model does not declare it; [] is a declared empty list. */
  fillable: string[] | null;
  /** null when undeclared; [] means mass-assignment protection is off. */
  guarded: string[] | null;
  hidden: string[];
  appends: string[];
  observers: string[];
  events: Record<string, string>;
  factory: string | null;
  parent: string | null;
  interfaces: string[];
  traits: string[];
  methods: ControllerMethod[];
  abstract: boolean;
}

/** How a listener's event was established; see ListenerSource in the analyzer. */
export type ListenerSource = 'declared' | 'type_hint' | 'runtime';

/** The form a dispatch site took; see DispatchStyle in the analyzer. */
export type DispatchStyle = 'helper' | 'static' | 'facade' | 'instance' | 'model_declaration';

export interface EventListener {
  fqcn: string;
  name: string;
  queued: boolean;
  queue: string | null;
  connection: string | null;
  /** null when nothing in the project wires this listener to an event. */
  source: ListenerSource | null;
}

export interface DispatchSite {
  /** `App\Services\OrderService::place`, or the bare class. */
  origin: string;
  class: string;
  method: string | null;
  style: DispatchStyle;
  line: number;
}

export interface EventProperty {
  name: string;
  type: string | null;
}

export interface EventMetadata {
  fqcn: string;
  name: string;
  namespace: string | null;
  listeners: EventListener[];
  dispatched_by: string[];
  dispatch_sites: DispatchSite[];
  properties: EventProperty[];
  implements_should_broadcast: boolean;
  abstract: boolean;
  interfaces: string[];
  traits: string[];
}

export interface ListenerMetadata {
  fqcn: string;
  name: string;
  namespace: string | null;
  /** null when nothing names the event this listener handles. */
  handles: string | null;
  source: ListenerSource | null;
  queued: boolean;
  queue: string | null;
  connection: string | null;
  abstract: boolean;
  methods: string[];
}

/** How a job was dispatched. Decides whether it reaches a queue at all. */
export type JobDispatchStyle =
  'helper' | 'static' | 'facade' | 'instance' | 'chain' | 'batch' | 'sync' | 'after_response';

/** Which uniqueness contract a job implements, if any. */
export type JobUniqueness = 'unique' | 'until_processing';

export interface JobDispatchSite {
  class: string;
  method: string | null;
  origin: string;
  style: JobDispatchStyle;
  delayed: boolean;
  line: number;
}

export interface JobChain {
  jobs: string[];
  origin: string;
  line: number;
}

export interface JobMetadata {
  fqcn: string;
  name: string;
  namespace: string | null;
  queue: string | null;
  connection: string | null;
  tries: number | null;
  timeout: number | null;
  backoff: number[];
  unique: boolean;
  uniqueness: JobUniqueness | null;
  batch: boolean;
  queued: boolean;
  abstract: boolean;
  chain: string[];
  chains: JobChain[];
  middleware: string[];
  methods: string[];
  dispatched_by: string[];
  dispatch_sites: JobDispatchSite[];
  referenced_only: boolean;
}

/** Does this dispatch style put the job on a queue? */
export function isQueueingStyle(style: JobDispatchStyle): boolean {
  return style !== 'sync' && style !== 'after_response';
}

export function isJobMetadata(
  m: Record<string, unknown>,
): m is Record<string, unknown> & JobMetadata {
  return (
    typeof m['fqcn'] === 'string' &&
    typeof m['queued'] === 'boolean' &&
    Array.isArray(m['backoff']) &&
    Array.isArray(m['chain']) &&
    Array.isArray(m['dispatch_sites'])
  );
}

/**
 * How a policy was paired to its model, in confidence order.
 *
 * Named `PolicyModelSource` because `ModelSource` already means something
 * else here: how a *repository* was paired to its model. The two answer the
 * same kind of question about different things, and collapsing them would
 * let a repository's `constructor` be compared against a policy's
 * `registered`.
 */
export type PolicyModelSource = 'registered' | 'attribute' | 'type_hint' | 'convention';

/**
 * Did the code state the pairing, or did CodeAtlas infer it?
 *
 * Only the naming convention is a guess. A registration, an attribute and a
 * type hint are all written down in the source.
 */
export function isPolicyModelDeclared(source: PolicyModelSource): boolean {
  return source !== 'convention';
}

/** How an ability was checked. */
export type CheckStyle =
  | 'authorize'
  | 'gate_authorize'
  | 'gate_allows'
  | 'gate_denies'
  | 'gate_any'
  | 'gate_none'
  | 'can'
  | 'cannot'
  | 'middleware';

export interface AbilityCheck {
  class: string;
  method: string | null;
  ability: string;
  style: CheckStyle;
  subject: string | null;
  /** Whether a denial stops the request, rather than returning false. */
  enforces: boolean;
  /** The route this check sits on, or null when it is in a class body. */
  route: string | null;
  line: number;
}

export interface PolicyAbility {
  name: string;
  visibility: string;
  static: boolean;
  parameters: ControllerParameter[];
  return_type: string | null;
  line: number;
}

export interface PolicyMetadata {
  fqcn: string;
  name: string;
  namespace: string | null;
  /** null when no route resolved a model, rather than a guess. */
  model: string | null;
  model_source: PolicyModelSource | null;
  registered: boolean;
  abilities: PolicyAbility[];
  before_hook: boolean;
  after_hook: boolean;
  /** The classes that check this policy, each named once. */
  checked_by: string[];
  checks: AbilityCheck[];
  /** Checked somewhere but not declared here. */
  unimplemented_abilities: string[];
  /** Declared here but checked nowhere; empty when nothing checks the policy at all. */
  unchecked_abilities: string[];
  /** Whether a checked gate reaches this policy as its handler. */
  backs_gate: boolean;
  parent: string | null;
  interfaces: string[];
  traits: string[];
  abstract: boolean;
  line_start: number;
  line_end: number;
}

export interface GateMetadata {
  ability: string;
  defined_in: string | null;
  /** `Class::method`, or null for a closure gate. */
  handler: string | null;
  closure: boolean;
  checked_by: string[];
  checks: AbilityCheck[];
  line: number;
}

/** Whether a denial at this check stops the request. */
export function isEnforcingCheck(style: CheckStyle): boolean {
  return style === 'authorize' || style === 'gate_authorize' || style === 'middleware';
}

export function isPolicyMetadata(
  m: Record<string, unknown>,
): m is Record<string, unknown> & PolicyMetadata {
  return (
    typeof m['fqcn'] === 'string' &&
    typeof m['registered'] === 'boolean' &&
    typeof m['before_hook'] === 'boolean' &&
    Array.isArray(m['abilities']) &&
    Array.isArray(m['checked_by']) &&
    Array.isArray(m['checks'])
  );
}

export function isGateMetadata(
  m: Record<string, unknown>,
): m is Record<string, unknown> & GateMetadata {
  return (
    typeof m['ability'] === 'string' &&
    typeof m['closure'] === 'boolean' &&
    Array.isArray(m['checked_by']) &&
    Array.isArray(m['checks'])
  );
}

export function isEventMetadata(
  m: Record<string, unknown>,
): m is Record<string, unknown> & EventMetadata {
  return (
    typeof m['fqcn'] === 'string' &&
    Array.isArray(m['listeners']) &&
    Array.isArray(m['dispatched_by']) &&
    Array.isArray(m['properties']) &&
    typeof m['implements_should_broadcast'] === 'boolean'
  );
}

export function isListenerMetadata(
  m: Record<string, unknown>,
): m is Record<string, unknown> & ListenerMetadata {
  return (
    typeof m['fqcn'] === 'string' &&
    typeof m['queued'] === 'boolean' &&
    Array.isArray(m['methods']) &&
    (m['handles'] === null || typeof m['handles'] === 'string')
  );
}

/**
 * Whether a listener's pairing was stated outright rather than inferred.
 *
 * A `$listen` array names both sides. A `handle()` type-hint relies on
 * auto-discovery, which a project can switch off — so the pairing is real
 * in the code and may be absent at runtime, and the view says so.
 */
export function isListenerWiringDeclared(source: ListenerSource | null): boolean {
  return source === 'declared';
}

export function isModelMetadata(
  m: Record<string, unknown>,
): m is Record<string, unknown> & ModelMetadata {
  return (
    typeof m['fqcn'] === 'string' &&
    typeof m['table'] === 'string' &&
    Array.isArray(m['relationships'])
  );
}

/**
 * A model with `guarded: []` and no `fillable` has turned
 * mass-assignment protection off — a different state from one that
 * simply says nothing, which is why both fields are nullable.
 */
export function isMassAssignable(m: ModelMetadata): boolean {
  return (
    m.guarded !== null && m.guarded.length === 0 && (m.fillable === null || m.fillable.length === 0)
  );
}

export interface AnalysisEdge {
  id: string;
  source: string;
  target: string;
  type: EdgeType;
  label: string | null;
  metadata: Record<string, unknown>;
}

export interface AnalysisError {
  analyzer: string;
  severity: 'error' | 'warning' | 'info';
  message: string;
  file: string | null;
  line: number | null;
  exception?: string;
}

export interface AnalysisDocument {
  $schema: string;
  version: string;
  project: {
    name: string | null;
    path: string | null;
    framework: string | null;
    framework_version: string | null;
    php_version: string | null;
  };
  analysis: {
    timestamp: string;
    duration_ms: number;
    analyzers: string[];
  };
  graph: {
    nodes: AnalysisNode[];
    edges: AnalysisEdge[];
  };
  results: Record<string, unknown>;
  errors: AnalysisError[];
}
