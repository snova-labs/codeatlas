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

  it('is the output of all five v0.3.0 analyzers', () => {
    expect(doc.analysis.analyzers).toEqual([
      'routes',
      'middleware',
      'controllers',
      'services',
      'repositories',
    ]);
    expect(doc.errors).toEqual([]);
  });

  it('is machine-independent, so regenerating produces no spurious diff', () => {
    expect(fixtureRaw).not.toContain('/home/');
    expect(doc.analysis.duration_ms).toBe(0);
  });

  it('carries a full route → controller → service → repository chain', () => {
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
      'interface',
      'middleware',
      'repository',
      'route',
      'service',
      'trait',
    ]);
  });

  it('records both declared and inferred model provenance', () => {
    const modelEdges = doc.graph.edges.filter((e) => e.target.startsWith('model::'));
    const sources = modelEdges.map((e) => e.metadata['model_source']);

    expect(sources).toContain('constructor');
    expect(sources).toContain('property');
    expect(sources).toContain('static_call');
    expect(sources).toContain('return_type');
  });

  it('lays out without dropping an edge, models included', () => {
    const { flowNodes, flowEdges } = layoutGraph(doc.graph.nodes, doc.graph.edges);

    // Models have no analyzer yet, so they arrive only as edge targets and
    // are synthesized by the layout. Every edge must still render.
    expect(flowNodes.length).toBeGreaterThan(doc.graph.nodes.length);
    expect(flowEdges).toHaveLength(doc.graph.edges.length);
  });
});
