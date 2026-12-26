import { describe, expect, it } from 'vitest';

import { parseAnalysisDocument } from '../lib/analysis-loader';
import { layoutGraph } from '../lib/graph-layout';
import fixtureRaw from './analysis.json?raw';

/**
 * The demo fixture is generated from the real pipeline
 * (`composer fixture:ui`), so it is the UI's standing check that the JSON
 * contract still holds. Unlike the behaviour suites — which build their own
 * graphs via test-support/document — these assertions are *meant* to fail
 * when the backend's output changes shape, because that is the signal to
 * look at the UI.
 */
describe('demo fixture contract', () => {
  const doc = parseAnalysisDocument(fixtureRaw);

  it('is the output of every analyzer shipped so far', () => {
    expect(doc.analysis.analyzers).toEqual([
      'routes',
      'middleware',
      'controllers',
      'services',
      'repositories',
      'models',
    ]);
    expect(doc.errors).toEqual([]);
  });

  it('is machine-independent, so regenerating produces no spurious diff', () => {
    expect(fixtureRaw).not.toContain('/home/');
    expect(doc.analysis.duration_ms).toBe(0);
  });

  it('carries a full route → controller → service → repository → model chain', () => {
    const hop = (source: string, target: string): boolean =>
      doc.graph.edges.some((e) => e.source === source && e.target === target);

    expect(hop('route::get::/orders', 'controller::App\\Http\\Controllers\\OrderController')).toBe(
      true,
    );
    expect(
      hop('controller::App\\Http\\Controllers\\OrderController', 'service::App\\Services\\OrderService'),
    ).toBe(true);
    expect(
      hop('service::App\\Services\\OrderService', 'repository::App\\Repositories\\OrderRepository'),
    ).toBe(true);
    expect(hop('repository::App\\Repositories\\OrderRepository', 'model::App\\Models\\Order')).toBe(
      true,
    );
  });

  it('exercises every node type the UI can render today', () => {
    const types = new Set(doc.graph.nodes.map((n) => n.type));

    expect([...types].sort()).toEqual([
      'controller',
      'factory',
      'interface',
      'middleware',
      'model',
      'repository',
      'route',
      'service',
      'trait',
    ]);
  });

  it('gives every node a unique ID, so none is dropped or keyed twice', () => {
    const ids = doc.graph.nodes.map((n) => n.id);

    expect(ids).toHaveLength(new Set(ids).size);
  });

  it('records both declared and inferred repository → model provenance', () => {
    const sources = doc.graph.edges
      .filter((e) => e.target.startsWith('model::'))
      .map((e) => e.metadata['model_source'])
      .filter((source) => source !== undefined);

    // OrderRepository names its model in the constructor; CustomerRepository
    // only in a property. Both are declared, by different routes.
    expect(sources).toContain('constructor');
    expect(sources).toContain('property');
  });

  it('records both declared and derived model table provenance', () => {
    const sources = doc.graph.nodes
      .filter((n) => n.type === 'model')
      .map((n) => n.metadata['table_source']);

    expect(sources).toContain('declared');
    expect(sources).toContain('convention');
  });

  it('connects models to one another', () => {
    const relationshipEdges = doc.graph.edges.filter((e) => e.type === 'has_relationship');

    expect(relationshipEdges.length).toBeGreaterThan(0);

    for (const edge of relationshipEdges) {
      expect(edge.source.startsWith('model::')).toBe(true);
      expect(edge.target.startsWith('model::')).toBe(true);
    }
  });

  it('lays out without dropping an edge', () => {
    const { flowNodes, flowEdges } = layoutGraph(doc.graph.nodes, doc.graph.edges);

    expect(flowEdges).toHaveLength(doc.graph.edges.length);
    expect(flowNodes.length).toBeGreaterThanOrEqual(doc.graph.nodes.length);
  });

  /**
   * Models were synthesized placeholders until the model analyzer shipped.
   * The one endpoint still synthesized is the event the Order model
   * dispatches, which waits on its own analyzer the way models waited on
   * theirs — so the layout must keep synthesizing, and this records exactly
   * what is left.
   */
  it('synthesizes only the endpoints whose analyzer does not exist yet', () => {
    const ids = new Set(doc.graph.nodes.map((n) => n.id));
    const unresolved = new Set(
      doc.graph.edges.map((e) => e.target).filter((target) => !ids.has(target)),
    );

    expect([...unresolved].sort()).toEqual(['event::App\\Events\\OrderPlaced']);
  });
});
