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
      'events',
      'jobs',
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
      hop(
        'controller::App\\Http\\Controllers\\OrderController',
        'service::App\\Services\\OrderService',
      ),
    ).toBe(true);
    expect(
      hop('service::App\\Services\\OrderService', 'repository::App\\Repositories\\OrderRepository'),
    ).toBe(true);
    expect(hop('repository::App\\Repositories\\OrderRepository', 'model::App\\Models\\Order')).toBe(
      true,
    );
  });

  it('carries a service → job → job chain and a job → event hop', () => {
    // Three analyzers meeting on the job nodes: the job analyzer emits
    // service→job from a Bus::chain and job→job for the link, while the
    // event analyzer emits job→event from an event() call inside handle().
    const hop = (source: string, target: string): boolean =>
      doc.graph.edges.some((e) => e.source === source && e.target === target);

    expect(hop('service::App\\Services\\OrderService', 'job::App\\Jobs\\SendOrderInvoice')).toBe(
      true,
    );
    expect(hop('job::App\\Jobs\\SendOrderInvoice', 'job::App\\Jobs\\ReconcilePayment')).toBe(true);
    expect(hop('job::App\\Jobs\\SendOrderInvoice', 'event::App\\Events\\OrderConfirmed')).toBe(
      true,
    );
  });

  it('exercises every node type the UI can render today', () => {
    const types = new Set(doc.graph.nodes.map((n) => n.type));

    expect([...types].sort()).toEqual([
      'controller',
      'event',
      'factory',
      'interface',
      'job',
      'listener',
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
  it('synthesizes nothing: every endpoint lands on a node an analyzer emitted', () => {
    // v0.4.0's headline. `event::` was the last endpoint the UI had to
    // invent from an edge alone; with the event analyzer shipped there
    // is no placeholder left in the graph at all. Both directions are
    // checked, so a dangling source cannot hide behind a sound target.
    const ids = new Set(doc.graph.nodes.map((n) => n.id));
    const unresolved = new Set(
      doc.graph.edges.flatMap((e) => [e.source, e.target]).filter((endpoint) => !ids.has(endpoint)),
    );

    expect([...unresolved].sort()).toEqual([]);
  });

  it('joins a model dispatching an event to the listeners that handle it', () => {
    // Three analyzers meet on one node and none imports another: the
    // model analyzer reads $dispatchesEvents, the event analyzer reads
    // the listeners, and the node ID convention is all they share.
    const placed = 'event::App\\Events\\OrderPlaced';
    const into = doc.graph.edges.filter((e) => e.target === placed);

    expect(doc.graph.nodes.some((n) => n.id === placed)).toBe(true);
    expect(into.filter((e) => e.type === 'dispatches').map((e) => e.source)).toEqual([
      'model::App\\Models\\Order',
    ]);
    expect(
      into
        .filter((e) => e.type === 'listens_to')
        .map((e) => e.source)
        .sort(),
    ).toEqual([
      'listener::App\\Listeners\\SendOrderReceipt',
      'listener::App\\Listeners\\UpdateOrderStatistics',
    ]);
  });

  it('records whether middleware came from the app or from Laravel', () => {
    const middleware = doc.graph.nodes.filter((n) => n.type === 'middleware');
    expect(middleware.length).toBeGreaterThan(0);

    for (const node of middleware) {
      expect(node.metadata).toHaveProperty('framework');
      expect(typeof node.metadata['framework']).toBe('boolean');
    }

    // The demo app registers `auth` with its own Authenticate class, so it
    // must NOT be reported as Laravel's — the ordinary alias path wins over
    // the framework table whenever the app declares the alias itself.
    const auth = middleware.find((n) => n.id === 'middleware::auth');
    expect(auth?.metadata['framework']).toBe(false);
    expect(auth?.metadata['fqcn']).toBe('App\\Http\\Middleware\\Authenticate');
  });
});
