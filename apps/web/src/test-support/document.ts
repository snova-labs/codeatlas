import type {
  AnalysisDocument,
  AnalysisEdge,
  AnalysisNode,
  EdgeType,
  NodeType,
} from '../types/analysis';

/**
 * Builders for small, explicit analysis documents.
 *
 * UI behaviour tests used to assert against src/fixtures/analysis.json, which
 * coupled every one of them to whichever demo app the backend last analyzed:
 * regenerating the fixture broke sixteen tests that had nothing to do with the
 * change. These builders let a test state exactly the graph it needs, so it
 * fails only when the behaviour it covers actually breaks.
 *
 * The demo fixture is still tested — see fixtures/analysis.contract.test.ts —
 * but as one contract check against the real pipeline output, which is the
 * thing that *should* break when the backend changes shape.
 */

/** Node IDs follow the `{type}::{qualifier}` convention from JSON_SCHEMA.md. */
function partsOf(id: string): { type: NodeType; qualifier: string } {
  const separator = id.indexOf('::');

  if (separator === -1) {
    throw new Error(`Test node id "${id}" must follow the {type}::{qualifier} convention.`);
  }

  return {
    type: id.slice(0, separator) as NodeType,
    qualifier: id.slice(separator + 2),
  };
}

/**
 * A graph node. Type and label are derived from the ID so a test can say
 * `node('service::App\\Services\\OrderService')` and nothing else.
 */
export function node(id: string, overrides: Partial<AnalysisNode> = {}): AnalysisNode {
  const { type, qualifier } = partsOf(id);
  const label = qualifier.includes('\\') ? (qualifier.split('\\').pop() ?? qualifier) : qualifier;

  return {
    id,
    type,
    label,
    group: null,
    file: null,
    metadata: {},
    tags: [],
    ...overrides,
  };
}

/** An edge, with the ID derived the same way the PHP `Edge::make` does. */
export function edge(
  source: string,
  target: string,
  type: EdgeType,
  overrides: Partial<AnalysisEdge> = {},
): AnalysisEdge {
  return {
    id: `edge::${type}::${source}->${target}`,
    source,
    target,
    type,
    label: null,
    metadata: {},
    ...overrides,
  };
}

/** A whole document wrapping the given graph; everything else is plausible filler. */
export function document(
  graph: { nodes?: AnalysisNode[]; edges?: AnalysisEdge[] } = {},
  overrides: Partial<AnalysisDocument> = {},
): AnalysisDocument {
  return {
    $schema: 'https://codeatlas.dev/schema/v1/analysis.json',
    version: '1.0.0',
    project: {
      name: 'demo/test-app',
      path: '/demo/test-app',
      framework: 'laravel',
      framework_version: '^11.0',
      php_version: '^8.3',
    },
    analysis: {
      timestamp: '2026-01-01T00:00:00+00:00',
      duration_ms: 0,
      analyzers: ['routes', 'middleware', 'controllers', 'services', 'repositories'],
    },
    graph: {
      nodes: graph.nodes ?? [],
      edges: graph.edges ?? [],
    },
    results: {},
    errors: [],
    ...overrides,
  };
}
