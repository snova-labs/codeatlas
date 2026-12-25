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

export function isRouteMetadata(m: Record<string, unknown>): m is Record<string, unknown> & RouteMetadata {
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
  return typeof m['fqcn'] === 'string' && Array.isArray(m['methods']) && Array.isArray(m['dependencies']);
}

/** Middleware analyzer node metadata (JSON_SCHEMA.md middleware result). */
export interface MiddlewareMetadata {
  alias: string | null;
  fqcn: string | null;
  parameters: string[];
  groups: string[];
  priority: number | null;
  global: boolean;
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
